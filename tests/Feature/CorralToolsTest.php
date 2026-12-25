<?php

namespace Tests\Feature;

use App\Models\AdminNotification;
use App\Models\Bill;
use App\Models\Callback;
use App\Models\ContactLog;
use App\Models\Customer;
use App\Models\DoNotCall;
use App\Models\Note;
use App\Models\PastDueNotice;
use App\Models\User;
use App\Models\WorkItem;
use App\Support\CustomerTimeline;
use App\Support\Duplicates;
use App\Support\PastDue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CorralToolsTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function csr(): User
    {
        return User::where('email', 'csr@example.com')->firstOrFail();
    }

    private function pastDue(int $daysLate): array
    {
        $c = Customer::where('account', '1219000000')->firstOrFail();
        $c->update(['status' => 'Good - On Flow', 'phone_type' => 'mobile']);
        Bill::where('customer_id', $c->id)->update(['paid_on' => today()->subDays(60)]);
        $b = Bill::where('customer_id', $c->id)->latest('billed_on')->firstOrFail();
        $b->update(['due_on' => today()->subDays($daysLate), 'paid_on' => null]);
        $c->update(['balance' => 150.25]);

        return [$c->fresh(), $b->fresh()];
    }

    public function test_past_due_steps_happen_once_in_order(): void
    {
        [$c, $b] = $this->pastDue(1);
        $this->artisan('et:past-due')->assertSuccessful();
        $this->assertSame(['reminder'], PastDueNotice::where('bill_id', $b->id)->pluck('step')->all());
        $this->assertStringContainsString('your $'.number_format((float) $b->amount, 2).' bill was due', ContactLog::where('customer_id', $c->id)->where('template', 'Payment reminder')->value('body'));
        $this->artisan('et:past-due')->assertSuccessful();
        $this->assertSame(1, PastDueNotice::where('bill_id', $b->id)->count(), 'once');

        // Day 10: the disconnect notice, with the date disconnection becomes possible (10 days after the notice)
        $this->travel(9)->days();
        $this->artisan('et:past-due')->assertSuccessful();
        $notice = ContactLog::where('customer_id', $c->id)->where('template', 'Disconnect notice')->where('channel', 'SMS')->sole();
        $this->assertStringContainsString('may be disconnected on or after '.today()->addDays(10)->format('n/j/Y'), $notice->body);
        $this->assertSame(today()->addDays(10)->toDateString(), PastDue::disconnectOn($b)->toDateString());

        // Day 21: to the review queue, nothing sent to the customer, nothing disconnected
        $this->travel(11)->days();
        $this->artisan('et:past-due')->assertSuccessful();
        $this->assertTrue(WorkItem::where('queue', 'past-due-disconnects')->where('customer_id', $c->id)->whereNull('resolved_at')->exists());
        $this->assertSame(['final', 'notice', 'queue', 'reminder'], PastDueNotice::where('bill_id', $b->id)->orderBy('step')->pluck('step')->all(), 'the missed final reminder is marked, not sent late');
        $this->assertSame(0, ContactLog::where('customer_id', $c->id)->where('template', 'Final reminder')->count());
        $this->assertSame('Good - On Flow', $c->fresh()->status);
    }

    public function test_paid_bills_and_small_balances_are_left_alone(): void
    {
        [$c, $b] = $this->pastDue(5);
        $c->update(['balance' => 4.00]);
        $this->assertNull(PastDue::bill($c->fresh()));
        $c->update(['balance' => 150]);
        $b->update(['paid_on' => today()]);
        $this->assertNull(PastDue::bill($c->fresh()));
    }

    public function test_past_due_timeline_shows_in_my_account_and_corral(): void
    {
        [$c, $b] = $this->pastDue(12);
        $this->artisan('et:past-due')->assertSuccessful();
        $off = PastDue::disconnectOn($b)->format('M j, Y');
        $this->actingAs($c, 'customer')->get(route('myaccount.dashboard'))->assertOk()->assertSee('Your account is past due')->assertSee('Pay before')->assertSee($off)
            ->assertSee('Service may be disconnected on or after this date');
        $this->actingAs($this->csr(), 'web')->get(route('corral.customers.show', $c))->assertOk()->assertSee('Past Due')->assertSee('Disconnect notice');
    }

    public function test_do_not_call_hides_call_buttons_and_blocks_call_backs(): void
    {
        $c = Customer::where('account', '1219000000')->firstOrFail();
        $this->actingAs($this->csr(), 'web')->get(route('corral.customers.show', $c))->assertSee('tel:', false)->assertSee('[ do not call ]');
        $this->post(route('corral.dnc.store'), ['phone' => $c->phone, 'customer_id' => $c->id, 'reason' => 'Customer asked'])->assertRedirect();
        $this->assertTrue(DoNotCall::has($c->phone));
        $this->get(route('corral.customers.show', $c))->assertSee('Do not call')->assertDontSee('aria-label="Call '.$c->phone.'"', false);
        $this->post(route('corral.customers.action.run', [$c, 'schedule-callback']), ['day' => array_key_first(Callback::days()), 'time' => Callback::slots(array_key_first(Callback::days()))->keys()->first(), 'reason' => 'Billing question'])
            ->assertSessionHasErrors('day');
        $this->get(route('corral.dnc'))->assertOk()->assertSee($c->account);

        $this->delete(route('corral.dnc.destroy', DoNotCall::where('customer_id', $c->id)->firstOrFail()))->assertRedirect();
        DoNotCall::forget();
        $this->assertFalse(DoNotCall::has($c->phone));
        $this->post(route('corral.dnc.store'), ['phone' => '12'])->assertSessionHasErrors('phone');
    }

    public function test_queue_items_can_be_assigned_and_filtered(): void
    {
        $item = WorkItem::whereNull('resolved_at')->whereNull('assigned_to')->firstOrFail();
        $lead = User::where('email', 'lead@example.com')->firstOrFail();
        $this->actingAs($this->csr(), 'web')->post(route('corral.queues.assign', $item), ['user_id' => $lead->id])->assertRedirect();
        $this->assertSame($lead->id, $item->fresh()->assigned_to);
        $this->assertTrue(AdminNotification::where('user_id', $lead->id)->where('kind', 'queue')->where('title', 'Queue item #'.$item->id.' assigned to you')->exists());

        $this->actingAs($lead, 'web')->get(route('corral.queues.show', [$item->queue, 'who' => 'mine']))->assertOk()->assertSee('#'.$item->id);
        $this->get(route('corral.queues.show', [$item->queue, 'who' => 'unassigned']))->assertDontSee('<b>#'.$item->id.'</b>', false);
        $this->post(route('corral.queues.assign', $item), ['user_id' => null])->assertRedirect();
        $this->assertNull($item->fresh()->assigned_to);
    }

    public function test_notes_search_finds_notes_across_accounts(): void
    {
        $c = Customer::where('account', '1219000000')->firstOrFail();
        $c->notes()->create(['author' => 'Pat Tester', 'category' => 'Billing', 'action' => 'Fees', 'priority' => 'Normal', 'body' => 'Waived the zebra fee as a courtesy']);
        $this->actingAs($this->csr(), 'web')->get(route('corral.notes.search', ['q' => 'zebra']))->assertOk()->assertSee('Waived the zebra fee')->assertSee('1219000000');
        $this->get(route('corral.notes.search', ['q' => 'zebra', 'category' => 'Payment']))->assertDontSee('Waived the zebra fee');
        $this->get(route('corral.notes.search', ['author' => 'Pat Tester']))->assertSee('Waived the zebra fee');
    }

    public function test_bulk_tag_and_note_on_picked_accounts(): void
    {
        $ids = Customer::orderBy('id')->take(3)->pluck('id')->all();
        $this->actingAs($this->csr(), 'web')->get(route('corral.customers.index'))->assertSee('With the picked accounts');
        $this->post(route('corral.customers.bulk'), ['ids' => $ids, 'do' => 'tag', 'tag' => 'Storm 2026'])->assertSessionHas('status', 'Tag “Storm 2026” added to 3 accounts.');
        $this->post(route('corral.customers.bulk'), ['ids' => $ids, 'do' => 'tag', 'tag' => 'storm 2026'])->assertSessionHas('status', 'Tag “Storm 2026” added to 0 accounts (3 already had it).');
        $this->post(route('corral.customers.bulk'), ['ids' => $ids, 'do' => 'note', 'category' => 'Inquiry', 'body' => 'Called about the storm'])->assertRedirect();
        $this->assertSame(3, Note::where('action', 'Bulk Note')->where('body', 'Called about the storm')->count());
        $this->post(route('corral.customers.bulk'), ['do' => 'tag', 'tag' => 'x'])->assertSessionHasErrors('ids');
    }

    public function test_timeline_and_contact_changes(): void
    {
        $c = Customer::where('account', '1219000000')->firstOrFail();
        $this->actingAs($this->csr(), 'web');
        $c->update(['email' => 'new.address@example.com']);
        $ch = CustomerTimeline::contactChanges($c)->first();
        $this->assertSame(['Email', 'new.address@example.com'], [$ch['label'], $ch['new']]);
        $this->assertSame($this->csr()->name, $ch['who']);

        $this->get(route('corral.customers.timeline', $c))->assertOk()->assertSee('Email changed')->assertSee('new.address@example.com');
        $this->get(route('corral.customers.timeline', [$c, 'type' => 'bill']))->assertOk()->assertSee('Bill #')->assertDontSee('Email changed');
        $this->get(route('corral.customers.show', $c))->assertSee('Contact Changes')->assertSee('new.address@example.com');
    }

    public function test_duplicate_finder_groups_and_links_to_merge(): void
    {
        $a = Customer::where('account', '1219000000')->firstOrFail();
        $b = $a->replicate(['account', 'ticket', 'referral_code', 'username', 'merged_into_id']);
        $b->forceFill(['account' => '1219999999', 'ticket' => 'TDUPTEST1', 'email' => strtoupper($a->email)])->saveQuietly();
        $group = Duplicates::groups('email')->first(fn ($g) => $g['customers']->pluck('id')->contains($b->id));
        $this->assertNotNull($group);
        $this->actingAs($this->csr(), 'web')->get(route('corral.duplicates', ['match' => 'email']))->assertOk()
            ->assertSee(route('corral.customers.action', [$a, 'merge-account']).'?account=1219999999', false);
        $this->get(route('corral.customers.action', [$a, 'merge-account']).'?account=1219999999')->assertOk()->assertSee('value="1219999999"', false);

        $b->forceFill(['merged_into_id' => $a->id])->saveQuietly();
        $this->assertNull(Duplicates::groups('email')->first(fn ($g) => $g['customers']->pluck('id')->contains($b->id)), 'merged accounts drop out');
    }
}

<?php

namespace Tests\Feature;

use App\Models\AdminNotification;
use App\Models\Customer;
use App\Models\CustomerTag;
use App\Models\LeadApproval;
use App\Models\LedgerEntry;
use App\Models\Payment;
use App\Models\PaymentPlan;
use App\Models\SavedSearch;
use App\Models\SmsReply;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class AccountToolsTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function csr(): User
    {
        return User::where('email', 'csr@example.com')->firstOrFail();
    }

    private function lead(): User
    {
        return User::where('email', 'lead@example.com')->firstOrFail();
    }

    /** An account with no flags that lock actions (Friends & Family). */
    private function plain(): Customer
    {
        return Customer::where('account', '!=', '1219000000')->whereDoesntHave('flags', fn ($q) => $q->whereIn('flag', array_keys(config('corral.flag_locks'))))
            ->whereDoesntHave('paymentPlans')->orderBy('id')->firstOrFail();
    }

    public function test_pinned_notes_stay_at_the_top_of_the_account(): void
    {
        $c = $this->plain();
        $n = $c->notes()->create(['author' => 'Test', 'body' => 'Hard of hearing, use email.']);
        $this->actingAs($this->csr())->get(route('corral.customers.show', $c))->assertOk()->assertDontSee('pinned-note"', false);
        $this->post(route('corral.notes.pin', $n))->assertRedirect(route('corral.customers.show', $c).'#pinned');
        $this->assertNotNull($n->fresh()->pinned_at);
        $this->get(route('corral.customers.show', $c))->assertSeeInOrder(['Pinned', 'Hard of hearing, use email.', 'pinned '.today()->format('n/j/Y').' by '.$this->csr()->name, 'Flags']);
        $this->post(route('corral.notes.pin', $n));
        $this->assertNull($n->fresh()->pinned_at);
    }

    public function test_tags_are_added_removed_and_searched(): void
    {
        $c = $this->plain();
        $this->actingAs($this->csr())->post(route('corral.customers.tags.add', $c), ['tag' => '  medical   DEVICE '])->assertRedirect();
        // Matches the spelling already in use (seeded "Medical device")
        $this->assertTrue($c->tags()->where('tag', 'Medical device')->exists());
        $this->post(route('corral.customers.tags.add', $c), ['tag' => 'Medical device'])->assertSessionHas('status', 'The account already has the tag "Medical device".');
        $this->assertSame(1, $c->tags()->count());
        $this->get(route('corral.customers.show', $c))->assertSee('Remove tag Medical device');

        $tagged = CustomerTag::where('tag', 'Medical device')->pluck('customer_id');
        $this->get(route('corral.customers.index', ['tag' => 'Medical device']))->assertOk()->assertSee($c->account)
            ->assertDontSee(Customer::whereNotIn('id', $tagged)->orderBy('id')->value('account'));

        $this->delete(route('corral.tags.remove', $c->tags()->first()))->assertRedirect();
        $this->assertSame(0, $c->tags()->count());
    }

    public function test_saved_searches_belong_to_one_person(): void
    {
        $csr = $this->csr();
        $this->actingAs($csr)->get(route('corral.customers.index', ['status' => 'Good - On Flow']))->assertSee('Save Search');
        $this->get(route('corral.customers.index'))->assertDontSee('Save Search');
        $this->post(route('corral.searches.store'), ['name' => 'On Flow', 'status' => 'Good - On Flow', 'limit' => 25])
            ->assertRedirect(route('corral.customers.index', ['status' => 'Good - On Flow', 'limit' => 25]));
        $s = SavedSearch::where('user_id', $csr->id)->where('name', 'On Flow')->firstOrFail();
        $this->get(route('corral.customers.index'))->assertSee('On Flow')->assertSee('Medical devices');
        $this->post(route('corral.searches.store'), ['name' => 'Nothing', 'limit' => 25])->assertStatus(422);

        $this->actingAs($this->lead())->get(route('corral.customers.index'))->assertDontSee('Delete saved search On Flow');
        $this->delete(route('corral.searches.destroy', $s))->assertNotFound();
        $this->actingAs($csr)->delete(route('corral.searches.destroy', $s))->assertRedirect();
        $this->assertModelMissing($s);
    }

    public function test_credits_over_the_limit_go_to_a_lead(): void
    {
        $c = $this->plain();
        $this->actingAs($this->csr())->get(route('corral.customers.action', [$c, 'add-bill-credit']))->assertSee('Over $100.00 goes to a Lead for approval.');
        $this->post(route('corral.customers.action.run', [$c, 'add-bill-credit']), ['amount' => '100.00', 'description' => 'Courtesy'])->assertRedirect();
        $this->assertSame(1, LedgerEntry::where('customer_id', $c->id)->where('description', 'Courtesy')->count());

        $this->post(route('corral.customers.action.run', [$c, 'add-bill-credit']), ['amount' => '150.00', 'description' => 'Estimated bills'])
            ->assertSessionHas('status', fn ($s) => str_starts_with($s, 'Sent to a Lead for approval'));
        $this->assertSame(0, LedgerEntry::where('customer_id', $c->id)->where('description', 'Estimated bills')->count());
        $a = LeadApproval::where('customer_id', $c->id)->pending()->firstOrFail();
        $this->assertSame(['add-bill-credit', '150.00', 'Over $100.00.'], [$a->action, $a->input['amount'], $a->note]);

        $this->actingAs($this->lead())->post(route('corral.approvals.approve', $a))->assertRedirect();
        $this->assertSame(1, LedgerEntry::where('customer_id', $c->id)->where('description', 'Estimated bills')->count());
        // A Lead isn't held to the limit
        $this->get(route('corral.customers.action', [$c, 'balance-adjustment']))->assertDontSee('goes to a Lead');
        $this->post(route('corral.customers.action.run', [$c, 'balance-adjustment']), ['amount' => '500', 'description' => 'Billing error'])->assertRedirect();
        $this->assertSame(1, LeadApproval::where('customer_id', $c->id)->count());
    }

    public function test_a_lead_merges_a_duplicate_account(): void
    {
        [$keep, $dup] = Customer::where('account', '!=', '1219000000')->orderBy('id')->has('payments')->has('notes')->take(2)->get()->all();
        $keep->update(['balance' => 20]);
        $dup->update(['balance' => 35.5]);
        $dup->tags()->create(['tag' => 'Landlord']);
        $payments = $dup->payments()->count();
        $notes = $dup->notes()->count();

        // Not a Lead: the form asks for approval instead
        $this->actingAs($this->csr())->get(route('corral.customers.action', [$keep, 'merge-account']))->assertSee('Request Lead Approval');
        $this->post(route('corral.customers.action.run', [$keep, 'merge-account']), ['account' => $dup->account])->assertForbidden();

        $this->actingAs($this->lead())->post(route('corral.customers.action.run', [$keep, 'merge-account']), ['account' => $dup->account])
            ->assertSessionHas('status', fn ($s) => str_starts_with($s, 'Account '.$dup->account.' merged into this one.'));
        $dup->refresh();
        $this->assertSame([$keep->id, 0.0], [$dup->merged_into_id, (float) $dup->balance]);
        $this->assertSame(55.5, (float) $keep->fresh()->balance);
        $this->assertSame(0, $dup->payments()->count());
        $this->assertGreaterThanOrEqual($payments, $keep->payments()->count());
        $this->assertSame(1, $dup->notes()->count(), 'only the merge note stays');
        $this->assertGreaterThanOrEqual($notes, $keep->notes()->count());
        $this->assertTrue($keep->tags()->where('tag', 'Landlord')->exists());
        $this->get(route('corral.customers.show', $dup))->assertSee('This account was merged into');
        $this->post(route('corral.customers.action.run', [$keep, 'merge-account']), ['account' => $dup->account])->assertStatus(422);
    }

    public function test_payment_plans_track_paid_and_missed_installments(): void
    {
        $this->travelTo(Carbon::parse('2026-12-10 18:00', 'UTC'));
        $c = $this->plain();
        $csr = $this->csr();
        $this->actingAs($csr)->post(route('corral.customers.action.run', [$c, 'payment-arrangement']), ['amount' => '100.00', 'installments' => 3, 'date' => '2026-12-15'])->assertRedirect();
        $plan = PaymentPlan::where('customer_id', $c->id)->with('installments')->firstOrFail();
        $this->assertSame(['33.34', '33.33', '33.33'], $plan->installments->pluck('amount')->all());
        $this->assertSame(['2026-12-15', '2027-01-15', '2027-02-15'], $plan->installments->map(fn ($i) => $i->due_on->toDateString())->all());
        $this->get(route('corral.customers.show', $c))->assertSee('Next: $33.34 due 12/15/2026');

        // A payment covers the first installment
        Payment::create(['customer_id' => $c->id, 'reference' => 'T-PLAN-1', 'paid_on' => '2026-12-14', 'amount' => 40, 'method' => 'Card', 'source' => 'Web', 'kind' => 'Balance Payment', 'status' => 'Success']);
        $this->travelTo(Carbon::parse('2026-12-14 18:00', 'UTC'));
        $this->artisan('et:payment-plans')->assertSuccessful();
        $this->assertSame([true, false, false], $plan->fresh()->installments->map(fn ($i) => (bool) $i->paid_at)->all());

        // The second isn't paid by its due date: missed, and staff are told
        $this->travelTo(Carbon::parse('2027-01-16 18:00', 'UTC'));
        $this->artisan('et:payment-plans')->assertSuccessful();
        $plan->refresh();
        $this->assertSame('missed', $plan->status);
        $this->assertNotNull($plan->installments[1]->missed_at);
        $mine = fn (User $u) => AdminNotification::where('user_id', $u->id)->where('kind', 'payment-plan')->where('title', 'like', '%#'.$plan->id)->count();
        $this->assertSame([1, 1], [$mine($csr), $mine($this->lead())]);
        $this->artisan('et:payment-plans');
        $this->assertSame(1, $mine($csr), 'told once');

        $this->get(route('corral.payment-plans', ['status' => 'missed']))->assertOk()->assertSee('#'.$plan->id);
        $this->get(route('corral.payment-plans.show', $plan))->assertOk()->assertSee('Missed');
        $this->post(route('corral.payment-plans.paid', $plan->installments[1]))->assertRedirect();
        $this->post(route('corral.payment-plans.paid', $plan->installments[2]))->assertRedirect();
        $this->assertSame('completed', $plan->fresh()->status);
    }

    public function test_saved_sms_replies_fill_the_message_box(): void
    {
        $c = Customer::where('account', '1219000000')->firstOrFail();
        $this->actingAs($this->lead())->post(route('corral.sms-replies.store'), ['name' => 'Thanks', 'body' => 'Thanks {first_name}! Account {account} is all set.', 'active' => '1'])->assertRedirect();
        $r = SmsReply::where('name', 'Thanks')->firstOrFail();
        $this->get(route('corral.sms.create', ['account' => $c->account]))->assertOk()->assertSee('Pick a saved reply')
            ->assertSee('value="Thanks '.e($c->first_name).'! Account '.$c->account.' is all set."', false);

        $this->put(route('corral.sms-replies.update', $r), ['name' => 'Thanks', 'body' => 'Thanks!'])->assertRedirect();
        $this->assertFalse($r->fresh()->active);
        $this->get(route('corral.sms.create', ['account' => $c->account]))->assertDontSee('value="Thanks!"', false);
        $this->get(route('corral.sms-replies', ['edit' => $r->id]))->assertOk()->assertSee('Edit Reply #'.$r->id);
        $this->delete(route('corral.sms-replies.destroy', $r))->assertRedirect();
        $this->assertModelMissing($r);
    }
}

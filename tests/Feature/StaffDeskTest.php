<?php

namespace Tests\Feature;

use App\Models\AdminNotification;
use App\Models\ContactLog;
use App\Models\Customer;
use App\Models\GuideArticle;
use App\Models\NoteTemplate;
use App\Models\Phonecall;
use App\Models\SupportTicket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class StaffDeskTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function csr(): User
    {
        return User::where('email', 'csr@example.com')->firstOrFail();
    }

    public function test_call_reason_is_required_for_calls_and_reported(): void
    {
        $c = Customer::firstOrFail();
        $this->actingAs($this->csr());
        $this->post(route('corral.contacts.store'), ['account' => $c->account, 'channel' => 'call', 'direction' => 'in', 'resolution' => 'Resolved', 'body' => 'Asked about bill'])
            ->assertSessionHasErrors(['issue' => 'Pick a call reason.']);
        $this->post(route('corral.contacts.store'), ['account' => $c->account, 'channel' => 'call', 'direction' => 'in', 'issue' => 'High Bill', 'resolution' => 'Resolved', 'body' => 'Asked about bill'])->assertRedirect();
        $this->assertTrue(Phonecall::where('customer_id', $c->id)->where('disposition', 'High Bill')->exists());

        $n = Phonecall::where('disposition', 'High Bill')->where('started_at', '>=', today()->startOfWeek())->count();
        $this->get(route('corral.call-reasons'))->assertOk()->assertSee('High Bill')->assertSee('Calls This Week');
        $this->get(route('corral.call-reasons', ['weeks' => 4]))->assertOk();
        $this->assertGreaterThanOrEqual(1, $n);
    }

    public function test_saved_notes_fill_in_the_account(): void
    {
        $me = $this->csr();
        $c = Customer::whereNotNull('due_date')->firstOrFail();
        $this->actingAs($me)->post(route('corral.saved-notes.store'), ['name' => 'Gave balance', 'category' => 'Billing', 'action' => 'Balance Inquiry', 'body' => 'Told {first_name} the balance is {balance} — {me}', 'shared' => 0])
            ->assertRedirect(route('corral.saved-notes'));
        $n = NoteTemplate::where('name', 'Gave balance')->firstOrFail();
        $this->assertFalse($n->shared);

        $this->get(route('corral.customers.show', $c))->assertOk()->assertSee('Use a saved note')->assertSee('Gave balance');
        $this->getJson(route('corral.saved-notes.fill', [$n, $c]))->assertOk()
            ->assertJson(['category' => 'Billing', 'action' => 'Balance Inquiry', 'body' => 'Told '.$c->first_name.' the balance is $'.number_format((float) $c->balance, 2).' — '.$me->name]);
        $this->assertSame(1, $n->fresh()->uses);

        // A private saved note isn't someone else's to see or change
        $other = User::where('email', 'jordan.sampleton@staff.example.com')->firstOrFail();
        $this->actingAs($other)->getJson(route('corral.saved-notes.fill', [$n, $c]))->assertNotFound();
        $this->get(route('corral.saved-notes.edit', $n))->assertForbidden();
        $this->get(route('corral.saved-notes'))->assertOk()->assertDontSee('Gave balance');
    }

    public function test_ticket_rating_text_and_public_rating_page(): void
    {
        SupportTicket::where('status', 'solved')->update(['rating_asked_at' => now()]);
        $t = SupportTicket::whereNotNull('customer_id')->whereNull('rating')->firstOrFail();
        $t->update(['status' => 'solved', 'solved_at' => now()->subMinutes(30), 'rating_asked_at' => null]);
        $this->artisan('et:ticket-ratings')->expectsOutputToContain('No solved tickets')->assertSuccessful();   // not yet: it could still be reopened
        $t->update(['solved_at' => now()->subHours(2)]);
        $this->artisan('et:ticket-ratings')->assertSuccessful();
        $this->assertNotNull($t->fresh()->rating_asked_at);
        $log = ContactLog::where('customer_id', $t->customer_id)->where('template', 'Ticket rating')->latest('id')->firstOrFail();
        $this->assertStringContainsString($t->number(), $log->body);
        $this->artisan('et:ticket-ratings')->expectsOutputToContain('No solved tickets')->assertSuccessful();

        $this->get(route('ticket.rate', $t))->assertForbidden();   // unsigned
        $url = URL::temporarySignedRoute('ticket.rate', now()->addDay(), ['ticket' => $t->id]);
        $this->get($url)->assertOk()->assertSee('Did we solve your problem?');
        $this->post(URL::temporarySignedRoute('ticket.rate.store', now()->addDay(), ['ticket' => $t->id]), ['rating' => 'good', 'comment' => 'Quick fix'])->assertRedirect();
        $this->assertSame(['good', 'Quick fix'], [$t->fresh()->rating, $t->fresh()->rating_comment]);
        $this->get($url)->assertOk()->assertSee('Thank you for your rating');
    }

    public function test_tickets_waiting_too_long_turn_red_and_tell_managers_once(): void
    {
        SupportTicket::whereIn('status', ['new', 'open'])->update(['status' => 'closed']);
        $t = SupportTicket::whereNotNull('customer_id')->firstOrFail();
        $t->update(['status' => 'open', 'escalated_at' => null]);
        $t->messages()->delete();
        $t->post('customer', 'Hello?');
        $t->messages()->latest('id')->first()->update(['created_at' => now()->subHours(2)]);
        $this->assertNull($t->overdueHours());
        $this->artisan('et:ticket-escalations')->expectsOutputToContain('No tickets waiting too long')->assertSuccessful();

        $t->messages()->latest('id')->first()->update(['created_at' => now()->subHours(5)]);
        $this->assertSame(5, $t->overdueHours());
        $this->artisan('et:ticket-escalations')->expectsOutputToContain('1 late ticket')->assertSuccessful();
        $this->assertTrue(AdminNotification::where('kind', 'ticket_late')->where('title', 'like', '%'.$t->number().'%')->exists());
        $this->artisan('et:ticket-escalations')->expectsOutputToContain('No tickets waiting too long')->assertSuccessful();

        $admin = User::where('email', 'admin@example.com')->firstOrFail();
        $this->actingAs($admin)->get(route('ranger.tickets', ['view' => 'all']))->assertOk()->assertSee('Waiting 5h');

        // A staff reply ends the wait
        $t->post('agent', 'Looking now.', $admin);
        $this->assertNull($t->fresh()->overdueHours());
    }

    public function test_staff_guide_written_by_staff(): void
    {
        $me = $this->csr();
        $this->actingAs($me)->get(route('admin.guide'))->assertOk()->assertSee('Set up a payment arrangement')->assertSee('Jordan Sampleton');
        $this->get(route('admin.guide', ['q' => 'refund']))->assertOk()->assertSee('Request a refund')->assertDontSee('Turn on two-step sign-in');

        $a = GuideArticle::where('title', 'Set up a payment arrangement')->firstOrFail();
        $this->get(route('admin.guide.show', $a))->assertOk()->assertSee('Billing - Payment Arrangement')->assertSee('Request Lead Approval');
        $this->get(route('admin.guide.edit', $a))->assertForbidden();   // someone else's how-to

        $this->post(route('admin.guide.store'), ['title' => 'Resend a bill', 'topic' => 'Billing & Payments', 'steps' => "1. Open the account\n\n2) Go to Bills & Payments\nClick the bill"])->assertRedirect();
        $mine = GuideArticle::where('title', 'Resend a bill')->firstOrFail();
        $this->assertSame(['Open the account', 'Go to Bills & Payments', 'Click the bill'], $mine->steps);
        $this->assertSame($me->id, $mine->author_id);
        $this->put(route('admin.guide.update', $mine), ['title' => 'Resend a bill', 'topic' => 'Billing & Payments', 'steps' => '   '])->assertSessionHasErrors('steps');

        // A Lead can change anyone's
        $lead = User::where('email', 'lead@example.com')->firstOrFail();
        $this->actingAs($lead)->put(route('admin.guide.update', $mine), ['title' => 'Resend a bill by email', 'topic' => 'Billing & Payments', 'steps' => "Open the account\nResend"])->assertRedirect();
        $this->assertSame($lead->id, $mine->fresh()->updated_by);
        $this->get(route('admin.guide.show', $mine))->assertSee('last changed by '.$lead->name);
    }
}

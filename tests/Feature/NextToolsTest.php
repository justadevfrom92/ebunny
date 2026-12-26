<?php

namespace Tests\Feature;

use App\Models\AdminNotification;
use App\Models\ContactLog;
use App\Models\Customer;
use App\Models\CustomerTag;
use App\Models\FeeAnswer;
use App\Models\Holiday;
use App\Models\LedgerEntry;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\Phonecall;
use App\Models\Plan;
use App\Models\ReferralPayout;
use App\Models\SiteNotice;
use App\Models\StaffShift;
use App\Models\SupportTicket;
use App\Models\TicketMacro;
use App\Models\TimeOffRequest;
use App\Models\User;
use App\Support\AccountHealth;
use App\Support\Hardship;
use App\Support\NextSteps;
use App\Support\PlanDueDays;
use App\Support\ReferralPayouts;
use App\Support\ReferralTiers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NextToolsTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function demo(): Customer
    {
        return Customer::where('account', '1219000000')->firstOrFail();
    }

    private function lead(): User
    {
        return User::where('email', 'lead@example.com')->firstOrFail();
    }

    private function csr(): User
    {
        return User::where('email', 'csr@example.com')->firstOrFail();
    }

    public function test_outage_banner_texts_customers_in_its_zips_and_the_all_clear(): void
    {
        $c = $this->demo();
        $c->update(['phone_type' => 'mobile', 'zip' => '75001', 'status' => 'Good - On Flow', 'sms_optout' => false]);
        $this->actingAs(User::where('email', 'admin@example.com')->first())->post(route('lando.notice.store'), [
            'tone' => 'outage', 'title' => 'Storm outages', 'message' => 'Crews are working on it.', 'zips' => '75001', 'text_customers' => 1,
        ])->assertRedirect()->assertSessionHas('status', fn ($s) => str_contains($s, 'Outage text sent'));
        $n = SiteNotice::latest('id')->firstOrFail();
        $this->assertTrue($n->text_customers);
        $this->assertGreaterThanOrEqual(1, $n->texted_count);
        $this->assertTrue(ContactLog::where('customer_id', $c->id)->where('template', 'Outage alert')->where('site_notice_id', $n->id)->exists());

        // Turning it off sends the all-clear to the same customers, once
        $this->post(route('lando.notice.end', $n), ['all_clear' => 1])->assertRedirect()->assertSessionHas('status', fn ($s) => str_contains($s, 'All-clear'));
        $this->assertTrue(ContactLog::where('customer_id', $c->id)->where('template', 'Outage all-clear')->exists());
        $this->assertSame($n->fresh()->texted_count, $n->fresh()->all_clear_count);

        // An info banner never texts
        $this->post(route('lando.notice.store'), ['tone' => 'info', 'title' => 'Office closed', 'message' => 'Back Monday.', 'text_customers' => 1]);
        $this->assertFalse(SiteNotice::latest('id')->first()->text_customers);
    }

    public function test_holiday_due_date_notice_goes_once(): void
    {
        $this->travelTo('2026-12-22 10:00');
        Holiday::whereDate('date', '2026-12-25')->delete();
        Holiday::create(['date' => '2026-12-25', 'name' => 'Christmas Day', 'hold_texts' => false, 'move_due_dates' => true]);
        $c = $this->demo();
        $c->update(['autopay' => false, 'balance' => 80, 'bill_due_day' => 25, 'status' => 'Good - On Flow', 'phone_type' => 'mobile', 'sms_optout' => false]);
        $this->artisan('et:holiday-due-notices')->assertSuccessful();
        $log = ContactLog::where('customer_id', $c->id)->where('template', 'Holiday due date')->get();
        $this->assertCount(1, $log);
        $this->assertStringContainsString('Christmas Day', $log[0]->body);
        $this->assertSame('2026-12-28', $c->fresh()->holiday_notified_for->toDateString());
        $this->artisan('et:holiday-due-notices')->assertSuccessful();
        $this->assertSame(1, ContactLog::where('customer_id', $c->id)->where('template', 'Holiday due date')->count());
    }

    public function test_combined_statement_for_customers_with_more_than_one_property(): void
    {
        $multi = Customer::all()->first(fn ($c) => count($c->linked_accounts ?? []) > 0);
        $this->assertNotNull($multi);
        $this->actingAs($this->csr())->get(route('corral.customers.statement', $multi))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $single = Customer::where('username', 'test.pastdue')->firstOrFail();
        $this->assertCount(1, $single->properties());
        $this->get(route('corral.customers.statement', $single))->assertNotFound();
        $this->post(route('admin.logout'));
        $this->post(route('myaccount.login.test', $multi));
        $this->get(route('myaccount.statement'))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get(route('myaccount.dashboard'))->assertSee('Combined Statement');
    }

    public function test_duplicate_payment_asks_before_a_second_one(): void
    {
        $c = Customer::where('username', 'test.pastdue')->firstOrFail();
        $this->post(route('myaccount.login.test', $c));
        $m = PaymentMethod::where('customer_id', $c->id)->whereNull('removed_at')->first()
            ?? PaymentMethod::create(['customer_id' => $c->id, 'type' => 'Credit Card', 'vendor' => 'Stripe', 'last4' => '4242', 'expires' => '01/2031', 'autopay' => false]);
        $this->post(route('myaccount.pay.store'), ['choice' => 'other', 'amount' => 30, 'method' => $m->id, 'when' => 'now'])->assertRedirect();
        $count = $c->payments()->count();
        $this->post(route('myaccount.pay.store'), ['choice' => 'other', 'amount' => 30, 'method' => $m->id, 'when' => 'now'])->assertSessionHasErrors('confirm_duplicate');
        $this->assertSame($count, $c->payments()->count());
        $this->post(route('myaccount.pay.store'), ['choice' => 'other', 'amount' => 30, 'method' => $m->id, 'when' => 'now', 'confirm_duplicate' => 1])->assertRedirect();
        $this->assertSame($count + 1, $c->payments()->count());
    }

    public function test_fee_answers_show_on_the_account_with_amount_and_date(): void
    {
        $c = $this->demo();
        $e = LedgerEntry::create(['customer_id' => $c->id, 'kind' => 'debit', 'amount' => 25, 'description' => 'Returned payment fee']);
        $this->assertNotNull(FeeAnswer::match('returned payment fee (check)'));
        $this->actingAs($this->csr())->get(route('corral.customers.show', $c))->assertOk()->assertSee('Charges and Fees')->assertSee('a $25.00 returned payment fee', false);
        $this->post(route('corral.fee-answers.store'), ['fee' => 'Smart thermostat', 'answer' => 'Your thermostat payment of {amount}.'])->assertRedirect();
        $this->get(route('corral.fee-answers'))->assertOk()->assertSee('Smart thermostat');
    }

    public function test_time_off_is_asked_approved_and_shown(): void
    {
        $me = $this->csr();
        $day = today('America/Chicago')->addDays(2);
        $this->actingAs($me)->post(route('admin.schedule.time-off'), ['starts_on' => $day->toDateString(), 'ends_on' => $day->toDateString(), 'reason' => 'sick'])->assertRedirect();
        $t = TimeOffRequest::where('user_id', $me->id)->firstOrFail();
        $this->assertTrue(AdminNotification::where('user_id', $this->lead()->id)->where('kind', 'time_off')->exists());
        // Overlapping ask is refused; the asker can't approve
        $this->post(route('admin.schedule.time-off'), ['starts_on' => $day->toDateString(), 'ends_on' => $day->toDateString(), 'reason' => 'sick'])->assertSessionHasErrors('starts_on');
        $this->post(route('admin.schedule.time-off.decide', $t), ['decision' => 'approve'])->assertForbidden();
        $this->actingAs($this->lead())->post(route('admin.schedule.time-off.decide', $t), ['decision' => 'approve'])->assertRedirect();
        $this->assertSame('approved', $t->fresh()->status);
        $this->assertTrue(AdminNotification::where('user_id', $me->id)->where('kind', 'time_off')->exists());
    }

    public function test_hardship_hold_pauses_past_due_steps_and_is_lead_only(): void
    {
        $c = $this->demo();
        $this->actingAs($this->csr())->post(route('corral.customers.action.run', [$c, 'hardship-hold']), ['reason' => 'Hospital stay', 'until' => today()->addDays(30)->toDateString(), 'note' => 'In the hospital'])->assertForbidden();
        $this->actingAs($this->lead())->post(route('corral.customers.action.run', [$c, 'hardship-hold']), ['reason' => 'Hospital stay', 'until' => today()->addDays(400)->toDateString(), 'note' => 'x'])->assertSessionHasErrors('until');
        $this->post(route('corral.customers.action.run', [$c, 'hardship-hold']), ['reason' => 'Hospital stay', 'until' => today()->addDays(30)->toDateString(), 'note' => 'In the hospital'])->assertRedirect();
        $c->refresh();
        $this->assertTrue(Hardship::active($c));
        $this->assertSame('hospital', $c->hardship_reason);
        $this->get(route('corral.customers.show', $c))->assertSee('Hardship hold')->assertSee('Hospital stay');
        $this->post(route('corral.customers.hardship-end', $c))->assertRedirect();
        $this->assertFalse(Hardship::active($c->fresh()));
    }

    public function test_failed_payments_list_and_follow_up(): void
    {
        $p = Payment::whereIn('id', Payment::selectRaw('max(id)')->groupBy('customer_id'))->where('status', 'Failed')->whereNull('followed_up_at')->where('created_at', '>=', now()->subDays(30))->firstOrFail();
        $this->actingAs($this->csr())->get(route('corral.failed-payments'))->assertOk()->assertSee('#'.$p->id);
        $this->post(route('corral.failed-payments.follow-up', $p), ['note' => 'Left a voicemail'])->assertRedirect();
        $this->assertNotNull($p->fresh()->followed_up_at);
        $this->assertTrue($p->customer->notes()->where('body', 'like', '%Left a voicemail%')->exists());
        $this->get(route('corral.failed-payments'))->assertDontSee('<b>#'.$p->id.'</b>', false);
    }

    public function test_macros_fill_reply_and_set_topic(): void
    {
        $t = SupportTicket::where('status', 'open')->firstOrFail();
        $m = TicketMacro::where('shared', true)->whereNotNull('topic')->firstOrFail();
        $this->actingAs($this->lead())->get(route('ranger.tickets.show', $t))->assertSee('Use a Macro')->assertSee($m->name);
        $uses = $m->uses;
        $this->post(route('ranger.tickets.reply', $t), ['body' => 'Hello', 'via' => 'portal', 'macro_id' => $m->id, 'topic' => $m->topic, 'status' => $m->status]);
        $this->assertSame($uses + 1, $m->fresh()->uses);
        $this->assertSame($m->topic, $t->fresh()->topic);
        $this->post(route('ranger.macros.store'), ['name' => 'Thanks', 'body' => 'Thanks {first_name}'])->assertRedirect();
        $this->get(route('ranger.macros'))->assertOk()->assertSee('Thanks');
    }

    public function test_bulk_tag_add_and_remove(): void
    {
        $accts = Customer::orderBy('id')->limit(3)->pluck('account')->implode("\n");
        $this->actingAs($this->csr())->post(route('corral.bulk-notes.store'), ['accounts' => $accts, 'mode' => 'tag', 'tag' => 'Storm 2026', 'confirm' => 1])->assertRedirect();
        $this->assertSame(3, CustomerTag::where('tag', 'Storm 2026')->count());
        $this->post(route('corral.bulk-notes.store'), ['accounts' => $accts, 'mode' => 'untag', 'tag' => 'Storm 2026', 'confirm' => 1])->assertRedirect();
        $this->assertSame(0, CustomerTag::where('tag', 'Storm 2026')->count());
    }

    public function test_next_steps_and_health_score(): void
    {
        $c = $this->demo();
        $c->update(['status' => 'Pending - Deposit Due', 'deposit_due' => 200]);
        $this->assertTrue(collect(NextSteps::for($c))->contains(fn ($s) => str_contains($s['text'], 'deposit')));
        $before = AccountHealth::for($c)['score'];
        Payment::create(['customer_id' => $c->id, 'reference' => 'T-F1', 'method' => 'Card', 'amount' => 10, 'status' => 'Failed', 'source' => 'Phone', 'paid_on' => today()]);
        $after = AccountHealth::for($c);
        $this->assertLessThan($before, $after['score']);
        $this->assertTrue(collect($after['reasons'])->contains(fn ($r) => str_contains($r[0], 'failed')));
        $this->actingAs($this->csr())->get(route('corral.customers.show', $c))->assertSee('Next Steps')->assertSee('Account Health');
    }

    public function test_referral_tier_bonus_once(): void
    {
        $ref = Customer::whereNotIn('id', ReferralPayout::select('referrer_id'))->where('account', '!=', '1219000000')->whereNotNull('password')->orderBy('id')->firstOrFail();
        $ref->update(['referral_code' => 'TIERTEST']);
        $friends = Customer::where('id', '!=', $ref->id)->whereNotIn('id', ReferralPayout::select('friend_id'))->orderBy('id')->limit(3)->get();
        foreach ($friends as $f) {
            $f->update(['referred_by' => 'TIERTEST', 'status' => config('corral.referral_active_status')]);
            ReferralPayouts::pay($f->fresh());
        }
        $this->assertSame(3, ReferralTiers::count($ref));
        $this->assertSame(1, LedgerEntry::where('customer_id', $ref->id)->where('description', 'Refer-a-Friend Silver bonus')->count());
        $this->post(route('myaccount.login.test', $ref));
        $this->get(route('myaccount.refer'))->assertSee('Referral Rewards')->assertSee('You&#039;re Silver', false);
    }

    public function test_plan_due_days_check_and_lead_reminders(): void
    {
        $plan = Plan::whereNotNull('due_days')->firstOrFail();
        $c = $this->demo();
        $c->update(['plan_id' => $plan->id]);
        $c->bills()->create(['reference' => 'DUE-T1', 'billed_on' => today()->subDays(5), 'due_on' => today()->subDays(5)->addDays($plan->due_days + 4), 'kwh' => 900, 'amount' => 120]);
        $this->assertTrue(PlanDueDays::check()->contains(fn ($b) => $b->reference === 'DUE-T1'));

        $this->artisan('et:stuck-orders-weekly')->assertSuccessful();
        $this->artisan('et:contract-letter-reminders')->assertSuccessful();
        $this->artisan('et:phones-busy')->assertSuccessful();
    }

    public function test_phones_busy_alerts_leads_once(): void
    {
        $this->travelTo(now('America/Chicago')->setTime(11, 0)->utc());
        $staff = User::whereIn('email', ['csr@example.com', 'morgan.placeholder@staff.example.com'])->get();
        StaffShift::whereDate('day', now('America/Chicago')->toDateString())->delete();
        foreach ($staff as $u) {
            StaffShift::create(['user_id' => $u->id, 'day' => now('America/Chicago')->toDateString(), 'start_time' => '08:00', 'end_time' => '17:00']);
            \DB::table('sessions')->insert(['id' => 'busy'.$u->id, 'user_id' => $u->id, 'payload' => '', 'last_activity' => now()->timestamp, 'ip_address' => null, 'user_agent' => null]);
            Phonecall::create(['user_id' => $u->id, 'started_at' => now()->subMinutes(2), 'direction' => 'Inbound', 'phone' => '5555550100']);
        }
        AdminNotification::where('kind', 'phones_busy')->delete();
        $this->artisan('et:phones-busy')->assertSuccessful();
        $n = AdminNotification::where('kind', 'phones_busy')->count();
        $this->assertGreaterThan(0, $n);
        $this->artisan('et:phones-busy')->assertSuccessful();
        $this->assertSame($n, AdminNotification::where('kind', 'phones_busy')->count());
    }
}

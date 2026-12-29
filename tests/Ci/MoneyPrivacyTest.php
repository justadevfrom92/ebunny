<?php

namespace Tests\Ci;

use App\Models\AdminNotification;
use App\Models\ApiLog;
use App\Models\Campaign;
use App\Models\Customer;
use App\Models\Plan;
use App\Models\Rate;
use App\Models\Refund;
use App\Models\SiteNotice;
use App\Models\SupportTicket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/**
 * Positive-positive for rate change notices, unmatched payments, credit refunds, deposit interest, bouncing email and
 * bad phones, reply time, outage tickets, duplicate tickets, campaign cost and past-due pause, hidden details, reasons to
 * open flagged accounts, caller checks, closed account cleanup, records holds, the Auditor role, API spikes, slow pages,
 * queue forecast, promo repeats and wrong utility area.
 */
#[Group('positive-positive')]
class MoneyPrivacyTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function user(string $email): User
    {
        return User::where('email', $email)->firstOrFail();
    }

    private function demo(): Customer
    {
        return Customer::where('account', '1219000000')->firstOrFail();
    }

    public function test_month_to_month_rate_increase_sends_notices_and_shows_in_astro(): void
    {
        $c = $this->demo();
        $plan = Plan::where('term', 1)->firstOrFail();
        $c->forceFill(['plan_id' => $plan->id, 'status' => config('corral.weather_statuses')[0]])->saveQuietly();
        Rate::create(['plan_id' => $plan->id, 'market_id' => $c->market_id, 'energy' => 99.9, 'effective_on' => today()->addDays(5)]);
        Artisan::call('et:rate-change-notices');
        $this->assertDatabaseHas('rate_change_notices', ['customer_id' => $c->id, 'new_energy' => 99.9]);
        $this->actingAs($this->user('admin@example.com'))->get(route('astro.rate-notices'))->assertOk()->assertSee($plan->name);
    }

    public function test_unmatched_payment_is_added_then_applied_to_an_account(): void
    {
        $c = $this->demo();
        $before = (float) $c->balance;
        $this->actingAs($this->user('finance@example.com'))->post(route('caboose.unmatched.store'), ['received_on' => today()->toDateString(), 'amount' => 25, 'method' => 'Check', 'payer' => 'Test Payer'])->assertRedirect();
        $p = DB::table('unmatched_payments')->where('payer', 'Test Payer')->first();
        $this->post(route('caboose.unmatched.resolve', $p->id), ['do' => 'apply', 'account' => $c->account])->assertRedirect();
        $this->assertDatabaseHas('unmatched_payments', ['id' => $p->id, 'status' => 'applied', 'customer_id' => $c->id]);
        $this->assertEqualsWithDelta($before - 25, (float) $c->fresh()->balance, 0.001);
        $this->get(route('caboose.unmatched'))->assertOk()->assertSee('Unmatched Payments');
    }

    public function test_customer_asks_for_their_credit_back_and_old_credits_get_an_offer(): void
    {
        $c = $this->demo();
        $c->forceFill(['balance' => -40])->saveQuietly();
        Refund::where('customer_id', $c->id)->delete();
        $this->actingAs($c, 'customer')->get(route('myaccount.bills'))->assertOk()->assertSee('Refund My Credit');
        $this->post(route('myaccount.credit-refund'), ['method' => 'Check'])->assertRedirect();
        $this->assertDatabaseHas('refunds', ['customer_id' => $c->id, 'kind' => 'balance', 'status' => 'requested']);

        $o = Customer::where('id', '!=', $c->id)->firstOrFail();
        $o->forceFill(['balance' => -60, 'credit_since' => today()->subDays(90), 'credit_offer_sent_at' => null])->saveQuietly();
        Refund::where('customer_id', $o->id)->delete();
        Artisan::call('et:credit-refund-offers');
        $this->assertNotNull($o->fresh()->credit_offer_sent_at);
        $this->actingAs($this->user('finance@example.com'), 'web')->get(route('caboose.refunds'))->assertOk()->assertSee('Credit Since');
    }

    public function test_deposit_interest_page_uses_the_reference_rate(): void
    {
        $this->actingAs($this->user('finance@example.com'))->get(route('caboose.deposit-interest', ['year' => now()->year]))->assertOk()->assertSee('3.99%');
    }

    public function test_bad_phone_and_bouncing_email_ask_the_customer_and_clear_on_new_details(): void
    {
        $c = $this->demo();
        $this->actingAs($this->user('csr@example.com'))->post(route('corral.customers.attempts', $c), ['method' => 'call', 'outcome' => 'Disconnected number']);
        $this->assertNotNull($c->fresh()->phone_bad_at);
        $c->fresh()->forceFill(['email_bounced_at' => now()])->saveQuietly();
        $this->actingAs($c->fresh(), 'customer')->get(route('myaccount.dashboard'))->assertOk()->assertSee('aren\'t reaching you', false)->assertSee('We can\'t reach you', false);
        $c->fresh()->update(['phone' => '(555) 010-4477', 'email' => 'new.address@example.com']);
        $this->assertNull($c->fresh()->phone_bad_at);
        $this->assertNull($c->fresh()->email_bounced_at);
    }

    public function test_customer_ticket_shows_when_to_expect_a_reply(): void
    {
        $c = $this->demo();
        $this->actingAs($c, 'customer')->post(route('myaccount.support.store'), ['topic' => 'billing', 'subject' => 'Reply time check', 'body' => 'Hello', 'new_anyway' => 1]);
        $t = SupportTicket::where('subject', 'Reply time check')->firstOrFail();
        $this->get(route('myaccount.support.show', $t->id))->assertOk()->assertSee('Expect a reply by');
    }

    public function test_ticket_opened_in_an_outage_area_is_tagged(): void
    {
        $c = $this->demo();
        SiteNotice::query()->update(['ended_at' => now()]);
        $n = SiteNotice::create(['title' => 'Test outage', 'message' => 'Crews are out', 'tone' => 'outage', 'zips' => (string) $c->zip]);
        $this->assertTrue($n->covers((string) $c->zip));
        $t = SupportTicket::create(['customer_id' => $c->id, 'name' => $c->name, 'email' => $c->email ?? '', 'subject' => 'No power', 'topic' => 'outage', 'channel' => 'My Account', 'status' => 'new', 'priority' => 'high', 'last_activity_at' => now()]);
        $this->assertSame($n->id, $t->site_notice_id);
        $this->actingAs($this->user('admin@example.com'))->get(route('ranger.tickets.show', $t))->assertOk()->assertSee('Test outage');
    }

    public function test_second_ticket_on_the_same_topic_points_to_the_first_and_can_still_be_opened(): void
    {
        $c = $this->demo();
        $this->actingAs($c, 'customer');
        $this->post(route('myaccount.support.store'), ['topic' => 'plan', 'subject' => 'First', 'body' => 'One']);
        $this->post(route('myaccount.support.store'), ['topic' => 'plan', 'subject' => 'Second', 'body' => 'Two'])->assertSessionHas('twin');
        $this->assertDatabaseMissing('support_tickets', ['subject' => 'Second']);
        $this->post(route('myaccount.support.store'), ['topic' => 'plan', 'subject' => 'Second', 'body' => 'Two', 'new_anyway' => 1]);
        $this->assertDatabaseHas('support_tickets', ['subject' => 'Second']);
    }

    public function test_campaign_skips_past_due_accounts_and_estimates_cost(): void
    {
        $c = $this->demo();
        $c->forceFill(['marketing_opt_in' => true, 'phone_type' => 'mobile', 'balance' => 50, 'due_date' => today()->subDays(3)])->saveQuietly();
        $camp = new Campaign(['channel' => 'SMS', 'message' => str_repeat('a', 200), 'audience' => []]);
        $this->assertFalse($camp->audienceQuery()->whereKey($c->id)->exists());
        $this->assertGreaterThanOrEqual(1, $camp->exclusions()['past_due']);
        $this->assertSame(2, $camp->segments());
        $this->assertEqualsWithDelta(1000 * 2 * config('cms.campaigns.cost.sms_segment'), $camp->estimatedCost(1000), 0.01);
    }

    public function test_no_staff_member_asks_for_keeps_or_sees_an_ssn(): void
    {
        // The website sign-up asks for it once for the credit check; nothing stores it and no staff screen or caller check asks for it
        $this->assertFalse(Schema::hasColumn('customers', 'ssn_last4'));
        $this->assertFalse(Schema::hasTable('sensitive_reveals'));
        $this->assertArrayNotHasKey('ssn', config('corral.caller_check.checks'));
        $this->demo()->forceFill(['credit_check' => 'passed', 'credit_checked_at' => now()])->saveQuietly();
        $html = $this->actingAs($this->user('admin@example.com'))->get(route('corral.customers.show', $this->demo()))->assertOk()->getContent();
        $this->assertStringContainsString('SSN used once, not kept', $html);
        $this->assertDoesNotMatchRegularExpression('/name="[^"]*ssn/i', $html);
        $this->assertStringNotContainsString('Hidden Details Shown', $this->get(route('corral.customers.view-log', $this->demo()))->getContent());
        $this->assertStringContainsString('Used once for the credit check, then deleted.', file_get_contents(resource_path('views/frontend/checkout/about.blade.php')));
    }

    public function test_flagged_account_asks_for_a_reason_before_opening(): void
    {
        config(['corral.open_reason_flags' => ['Fraudulent Order']]);
        $c = $this->demo();
        $c->flags()->create(['flag' => 'Fraudulent Order', 'author' => 'Test']);
        $this->actingAs($this->user('csr@example.com'))->get(route('corral.customers.show', $c))->assertRedirect(route('corral.customers.open-reason', $c));
        $this->post(route('corral.customers.open-reason.save', $c), ['why' => 'Customer called in'])->assertRedirect(route('corral.customers.show', $c));
        $this->get(route('corral.customers.show', $c))->assertOk();
        $this->assertDatabaseHas('account_views', ['customer_id' => $c->id, 'reason' => 'Customer called in']);
    }

    public function test_caller_check_unlocks_account_changes(): void
    {
        config(['corral.caller_check.roles' => ['Customer Service']]);
        $c = $this->demo();
        $this->actingAs($this->user('csr@example.com'))->post(route('corral.customers.action.run', [$c, 'balanced-billing']))->assertSessionHasErrors('caller');
        $this->post(route('corral.customers.caller-check', $c), ['caller' => $c->name, 'checks' => ['name', 'address']])->assertSessionHasNoErrors();
        $this->post(route('corral.customers.action.run', [$c, 'balanced-billing']))->assertSessionDoesntHaveErrors('caller');
    }

    public function test_closed_account_cleanup_removes_details_but_keeps_held_accounts(): void
    {
        [$old, $held] = Customer::where('account', '!=', '1219000000')->orderBy('id')->take(2)->get();
        foreach ([$old, $held] as $c) {
            $c->forceFill(['status' => 'Cancelled', 'closed_on' => today()->subYears(8), 'balance' => 0, 'records_hold_at' => null])->saveQuietly();
        }
        $held->forceFill(['records_hold_at' => now(), 'records_hold_reason' => 'Legal'])->saveQuietly();
        Artisan::call('et:closed-account-cleanup');
        $this->assertNotNull($old->fresh()->anonymized_at);
        $this->assertNull($old->fresh()->email);
        $this->assertNull($held->fresh()->anonymized_at);
    }

    public function test_lead_places_and_lifts_a_records_hold(): void
    {
        $c = $this->demo();
        $this->actingAs($this->user('lead@example.com'))->post(route('corral.customers.records-hold', $c), ['hold_reason' => 'PUC complaint'])->assertRedirect();
        $this->assertNotNull($c->fresh()->records_hold_at);
        $this->post(route('corral.customers.records-hold', $c))->assertRedirect();
        $this->assertNull($c->fresh()->records_hold_at);
    }

    public function test_auditor_can_look_but_not_change(): void
    {
        $c = $this->demo();
        $this->actingAs($this->user('auditor@example.com'))->get(route('corral.customers.show', $c))->assertOk();
        $this->get(route('caboose.unmatched'))->assertOk();
        $n = DB::table('contact_attempts')->count();
        $this->post(route('corral.customers.attempts', $c), ['method' => 'call', 'outcome' => 'No answer'])->assertSessionHasErrors('read_only');
        $this->assertSame($n, DB::table('contact_attempts')->count());
    }

    public function test_api_failures_tell_sheriff_once(): void
    {
        $api = config('admin.integrations')[array_key_first(config('admin.integrations'))]['name'];
        foreach (range(1, 6) as $i) {
            ApiLog::create(['api' => $api, 'action' => 'test', 'status' => 500, 'response_ms' => 100, 'created_at' => now()]);
        }
        Artisan::call('et:api-error-spikes');
        Artisan::call('et:api-error-spikes');
        $this->assertSame(1, AdminNotification::where('kind', 'api_spike')->where('title', $api.' is failing')->distinct('title')->count('title'));
    }

    public function test_slow_pages_queue_forecast_promo_repeats_and_wrong_area_pages(): void
    {
        $this->actingAs($this->user('admin@example.com'))->get(route('sheriff.slow-pages'))->assertOk()->assertSee('caboose.cash');
        $this->get(route('corral.queue-forecast'))->assertOk()->assertSee('By Hour');
        $this->get(route('caboose.channels'))->assertOk()->assertSee('Promo Codes Used Twice')->assertSee('Same card');
        $this->get(route('corral.area-mismatches'))->assertOk()->assertSee('Wrong Utility Area');
    }
}

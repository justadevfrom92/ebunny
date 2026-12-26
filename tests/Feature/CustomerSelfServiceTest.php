<?php

namespace Tests\Feature;

use App\Models\ContactLog;
use App\Models\Customer;
use App\Models\CustomerProduct;
use App\Models\MeterRead;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\PeakDay;
use App\Models\PlanTerm;
use App\Models\Refund;
use App\Models\User;
use App\Services\AccountActions;
use App\Support\AutoPayNudge;
use App\Support\Budget;
use App\Support\ContactPrefs;
use App\Support\FinalBill;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class CustomerSelfServiceTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function demo(): Customer
    {
        return Customer::where('account', '1219000000')->firstOrFail();
    }

    private function admin(): User
    {
        return User::where('email', 'admin@example.com')->firstOrFail();
    }

    public function test_contact_choice_changes_how_a_routine_message_goes(): void
    {
        $c = $this->demo();
        $c->update(['phone_type' => 'mobile', 'contact_prefs' => ['payments' => 'email']]);
        $this->assertSame('payments', ContactPrefs::topic('Payment receipt'));
        (new AccountActions($c, null, 'System'))->alert('SMS', 'Payment receipt', 'Thanks');
        $this->assertTrue(ContactLog::where('customer_id', $c->id)->where('template', 'Payment receipt')->where('channel', 'Email')->exists());
        $this->assertFalse(ContactLog::where('customer_id', $c->id)->where('template', 'Payment receipt')->where('channel', 'SMS')->exists());

        // Both: a caller that sends text and email itself doesn't make doubles
        $c->update(['contact_prefs' => ['plan' => 'both']]);
        $a = new AccountActions($c->fresh(), null, 'System');
        $a->alert('Email', 'Move-out reminder', 'Soon');
        $a->alert('SMS', 'Move-out reminder', 'Soon');
        $this->assertSame(1, ContactLog::where('customer_id', $c->id)->where('template', 'Move-out reminder')->where('channel', 'Email')->count());
        $this->assertSame(1, ContactLog::where('customer_id', $c->id)->where('template', 'Move-out reminder')->where('channel', 'SMS')->count());

        // Saved from My Account; a landline can't pick texts
        $this->actingAs($c, 'customer')->put(route('myaccount.contact-prefs'), ['prefs' => ['bills' => 'email', 'peak' => ''], 'peak_alerts' => 1])->assertRedirect();
        $this->assertSame(['bills' => 'email'], $c->fresh()->contact_prefs);
        $this->assertTrue($c->fresh()->peak_alerts);
        $c->update(['phone_type' => 'landline']);
        $this->put(route('myaccount.contact-prefs'), ['prefs' => ['bills' => 'text']])->assertSessionHasErrors('prefs');
        $this->get(route('myaccount.profile'))->assertOk()->assertSee('How We Contact You')->assertSee('Monthly Budget');
    }

    public function test_budget_alert_goes_once_a_cycle(): void
    {
        $c = $this->demo();
        $last = $c->bills()->orderByDesc('billed_on')->first();
        $from = ($last->period_end ?? $last->billed_on)->copy()->addDay();
        MeterRead::where('customer_id', $c->id)->where('read_on', '>=', $from)->delete();
        foreach (range(0, 9) as $i) {
            if ($from->copy()->addDays($i)->lte(today())) {
                MeterRead::create(['customer_id' => $c->id, 'read_on' => $from->copy()->addDays($i), 'kwh' => 90]);
            }
        }
        $this->actingAs($c, 'customer')->put(route('myaccount.budget'), ['budget_amount' => 10])->assertSessionHasErrors('budget_amount');
        $this->put(route('myaccount.budget'), ['budget_amount' => 30])->assertRedirect();
        $c->refresh();
        $s = Budget::status($c);
        $this->assertNotNull($s);
        $this->assertTrue($s['over']);
        Artisan::call('et:budget-alerts');
        $this->assertSame(1, ContactLog::where('customer_id', $c->id)->where('template', 'Budget alert')->count());
        Artisan::call('et:budget-alerts');
        $this->assertSame(1, ContactLog::where('customer_id', $c->id)->where('template', 'Budget alert')->count());
        $this->get(route('myaccount.dashboard'))->assertOk()->assertSee('over</b> your $30 budget', false);
        $this->put(route('myaccount.budget'), ['budget_amount' => ''])->assertRedirect();
        $this->assertNull($c->fresh()->budget_amount);
    }

    public function test_autopay_suggestion_for_on_time_payers(): void
    {
        $c = Customer::where('autopay', false)->where('status', 'Good - On Flow')->has('paymentMethods')->firstOrFail();
        $c->update(['prepaid' => false, 'autopay_nudged_at' => null]);
        PaymentMethod::where('customer_id', $c->id)->update(['removed_at' => null]);
        foreach ($c->bills()->orderByDesc('billed_on')->limit(4)->get() as $b) {
            $b->update(['due_on' => $b->billed_on->copy()->addDays(20)->min(today()), 'paid_on' => $b->billed_on->copy()->addDays(5)->min(today())]);
        }
        $this->assertTrue(AutoPayNudge::fits($c->fresh()));
        Artisan::call('et:autopay-nudge');
        $this->assertTrue(ContactLog::where('customer_id', $c->id)->where('template', 'AutoPay reminder')->exists());
        $this->assertNotNull($c->fresh()->autopay_nudged_at);
        $this->assertFalse(AutoPayNudge::due($c->fresh()));
        $this->actingAs($c, 'customer')->get(route('myaccount.dashboard'))->assertSee('Turn On AutoPay');
    }

    public function test_split_payment_makes_two_payments(): void
    {
        $c = $this->demo();
        $m1 = PaymentMethod::where('customer_id', $c->id)->whereNull('removed_at')->first();
        $m2 = PaymentMethod::create(['customer_id' => $c->id, 'type' => 'Credit Card', 'vendor' => 'Stripe', 'last4' => '1881', 'expires' => '12/2030', 'nickname' => 'Second Card', 'autopay' => false]);
        $before = Payment::where('customer_id', $c->id)->count();
        $this->actingAs($c, 'customer')->get(route('myaccount.pay'))->assertSee('Split this payment');
        $this->post(route('myaccount.pay.store'), ['choice' => 'other', 'amount' => 100, 'method' => $m1->id, 'when' => 'now', 'split' => 1, 'method_2' => $m1->id, 'split_amount' => 40])->assertSessionHasErrors('method_2');
        $this->post(route('myaccount.pay.store'), ['choice' => 'other', 'amount' => 100, 'method' => $m1->id, 'when' => 'now', 'split' => 1, 'method_2' => $m2->id, 'split_amount' => 100])->assertSessionHasErrors('split_amount');
        $this->post(route('myaccount.pay.store'), ['choice' => 'other', 'amount' => 100, 'method' => $m1->id, 'when' => 'now', 'split' => 1, 'method_2' => $m2->id, 'split_amount' => 40])->assertRedirect(route('myaccount.bills'));
        $new = Payment::where('customer_id', $c->id)->latest('id')->limit(2)->get();
        $this->assertSame($before + 2, Payment::where('customer_id', $c->id)->count());
        $this->assertEqualsCanonicalizing([40.0, 60.0], $new->pluck('amount')->map(fn ($a) => (float) $a)->all());
        $this->assertEqualsCanonicalizing([$m1->id, $m2->id], $new->pluck('payment_method_id')->all());
    }

    public function test_plan_ending_banner_final_bill_deposit_refunds_history_pdf(): void
    {
        $c = $this->demo();
        PlanTerm::where('customer_id', $c->id)->where('status', 'pending')->delete();
        PlanTerm::where('customer_id', $c->id)->where('status', 'current')->update(['contract_end' => today()->addDays(12)]);
        $this->actingAs($c, 'customer')->get(route('myaccount.dashboard'))->assertSee('Your plan ends in 12 days');
        $this->get(route('myaccount.plan'))->assertDontSee('Your plan ends in')->assertSee('Your Plan History');

        $fb = FinalBill::estimate($c, today()->addDays(10));
        $this->assertNotNull($fb);
        $this->assertGreaterThan(0, $fb['charges']);
        $this->assertEqualsWithDelta($fb['balance'] + $fb['charges'] - $fb['deposit'], $fb['total'], 0.01);
        $this->withSession(['move' => ['kind' => 'stop', 'stop_date' => today()->addDays(10)->toDateString()]])->get(route('myaccount.transfer', ['step' => 4]))->assertSee('Estimated Final Bill');

        $c->update(['deposit_held' => 150]);
        Refund::create(['customer_id' => $c->id, 'kind' => 'balance', 'amount' => 25, 'method' => 'Check', 'reason' => 'Overpaid', 'status' => 'approved', 'decided_at' => now()]);
        $this->get(route('myaccount.bills'))->assertSee('Your Deposit')->assertSee('$150.00')->assertSee('Refunds')->assertSee('credit balance refund');

        $res = $this->get(route('myaccount.payment-history'));
        $res->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $res->getContent());
        $this->get(route('myaccount.payment-history', ['months' => 24]))->assertOk();
    }

    public function test_peak_days_send_to_perks_members_and_opt_ins(): void
    {
        $member = Customer::where('status', 'Good - On Flow')->whereNotNull('phone')->firstOrFail();
        CustomerProduct::firstOrCreate(['customer_id' => $member->id, 'product' => 'Peak Perks', 'removed_at' => null]);
        $optIn = Customer::where('status', 'Good - On Flow')->where('id', '!=', $member->id)->whereDoesntHave('products', fn ($q) => $q->whereIn('product', ['Peak Perks', 'Peak Perks+']))->firstOrFail();
        $optIn->update(['peak_alerts' => true]);
        $other = Customer::where('status', 'Good - On Flow')->whereNotIn('id', [$member->id, $optIn->id])->where('peak_alerts', false)->whereDoesntHave('products', fn ($q) => $q->whereIn('product', ['Peak Perks', 'Peak Perks+']))->firstOrFail();

        $this->actingAs($this->admin(), 'web')->get(route('rodeo.peak-days'))->assertOk()->assertSee('Add a Peak Day');
        $this->post(route('rodeo.peak-days.store'), ['day' => today()->addDay()->toDateString(), 'start_hour' => 17, 'end_hour' => 15])->assertSessionHasErrors('end_hour');
        $this->post(route('rodeo.peak-days.store'), ['day' => today('America/Chicago')->addDay()->toDateString(), 'start_hour' => 14, 'end_hour' => 19, 'note' => 'Thanks!'])->assertRedirect();
        $d = PeakDay::latest('id')->firstOrFail();
        $ids = $d->recipients()->pluck('id');
        $this->assertTrue($ids->contains($member->id));
        $this->assertTrue($ids->contains($optIn->id));
        $this->assertFalse($ids->contains($other->id));

        Artisan::call('et:peak-day-alerts');
        $this->assertNotNull($d->fresh()->sent_at);
        $this->assertTrue(ContactLog::where('customer_id', $optIn->id)->where('template', 'Peak day alert')->exists());
        $this->assertStringContainsString('Peak Perks', (string) ContactLog::where('customer_id', $member->id)->where('template', 'Peak day alert')->value('body'));
        $this->post(route('rodeo.peak-days.send', $d))->assertNotFound();
    }
}

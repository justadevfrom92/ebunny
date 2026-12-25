<?php

namespace Tests\Feature;

use App\Models\BillDispute;
use App\Models\ContactLog;
use App\Models\Customer;
use App\Models\DisconnectHold;
use App\Models\LeadApproval;
use App\Models\LedgerEntry;
use App\Models\MeterRead;
use App\Models\PaymentExtension;
use App\Models\PaymentPlan;
use App\Models\User;
use App\Services\Products;
use App\Support\BalancedTrueUp;
use App\Support\BillingChoices;
use App\Support\FeeWaivers;
use App\Support\PastDue;
use App\Support\PaymentExtensions;
use App\Support\Prepaid;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BillingToolsTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function admin(): User
    {
        return User::where('email', 'admin@example.com')->firstOrFail();
    }

    public function test_balanced_billing_true_up_preview(): void
    {
        $c = Customer::where('account', '1219012357')->firstOrFail();
        $s = BalancedTrueUp::status($c);
        $bills = $c->bills()->where('billed_on', '>=', $c->balanced_since)->get();
        $this->assertGreaterThan(0, $s['bills']);
        $this->assertSame($bills->count(), $s['bills']);
        $this->assertEqualsWithDelta($bills->sum('amount') - $bills->count() * (float) $c->balanced_amount, $s['diff'], 0.01);
        $this->actingAs($c, 'customer')->get(route('myaccount.products'))->assertOk()->assertSee('Your true-up so far')->assertSee('$'.number_format($s['actual'], 2));
    }

    public function test_due_date_reminder(): void
    {
        $c = Customer::where('status', 'Good - On Flow')->where('autopay', false)->whereNotNull('email')->firstOrFail();
        $c->update(['balance' => 75, 'bill_due_day' => today()->addDays(3)->day <= 28 ? today()->addDays(3)->day : null, 'due_date' => today()->addDays(3)]);
        $due = BillingChoices::nextDue($c->fresh());
        $days = (int) today()->diffInDays($due, false);
        $this->actingAs($c, 'customer')->put(route('myaccount.due-reminder'), ['days' => 9])->assertSessionHasErrors('days');
        $this->actingAs($c, 'customer')->put(route('myaccount.due-reminder'), ['days' => 3])->assertRedirect();
        Customer::whereKeyNot($c->id)->update(['due_reminder_days' => null]);
        if ($days === 3) {
            $this->artisan('et:due-reminders')->expectsOutputToContain('1 due date reminder sent')->assertSuccessful();
            $this->assertTrue(ContactLog::where('customer_id', $c->id)->where('template', 'Due date reminder')->exists());
        }
        $this->artisan('et:due-reminders')->expectsOutputToContain('No due date reminders today')->assertSuccessful();
    }

    public function test_payment_extension_once(): void
    {
        $c = Customer::where('status', 'Good - On Flow')->whereHas('bills')->whereDoesntHave('paymentPlans', fn ($q) => $q->where('status', 'active'))->firstOrFail();
        $c->bills()->update(['paid_on' => today()]);
        $b = $c->bills()->latest('billed_on')->first();
        $b->update(['paid_on' => null, 'due_on' => today()->addDays(10)]);
        $c->update(['balance' => 90]);
        $this->assertStringContainsString('starting', PaymentExtensions::whyNot($c));   // too early
        $b->update(['due_on' => today()->addDays(2)]);
        $this->assertNull(PaymentExtensions::whyNot($c));
        $this->actingAs($c, 'customer')->get(route('myaccount.bills'))->assertOk()->assertSee('Need More Time to Pay?')->assertSee('Move My Due Date');
        $this->actingAs($c, 'customer')->post(route('myaccount.more-time'))->assertRedirect();
        $this->assertTrue($b->fresh()->due_on->gt(today()->addDays(8)));
        $this->assertSame(1, PaymentExtension::where('customer_id', $c->id)->count());
        $this->assertStringContainsString('already had more time', PaymentExtensions::whyNot($c->fresh()));
    }

    public function test_prepaid_low_funds_alert(): void
    {
        $c = Customer::where('status', 'Good - On Flow')->whereHas('bills', fn ($q) => $q->where('kwh', '>', 0))->whereNotNull('phone')->where('prepaid', false)->firstOrFail();
        foreach (range(1, 7) as $i) {
            MeterRead::updateOrCreate(['customer_id' => $c->id, 'read_on' => today()->subDays($i)->toDateString()], ['kwh' => 40]);
        }
        $c->update(['prepaid' => true, 'balance' => -8, 'prepaid_alerted_at' => null]);
        $s = Prepaid::status($c);
        $this->assertSame(8.0, $s['funds']);
        $this->assertLessThanOrEqual(5, $s['days']);
        Customer::whereKeyNot($c->id)->update(['prepaid' => false]);
        $this->artisan('et:prepaid-alerts')->expectsOutputToContain('1 low-funds alert sent')->assertSuccessful();
        $this->artisan('et:prepaid-alerts')->expectsOutputToContain('No prepaid accounts running low')->assertSuccessful();
        $this->actingAs($c, 'customer')->get(route('myaccount.dashboard'))->assertOk()->assertSee('Prepaid Balance')->assertSee('$8.00');
    }

    public function test_bill_dispute_pauses_past_due_and_is_settled(): void
    {
        $c = Customer::where('status', 'Good - On Flow')->whereHas('bills')->firstOrFail();
        PaymentPlan::where('customer_id', $c->id)->update(['status' => 'completed']);
        $b = $c->bills()->latest('billed_on')->first();
        $b->update(['paid_on' => null, 'due_on' => today()->subDays(12)]);
        $c->update(['balance' => 140]);
        $this->actingAs($this->admin())->post(route('corral.customers.action.run', [$c, 'open-dispute']), ['bill' => $b->id, 'amount' => 30, 'reason' => 'Estimated read'])->assertRedirect();
        $d = BillDispute::where('customer_id', $c->id)->firstOrFail();
        $this->assertNull(PastDue::run($c->fresh()), 'reminders wait while a dispute is open');
        $this->get(route('corral.disputes'))->assertOk()->assertSee('#'.$d->id);
        $this->post(route('corral.disputes.resolve', $d), ['outcome' => 'credited', 'credit_amount' => 50, 'resolution' => 'x'])->assertSessionHasErrors('credit_amount');
        $this->post(route('corral.disputes.resolve', $d), ['outcome' => 'credited', 'credit_amount' => 20, 'resolution' => 'Read was estimated'])->assertRedirect();
        $this->assertSame('credited', $d->fresh()->status);
        $this->assertTrue(LedgerEntry::where('customer_id', $c->id)->where('description', 'Bill dispute #'.$d->id.' credit')->where('amount', 20)->exists());
        $this->assertNotNull(PastDue::run($c->fresh()));
    }

    public function test_disconnect_hold_moves_the_date_and_holds_notices(): void
    {
        $c = Customer::where('status', 'Good - On Flow')->whereHas('bills')->whereNotNull('zip')->firstOrFail();
        PaymentPlan::where('customer_id', $c->id)->update(['status' => 'completed']);
        $b = $c->bills()->latest('billed_on')->first();
        $b->update(['paid_on' => null, 'due_on' => today()->subDays(11)]);
        $c->update(['balance' => 140]);
        $plain = PastDue::disconnectOn($b->fresh());
        $this->actingAs($this->admin())->post(route('caboose.holds.store'), ['starts_on' => today()->subDay()->toDateString(), 'ends_on' => $plain->toDateString(), 'reason' => 'Heat', 'zips' => substr($c->zip, 0, 3)])->assertRedirect();
        $this->assertTrue(PastDue::disconnectOn($b->fresh())->isSameDay($plain->copy()->addDay()));
        $this->assertNull(PastDue::run($c->fresh()), 'no disconnect notice on a hold day');
        $this->get(route('caboose.holds'))->assertOk()->assertSee('Heat')->assertSee('In effect');
        $h = DisconnectHold::latest('id')->first();
        $this->assertFalse($h->covers('99999'));
    }

    public function test_paperless_credit_once_and_fee_waiver_limits(): void
    {
        $c = Customer::where('status', 'Good - On Flow')->where('paperless', false)->whereNull('paperless_credited_at')->firstOrFail();
        Products::add($c, 'Paperless Billing');
        Products::remove($c->fresh(), 'Paperless Billing');
        Products::add($c->fresh(), 'Paperless Billing');
        $this->assertSame(1, LedgerEntry::where('customer_id', $c->id)->where('description', 'Paperless sign-up credit')->count());
        $this->actingAs($this->admin())->get(route('caboose.paperless'))->assertOk()->assertSee('Paperless Sign-Ups')->assertSee($c->account);

        $csr = User::where('email', 'csr@example.com')->firstOrFail();
        $fee = LedgerEntry::create(['customer_id' => $c->id, 'kind' => 'debit', 'amount' => 25, 'description' => 'Returned payment fee', 'status' => 'applied']);
        $fee2 = LedgerEntry::create(['customer_id' => $c->id, 'kind' => 'debit', 'amount' => 10, 'description' => 'Late fee', 'status' => 'applied']);
        LedgerEntry::where('customer_id', $c->id)->where('description', 'like', 'Fee waived: %')->delete();
        $this->assertNull(FeeWaivers::needsLead($c, $fee, $csr));
        $this->actingAs($csr)->post(route('corral.customers.action.run', [$c, 'waive-fee']), ['fee' => $fee->id, 'reason' => 'First time'])->assertRedirect();
        $this->assertTrue(LedgerEntry::where('description', 'Fee waived: Returned payment fee (#'.$fee->id.')')->exists());
        $this->assertFalse(FeeWaivers::fees($c)->contains('id', $fee->id), 'a waived fee is not offered again');
        $this->assertNotNull(FeeWaivers::needsLead($c, $fee2, $csr), 'the second in a year goes to a Lead');
        $this->actingAs($csr)->post(route('corral.customers.action.run', [$c, 'waive-fee']), ['fee' => $fee2->id, 'reason' => 'Again'])->assertRedirect();
        $this->assertFalse(LedgerEntry::where('description', 'Fee waived: Late fee (#'.$fee2->id.')')->exists());
        $this->assertTrue(LeadApproval::where('customer_id', $c->id)->where('action', 'waive-fee')->exists());
    }
}

<?php

namespace Tests\Feature;

use App\Models\AdminNotification;
use App\Models\Bill;
use App\Models\CommissionPayment;
use App\Models\ContactLog;
use App\Models\ContractLetter;
use App\Models\Customer;
use App\Models\CustomerFlag;
use App\Models\SiteNotice;
use App\Models\User;
use App\Support\BillCharges;
use App\Support\ClosingChecklist;
use App\Support\Commissions;
use App\Support\ContractLetters;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProgramsTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function admin(): User
    {
        return User::where('email', 'admin@example.com')->firstOrFail();
    }

    public function test_closing_checklist(): void
    {
        $c = Customer::where('status', 'Good - On Flow')->where('deposit_held', '>', 0)->firstOrFail();
        $c->update(['status' => 'Dropped - Churned']);
        $this->assertTrue($c->closed_on->isToday(), 'closing starts when the status becomes a leaving one');

        $items = ClosingChecklist::check($c);
        $this->assertFalse($items['deposit']['done']);
        $this->assertFalse($items['final_bill']['done']);
        $this->assertFalse($items['utility']['done']);

        Bill::create(['customer_id' => $c->id, 'reference' => 'FINAL-1', 'billed_on' => today(), 'due_on' => today()->addDays(20), 'kwh' => 300, 'amount' => 41.20]);
        $c->update(['deposit_held' => 0, 'balance' => 0]);
        $items = ClosingChecklist::check($c->fresh());
        $this->assertTrue($items['final_bill']['done']);
        $this->assertTrue($items['deposit']['done']);
        $this->assertTrue($items['balance']['done']);

        $this->actingAs($this->admin())->post(route('corral.customers.closing', $c), ['item' => 'utility'])->assertRedirect();
        $this->assertTrue(ClosingChecklist::check($c->fresh())['utility']['done']);
        $this->get(route('corral.customers.show', $c))->assertOk()->assertSee('Closing Checklist')->assertSee('Marked done by '.$this->admin()->name);
        $this->get(route('corral.closing'))->assertOk()->assertSee($c->account);

        // Coming back clears it
        $c->update(['status' => 'Good - On Flow']);
        $this->assertNull($c->fresh()->closed_on);
    }

    public function test_outage_history_and_recent_outages_for_a_zip(): void
    {
        $this->actingAs($this->admin())->get(route('lando.outages'))->assertOk()->assertSee('Storm outages in west Houston')->assertSee('4 hr 10 min');
        $this->get(route('lando.outages', ['zip' => '75201']))->assertOk()->assertSee('Equipment failure downtown Dallas')->assertDontSee('Storm outages in west Houston');

        $this->get(route('outages', ['zip' => '77082']))->assertOk()->assertSee('Recent outages in 77082')->assertSee('Storm outages in west Houston')->assertDontSee('Flooding outages');   // 290 days ago
        $this->get(route('outages', ['zip' => '79999']))->assertOk()->assertSee('No outages posted for 79999');
        $n = SiteNotice::where('title', 'Storm outages in west Houston')->firstOrFail();
        $this->assertSame('4 hr 10 min', $n->lengthLabel());
    }

    public function test_contract_letters_print_and_mail(): void
    {
        $due = ContractLetters::due()->get();
        $this->assertGreaterThan(0, $due->count());
        $t = $due->first();
        $this->actingAs($this->admin())->get(route('corral.contract-letters'))->assertOk()->assertSee($t->customer->account);
        $this->post(route('corral.contract-letters.print'), ['ids' => [$t->id]])->assertOk()
            ->assertSee('Your electricity contract ends '.$t->contract_end->format('F j, Y'))->assertSee($t->customer->name);
        $letter = ContractLetter::where('plan_term_id', $t->id)->firstOrFail();
        $this->assertNotNull($letter->printed_at);
        $this->assertFalse(ContractLetters::due()->whereKey($t->id)->exists(), 'printed letters leave To Print');

        $this->post(route('corral.contract-letters.print'), ['ids' => [$letter->id], 'reprint' => 1])->assertOk()->assertSee($t->customer->name);
        $this->post(route('corral.contract-letters.mailed'), ['ids' => [$letter->id]])->assertRedirect();
        $this->assertNotNull($letter->fresh()->mailed_at);
        $this->get(route('corral.contract-letters', ['tab' => 'mailed']))->assertOk()->assertSee($t->customer->account);

        // Customers on email (paperless) don't get one
        $t2 = $due->get(1);
        $t2->customer->forceFill(['paperless' => true])->saveQuietly();
        if ($t2->customer->email) {
            $this->assertFalse(ContractLetters::due()->whereKey($t2->id)->exists());
        }
    }

    public function test_low_income_discount_on_bills_and_renewal_reminder(): void
    {
        $c = Customer::where('status', 'Good - On Flow')->whereNull('low_income_certified_on')->whereHas('bills')->whereNotNull('email')->firstOrFail();
        $this->actingAs($this->admin())->post(route('corral.customers.action.run', [$c, 'low-income']), ['certified' => today()->subMonths(11)->subDays(20)->toDateString(), 'proof' => 'Benefit card'])->assertRedirect();
        $c->refresh();
        $this->assertTrue($c->lowIncomeOn());
        $this->assertTrue($c->low_income_expires_on->isSameDay(today()->subMonths(11)->subDays(20)->addMonths(12)->subDay()));

        $bill = new Bill(['customer_id' => $c->id, 'kwh' => 900, 'amount' => 0, 'billed_on' => today(), 'period_start' => today()->subDays(29), 'period_end' => today()]);
        $bill->setRelation('customer', $c)->setRelation('charges', collect());
        $line = BillCharges::derive($bill, false)->firstWhere('label', 'Low-income discount');
        $this->assertSame(-10.0, (float) $line['amount']);

        Customer::whereKeyNot($c->id)->whereNotNull('low_income_certified_on')->update(['low_income_reminded_on' => today()]);
        $this->artisan('et:low-income-renewals')->expectsOutputToContain('1 re-certification reminder sent')->assertSuccessful();
        $this->assertTrue(ContactLog::where('customer_id', $c->id)->where('template', 'Low-income discount renewal')->exists());
        $this->artisan('et:low-income-renewals')->expectsOutputToContain('No low-income renewals due')->assertSuccessful();
        $this->get(route('caboose.low-income', ['show' => 'ending']))->assertOk()->assertSee($c->account);

        $this->post(route('corral.customers.action.run', [$c, 'low-income-end']), ['reason' => 'No longer qualifies'])->assertRedirect();
        $this->assertFalse($c->fresh()->lowIncomeOn());
        $this->assertNull(BillCharges::derive($bill->setRelation('customer', $c->fresh()), false)->firstWhere('label', 'Low-income discount'));
    }

    public function test_critical_care_needs_an_end_date_reminds_and_tells_leads(): void
    {
        $flag = config('corral.critical_care.flag');
        $c = Customer::where('status', 'Good - On Flow')->whereDoesntHave('flags', fn ($f) => $f->where('flag', $flag))->whereNotNull('email')->firstOrFail();
        $this->actingAs($this->admin())->post(route('corral.customers.flags.add', $c), ['flag' => $flag])->assertSessionHasErrors('expires_on');
        $this->post(route('corral.customers.flags.add', $c), ['flag' => $flag, 'expires_on' => today()->addDays(10)->toDateString()])->assertRedirect();
        $f = CustomerFlag::where('customer_id', $c->id)->where('flag', $flag)->firstOrFail();

        CustomerFlag::where('flag', $flag)->where('id', '!=', $f->id)->update(['reminded_on' => today(), 'expiry_noticed_at' => now()]);
        $this->artisan('et:critical-care-renewals')->expectsOutputToContain('1 reminder sent, 0 ended')->assertSuccessful();
        $this->assertTrue(ContactLog::where('customer_id', $c->id)->where('template', 'Critical care renewal')->exists());

        $f->update(['expires_on' => today()->subDay()]);
        $this->artisan('et:critical-care-renewals')->expectsOutputToContain('1 ended certification')->assertSuccessful();
        $this->assertTrue(AdminNotification::where('kind', 'critical-care')->where('title', 'like', '%'.$c->account.'%')->exists());
        $this->assertNull($f->fresh()->removed_at, 'the flag stays on');
        $this->artisan('et:critical-care-renewals')->expectsOutputToContain('0 ended')->assertSuccessful();

        $this->get(route('corral.critical-care'))->assertOk()->assertSee($c->account);
        $this->post(route('corral.critical-care.renew', $f), ['expires_on' => today()->addYear()->toDateString()])->assertRedirect();
        $this->assertTrue($f->fresh()->expires_on->isSameDay(today()->addYear()));
        $this->assertNull($f->fresh()->expiry_noticed_at);
    }

    public function test_partner_commissions_and_mark_paid(): void
    {
        $month = today()->startOfMonth()->subMonth();
        $row = Commissions::month($month)->first(fn ($r) => $r['amount'] > 0 && ! $r['paid']);
        $this->assertNotNull($row);
        $p = $row['partner'];
        $expected = round($row['accounts']->sum(fn ($a) => $p->commission_basis === 'kwh' ? $a['kwh'] * $p->commission_rate : $a['revenue'] * $p->commission_rate), 2);
        $this->assertSame($expected, $row['amount']);

        $csr = User::where('email', 'csr@example.com')->firstOrFail();
        $this->actingAs($csr)->get(route('corral.crm.commissions', ['month' => $month->format('Y-m')]))->assertOk()->assertSee($p->name)->assertDontSee('Mark Paid');
        $this->post(route('corral.crm.commissions.pay', $p), ['month' => $month->format('Y-m')])->assertForbidden();

        $this->actingAs($this->admin())->post(route('corral.crm.commissions.pay', $p), ['month' => $month->format('Y-m'), 'reference' => 'CHK 2001'])->assertRedirect();
        $paid = CommissionPayment::where('crm_partner_id', $p->id)->where('month', $month->format('Y-m'))->firstOrFail();
        $this->assertSame($expected, (float) $paid->amount);
        $this->post(route('corral.crm.commissions.pay', $p), ['month' => $month->format('Y-m')])->assertStatus(422);
        $this->get(route('corral.crm.commissions', ['month' => $month->format('Y-m'), 'partner' => $p->id]))->assertOk()->assertSee('CHK 2001')->assertSee($row['accounts']->first()['customer']->account);
    }
}

<?php

namespace Tests\Feature;

use App\Models\Bill;
use App\Models\Customer;
use App\Models\LedgerEntry;
use App\Models\MeterRead;
use App\Models\Plan;
use App\Models\PlanTerm;
use App\Models\TdspFee;
use App\Models\User;
use App\Support\BillCharges;
use App\Support\BillExplainer;
use App\Support\BillShock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class BillExplainerTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    /**
     * A customer with two bills built from known numbers:
     *  Oct bill: Sep 1–30 (30 days), 900 kWh, plan A at 10¢, base $4.95, delivery 5¢ + $4.00, a $25 credit
     *  Nov bill: Oct 1–Nov 1 (32 days), 1,280 kWh, plan B at 12¢ (contract A ended), base $4.95, delivery 5.5¢ + $4.50, a $10 late fee
     */
    private function scenario(): array
    {
        $c = Customer::where('account', '1219000000')->firstOrFail();
        $c->bills()->delete();
        $c->planTerms()->delete();
        $mkt = $c->market_id;
        TdspFee::where('market_id', $mkt)->delete();
        TdspFee::create(['market_id' => $mkt, 'per_kwh' => 5.0, 'per_bill' => 4.00, 'effective_on' => '2025-01-01']);
        TdspFee::create(['market_id' => $mkt, 'per_kwh' => 5.5, 'per_bill' => 4.50, 'effective_on' => '2025-10-01']);
        [$planA, $planB] = Plan::where('mrc', 4.95)->orderBy('id')->take(2)->get()->all();
        PlanTerm::create(['customer_id' => $c->id, 'plan_id' => $planA->id, 'rate_class' => 'R', 'energy_charge' => 0.10, 'rate_2000' => 15, 'ordered_at' => '2024-08-01', 'contract_start' => '2024-09-01', 'contract_end' => '2025-09-30', 'status' => 'ended']);
        PlanTerm::create(['customer_id' => $c->id, 'plan_id' => $planB->id, 'rate_class' => 'R', 'energy_charge' => 0.12, 'rate_2000' => 17, 'ordered_at' => '2025-09-15', 'contract_start' => '2025-10-01', 'contract_end' => '2026-09-30', 'status' => 'current']);
        $oct = Bill::create(['customer_id' => $c->id, 'reference' => 'T-OCT', 'billed_on' => '2025-10-02', 'period_start' => '2025-09-01', 'period_end' => '2025-09-30', 'kwh' => 900, 'amount' => 0]);
        $nov = Bill::create(['customer_id' => $c->id, 'reference' => 'T-NOV', 'billed_on' => '2025-11-03', 'period_start' => '2025-10-01', 'period_end' => '2025-11-01', 'kwh' => 1280, 'amount' => 0]);
        LedgerEntry::create(['customer_id' => $c->id, 'kind' => 'credit', 'amount' => 25, 'description' => '$25 Bill Credit', 'status' => 'applied', 'bill_id' => $oct->id]);
        LedgerEntry::create(['customer_id' => $c->id, 'kind' => 'debit', 'amount' => 10, 'description' => 'Late fee', 'status' => 'applied', 'bill_id' => $nov->id]);
        BillCharges::store($oct->fresh(), true);
        BillCharges::store($nov->fresh(), true);

        return [$c, $oct->fresh(), $nov->fresh(), $planA, $planB];
    }

    public function test_charges_come_from_the_rates_in_effect(): void
    {
        [, $oct, $nov] = $this->scenario();
        $l = BillCharges::lines($oct)->keyBy('kind');
        $this->assertSame([90.0, 4.95, 45.0, 4.0, -25.0], [$l['energy']['amount'], $l['base']['amount'], $l['delivery_kwh']['amount'], $l['delivery_fixed']['amount'], $l['credit']['amount']]);
        // Taxes on the $118.95 subtotal
        $this->assertEqualsWithDelta(round(118.95 * 0.01997, 2) + round(118.95 * 0.001667, 2), BillCharges::sum(BillCharges::lines($oct), 'tax'), 0.001);
        $this->assertSame(round(BillCharges::lines($oct)->sum('amount'), 2), (float) $oct->amount);

        $n = BillCharges::lines($nov)->keyBy('kind');
        $this->assertSame([153.6, 70.4, 4.5, 10.0], [$n['energy']['amount'], $n['delivery_kwh']['amount'], $n['delivery_fixed']['amount'], $n['fee']['amount']]);
        $this->assertFalse(BillCharges::lines($nov)->contains('kind', 'other'));
    }

    public function test_the_explanation_gives_each_real_reason_and_adds_up(): void
    {
        [, $oct, $nov, $planA, $planB] = $this->scenario();
        $x = BillExplainer::explain($nov);
        $r = $x['reasons']->keyBy('key');

        $this->assertSame('higher', $x['direction']);
        $this->assertSame(round($nov->amount - $oct->amount, 2), $x['change']);
        $this->assertSame($x['change'], round($x['reasons']->sum('amount'), 2), 'the parts add up to the difference exactly');

        // 2 more days at 30 kWh a day × 15¢ (10¢ energy + 5¢ delivery) = $9.00
        $this->assertSame(9.0, $r['days']['amount']);
        $this->assertSame('2 more days in this billing period', $r['days']['title']);
        // 40 kWh a day now vs 30: (1,280 − 900 − 60) kWh × 15¢ = $48.00
        $this->assertSame(48.0, $r['daily']['amount']);
        $this->assertStringContainsString('40.0 kWh a day, compared with 30.0 kWh a day', $r['daily']['detail']);
        // 1,280 kWh × 2¢ more = $25.60, because the contract ended and plan B started
        $this->assertSame(25.6, $r['rate']['amount']);
        $this->assertStringContainsString('You moved from '.$planA->name.' at 10¢ per kWh to '.$planB->name.' at 12¢ per kWh, starting Oct 1, 2025, when your earlier contract ended.', $r['rate']['detail']);
        // Delivery: 1,280 × 0.5¢ = $6.40, plus $0.50 a month
        $this->assertSame(6.9, $r['delivery']['amount']);
        $this->assertStringContainsString('on Oct 1, 2025: 5¢ to 5.5¢ per kWh, and $4.00 to $4.50 a month', $r['delivery']['detail']);
        // The October credit isn't on November's bill; November has a late fee
        $this->assertSame(25.0, $r['credit']['amount']);
        $this->assertSame('Your last bill had $25 Bill Credit ($25.00). This bill has none.', $r['credit']['detail']);
        $this->assertSame(10.0, $r['fee']['amount']);
        $this->assertArrayHasKey('tax', $r->all());
        $this->assertArrayNotHasKey('base', $r->all(), 'same base charge both bills');
        $this->assertStringStartsWith('This bill is $'.number_format($x['change'], 2).' higher than your last bill. The biggest reason: you used more electricity each day (+$48.00).', $x['summary']);

        // And the other way round reads as lower
        $back = BillExplainer::explain($oct);
        $this->assertSame('first', $back['direction']);
    }

    public function test_customer_and_staff_see_why_the_bill_changed(): void
    {
        [$c, $oct, $nov] = $this->scenario();
        $diff = number_format($nov->amount - $oct->amount, 2);
        $this->actingAs($c, 'customer')->get(route('myaccount.bills'))->assertOk()->assertSee('Why is it $'.$diff.' higher?');
        $this->get(route('myaccount.dashboard'))->assertSee('Why is it $'.$diff.' higher than last month?');
        $this->get(route('myaccount.bill.why', $nov))->assertOk()->assertSee('Why is my bill higher?')
            ->assertSee('You used more electricity each day')->assertSee('Your energy rate went up')->assertSee('$25 Bill Credit')
            ->assertSee('900 kWh × 10¢')->assertSee('1,280 kWh × 12¢');
        $this->get(route('myaccount.bill.pdf', $nov))->assertOk();

        $other = Customer::where('id', '!=', $c->id)->has('bills')->firstOrFail();
        $this->get(route('myaccount.bill.why', $other->bills()->first()))->assertNotFound();

        $this->actingAs(User::where('email', 'csr@example.com')->firstOrFail(), 'web')
            ->get(route('corral.customers.show', $c))->assertSee(route('corral.customers.bill-why', [$c, $nov]));
        $this->get(route('corral.customers.bill-why', [$c, $nov]))->assertOk()->assertSee('Bill #'.$nov->id.': why it changed')->assertSee('You moved from');
        $this->get(route('corral.customers.bill-why', [$other, $nov]))->assertNotFound();
    }

    public function test_bill_shock_warns_once_a_cycle(): void
    {
        [$c, , $nov] = $this->scenario();
        $c->update(['status' => 'Good - On Flow']);
        MeterRead::where('customer_id', $c->id)->delete();
        // 80 kWh a day since the November bill's period ended (usual: about 35 a day)
        foreach (range(2, 11) as $d) {
            MeterRead::create(['customer_id' => $c->id, 'read_on' => '2025-11-'.str_pad((string) $d, 2, '0', STR_PAD_LEFT), 'kwh' => 80]);
        }
        $this->travelTo(Carbon::parse('2025-11-11 18:00', 'UTC'));
        $p = BillShock::due($c->fresh());
        $this->assertNotNull($p);
        $this->assertSame(2560, $p['kwh']);   // 80 a day × 32-day cycle
        // 2,560 kWh × (12¢ + 5.5¢) + $4.95 + $4.50, plus taxes; no credits or fees on a bill that hasn't happened
        $this->assertEqualsWithDelta(round((2560 * 0.175 + 9.45) * (1 + 0.01997 + 0.001667), 2), $p['projected'], 0.02);
        $this->assertGreaterThan($p['usual'] * 1.3, $p['projected']);
        $this->assertStringContainsString('80.0 kWh a day', BillShock::message($c, $p));

        $this->artisan('et:bill-shock')->assertSuccessful();
        $this->assertSame(today()->toDateString(), $c->fresh()->bill_shock_on->toDateString());
        $this->assertTrue($c->notes()->where('action', 'Bill Shock Alert')->exists());
        $this->assertNull(BillShock::due($c->fresh()), 'once per billing cycle');
    }
}

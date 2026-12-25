<?php

namespace Database\Seeders;

use App\Models\Bill;
use App\Models\Customer;
use App\Models\LedgerEntry;
use App\Models\Market;
use App\Models\Payment;
use App\Models\TdspFee;
use App\Support\BillCharges;
use Illuminate\Database\Seeder;

/**
 * Sample data (all fictional): the charges on every sample bill, worked out from the plan rate, base charge and delivery
 * charges in effect, with applied credits and fees landing on the next bill. Each bill's total (and the payment that paid
 * it) is set to its charges, so "Why is my bill different?" has real numbers to compare.
 */
class BillChargesSeeder extends Seeder
{
    public function run(): void
    {
        // Delivery charge history: what each utility charged before its current rates (2026-01-01), and a mid-year
        // CenterPoint change, so bills on either side of a change show it
        foreach (Market::all() as $m) {
            $now = TdspFee::where('market_id', $m->id)->orderBy('effective_on')->first();
            if ($now && ! TdspFee::where('market_id', $m->id)->whereDate('effective_on', '2026-01-01')->exists()) {
                TdspFee::create(['market_id' => $m->id, 'per_kwh' => round($now->per_kwh - 0.31, 4), 'per_bill' => round($now->per_bill - 0.45, 2), 'effective_on' => '2026-01-01']);
                if ($m->short === 'CNP') {
                    TdspFee::create(['market_id' => $m->id, 'per_kwh' => round($now->per_kwh - 0.12, 4), 'per_bill' => round($now->per_bill - 0.20, 2), 'effective_on' => '2026-07-01']);
                }
            }
        }

        // Applied credits and charges land on the first bill on or after the day they were applied
        foreach (LedgerEntry::where('status', 'applied')->whereNull('bill_id')->get() as $e) {
            $bill = Bill::where('customer_id', $e->customer_id)->whereDate('billed_on', '>=', $e->updated_at->toDateString())->orderBy('billed_on')->first();
            $e->forceFill(['bill_id' => $bill?->id])->saveQuietly();
        }

        // A $25 credit on the main sample account's May bill, so June's bill shows it ended
        $main = Customer::where('account', '1219000000')->first();
        if ($main && ($may = $main->bills()->whereMonth('billed_on', 5)->orderBy('billed_on')->first())) {
            LedgerEntry::create(['customer_id' => $main->id, 'kind' => 'credit', 'amount' => 25, 'description' => '$25 Bill Credit', 'status' => 'applied', 'bill_id' => $may->id,
                'created_at' => $may->billed_on->copy()->subDays(6), 'updated_at' => $may->billed_on->copy()->subDays(4)]);
        }

        // Charges on every bill; the bill total and its payment follow them
        $done = [];
        foreach (Bill::with('customer.market', 'customer.plan')->orderBy('billed_on')->get() as $b) {
            $old = (float) $b->amount;
            BillCharges::store($b, true);
            $new = (float) $b->fresh()->amount;
            if (abs($old - $new) < 0.005) {
                continue;
            }
            $p = Payment::where('customer_id', $b->customer_id)->where('amount', $old)->whereNotIn('id', $done)->whereDate('paid_on', '>=', $b->billed_on->toDateString())->orderBy('paid_on')->first();
            if ($p) {
                $p->forceFill(['amount' => $new])->saveQuietly();
                $done[] = $p->id;
            }
            if (abs((float) $b->amount_paid - $old) < 0.005) {
                $b->forceFill(['amount_paid' => $new])->saveQuietly();
            }
        }
    }
}

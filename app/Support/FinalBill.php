<?php

namespace App\Support;

use App\Models\Bill;
use App\Models\Customer;
use App\Models\MeterRead;
use Illuminate\Support\Carbon;

/**
 * Final bill estimate for a move-out: the days from the end of the last bill to the stop date, at the customer's
 * recent daily use (last 30 days of reads, else their last bills), run through the bill's own charge rules at
 * today's rates; plus what's owed now, less a deposit held (applied to the final bill).
 */
class FinalBill
{
    public static function estimate(Customer $c, Carbon $stop): ?array
    {
        $last = Bill::where('customer_id', $c->id)->orderByDesc('billed_on')->first();
        $from = ($last?->period_end ?? $last?->billed_on ?? $c->created_at)->copy()->addDay()->startOfDay();
        $days = (int) $from->diffInDays($stop->copy()->startOfDay()) + 1;
        if ($days < 1) {
            $days = 0;
        }
        $reads = MeterRead::where('customer_id', $c->id)->where('read_on', '>=', today()->subDays(30)->toDateString())->get();
        $perDay = $reads->count() >= 7 ? (float) $reads->avg('kwh') : null;
        if ($perDay === null) {
            $bills = Bill::where('customer_id', $c->id)->orderByDesc('billed_on')->limit(3)->get();
            $billDays = $bills->sum(fn ($b) => $b->days());
            $perDay = $billDays ? (float) $bills->sum('kwh') / $billDays : null;
        }
        if ($perDay === null) {
            return null;
        }
        $kwh = (int) round($perDay * $days);
        $charges = 0.0;
        if ($days > 0) {
            $draft = new Bill(['customer_id' => $c->id, 'kwh' => $kwh, 'amount' => 0, 'billed_on' => $stop->copy()->addDays(5), 'period_start' => $from, 'period_end' => $stop]);
            $draft->setRelation('customer', $c)->setRelation('charges', collect());
            $charges = round(BillCharges::derive($draft, false)->sum('amount'), 2);
        }
        $balance = round((float) $c->balance, 2);
        $deposit = round((float) $c->deposit_held, 2);

        return ['from' => $from, 'to' => $stop, 'days' => $days, 'per_day' => round($perDay, 1), 'kwh' => $kwh, 'charges' => $charges,
            'balance' => $balance, 'deposit' => $deposit, 'total' => round($balance + $charges - $deposit, 2)];
    }
}

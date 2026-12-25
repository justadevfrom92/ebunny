<?php

namespace App\Support;

use App\Models\Bill;
use App\Models\Customer;
use App\Models\MeterRead;
use Illuminate\Support\Carbon;

/**
 * Bill shock: partway through a billing cycle, where the next bill is headed at the customer's current daily use and
 * rates, compared with their usual bill (average of the last 3). One alert per billing cycle.
 */
class BillShock
{
    /** null when there's nothing to project yet; otherwise the projection. */
    public static function project(Customer $c, ?Carbon $today = null): ?array
    {
        $today ??= today();
        $last = Bill::where('customer_id', $c->id)->orderByDesc('billed_on')->first();
        if (! $last) {
            return null;
        }
        $from = ($last->period_end ?? $last->billed_on)->copy()->addDay();
        // Only for the period running now: when the last bill is more than a period old, there's no fair estimate
        if ($from->lt($today->copy()->subDays($last->days() + 10))) {
            return null;
        }
        $reads = MeterRead::where('customer_id', $c->id)->whereBetween('read_on', [$from->toDateString(), $today->toDateString()])->get();
        $days = $reads->count();
        if ($days < config('billing.shock_min_days')) {
            return null;
        }
        $cycle = $last->days();
        $perDay = (float) $reads->sum('kwh') / $days;
        $kwh = (int) round($perDay * $cycle);

        // The next bill's charges at today's rates: a bill that isn't saved, run through the same charge rules
        $draft = new Bill(['customer_id' => $c->id, 'kwh' => $kwh, 'amount' => 0, 'billed_on' => $from->copy()->addDays($cycle), 'period_start' => $from, 'period_end' => $from->copy()->addDays($cycle - 1)]);
        $draft->setRelation('customer', $c)->setRelation('charges', collect());
        $projected = round(BillCharges::derive($draft, false)->sum('amount'), 2);

        $recent = Bill::where('customer_id', $c->id)->orderByDesc('billed_on')->limit(3)->get();
        $usual = round((float) $recent->avg('amount'), 2);
        $usualPerDay = (float) $recent->sum('kwh') / max(1, $recent->sum(fn ($b) => $b->days()));

        return ['projected' => $projected, 'usual' => $usual, 'kwh' => $kwh, 'per_day' => round($perDay, 1), 'usual_per_day' => round($usualPerDay, 1),
            'days' => $days, 'cycle' => $cycle, 'since' => $from, 'used' => (int) round($reads->sum('kwh')), 'last_bill' => $last];
    }

    /** Should the customer hear about it today? Not told this cycle, and on pace for well over their usual bill. */
    public static function due(Customer $c, ?Carbon $today = null): ?array
    {
        $p = self::project($c, $today);
        if (! $p || $p['usual'] <= 0 || ($c->bill_shock_on && $c->bill_shock_on->gte($p['last_bill']->billed_on))) {
            return null;
        }
        $over = $p['projected'] - $p['usual'];

        return $over >= config('billing.shock_dollars') && $p['projected'] >= $p['usual'] * (1 + config('billing.shock_percent') / 100) ? $p : null;
    }

    public static function message(Customer $c, array $p): string
    {
        return CustomerText::get($c, 'bill_shock', ['since' => $p['since']->format('n/j'), 'per_day' => number_format($p['per_day'], 1), 'usual_per_day' => number_format($p['usual_per_day'], 1),
            'projected' => number_format($p['projected']), 'over' => number_format($p['projected'] - $p['usual'])]);
    }
}

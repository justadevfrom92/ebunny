<?php

namespace App\Support;

use App\Models\Customer;
use Illuminate\Support\Carbon;

/**
 * Balanced Billing true-up preview: what the bills since joining actually came to against the balanced amount paid,
 * and where that's heading by the yearly review (12 months after joining), when the difference is settled and the
 * monthly amount is worked out again.
 */
class BalancedTrueUp
{
    /** @return array{bills: int, actual: float, balanced: float, diff: float, review_on: Carbon, projected: float, new_amount: ?float}|null */
    public static function status(Customer $c): ?array
    {
        if (! $c->balanced_amount || ! $c->balanced_since) {
            return null;
        }
        $bills = $c->bills()->where('billed_on', '>=', $c->balanced_since)->get();
        $n = $bills->count();
        $actual = round((float) $bills->sum('amount'), 2);
        $balanced = round($n * (float) $c->balanced_amount, 2);
        $diff = round($actual - $balanced, 2);   // above 0: the bills came to more than was paid (owed at review)

        return ['bills' => $n, 'actual' => $actual, 'balanced' => $balanced, 'diff' => $diff, 'review_on' => $c->balanced_since->copy()->addYear(),
            'projected' => $n ? round($diff / $n * 12, 2) : 0.0, 'new_amount' => BillingChoices::balanced($c)[0]];
    }
}

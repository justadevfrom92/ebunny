<?php

namespace App\Support;

use App\Models\Customer;
use App\Models\Refund;

/**
 * Deposit refund tracker: how many bills in a row (newest first) a customer paid by the due date.
 * After config billing.deposit_refund_after of them, a held deposit can be refunded (Caboose → Deposits).
 */
class DepositRefunds
{
    public static function needed(): int
    {
        return max(1, (int) config('billing.deposit_refund_after'));
    }

    /** Bills in a row paid on time, counting back from the newest bill that's due */
    public static function onTime(Customer $c): int
    {
        $n = 0;
        foreach ($c->bills()->whereNotNull('due_on')->where('due_on', '<=', today())->orderByDesc('billed_on')->get(['due_on', 'paid_on']) as $b) {
            if (! $b->paid_on || $b->paid_on->gt($b->due_on)) {
                break;
            }
            $n++;
        }

        return $n;
    }

    public static function eligible(Customer $c): bool
    {
        return (float) $c->deposit_held > 0 && self::onTime($c) >= self::needed();
    }

    /** A deposit refund already asked for and not finished */
    public static function open(Customer $c): ?Refund
    {
        return Refund::where('customer_id', $c->id)->where('kind', 'deposit')->whereIn('status', ['requested', 'approved'])->first();
    }
}

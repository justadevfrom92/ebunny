<?php

namespace App\Support;

use App\Models\Customer;
use App\Models\LedgerEntry;
use App\Models\User;

/**
 * Waiving a fee on an account (Corral action "Billing - Waive Fee"): the fee charges that can be waived, and when
 * a waiver needs a Lead: more than config billing.fee_waivers.free_per_year on the account in 12 months, or over
 * the person's credit limit (Sheriff → Roles).
 */
class FeeWaivers
{
    /** Fee charges not already waived */
    public static function fees(Customer $c)
    {
        $waived = LedgerEntry::where('customer_id', $c->id)->where('description', 'like', 'Fee waived: %')->pluck('description')
            ->map(fn ($d) => preg_match('/\(#(\d+)\)$/', $d, $m) ? (int) $m[1] : null)->filter()->all();

        return LedgerEntry::where('customer_id', $c->id)->where('kind', 'debit')->whereIn('status', ['pending', 'applied'])->where('description', 'like', '%fee%')
            ->whereNotIn('id', $waived)->latest('id')->get();
    }

    public static function waivedThisYear(Customer $c): int
    {
        return LedgerEntry::where('customer_id', $c->id)->where('description', 'like', 'Fee waived: %')->whereNotIn('status', ['deleted'])->where('created_at', '>=', now()->subYear())->count();
    }

    /** Why a Lead has to approve, or null */
    public static function needsLead(Customer $c, LedgerEntry $fee, User $u): ?string
    {
        if ($u->isLead()) {
            return null;
        }
        $free = (int) config('billing.fee_waivers.free_per_year');
        if (self::waivedThisYear($c) >= $free) {
            return 'Already '.self::waivedThisYear($c).' fee '.str('waiver')->plural(self::waivedThisYear($c)).' in the last 12 months.';
        }
        $limit = $u->role && $u->role->credit_limit !== null ? (float) $u->role->credit_limit : (float) config('corral.lead_approval_over');
        if ($limit > 0 && (float) $fee->amount > $limit) {
            return 'Over $'.number_format($limit, 2).'.';
        }

        return null;
    }
}

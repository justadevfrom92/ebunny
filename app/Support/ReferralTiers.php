<?php

namespace App\Support;

use App\Models\Customer;
use App\Models\LedgerEntry;
use App\Models\ReferralPayout;

/**
 * Refer-a-Friend tiers: reaching a number of friends whose service is on (and credited) earns a one-time bonus bill
 * credit on top of the per-friend credit. Tiers are in config corral.referral_tiers (defaults to confirm).
 */
class ReferralTiers
{
    /** [['name', 'friends', 'bonus'], …] lowest first */
    public static function all(): array
    {
        return collect(config('corral.referral_tiers'))->sortBy('friends')->values()->all();
    }

    /** Friends credited for this referrer */
    public static function count(Customer $c): int
    {
        return ReferralPayout::where('referrer_id', $c->id)->count();
    }

    /** The tier reached for this many friends, or null */
    public static function reached(int $friends): ?array
    {
        return collect(self::all())->filter(fn ($t) => $friends >= $t['friends'])->last();
    }

    public static function next(int $friends): ?array
    {
        return collect(self::all())->first(fn ($t) => $friends < $t['friends']);
    }

    /** After a friend's credit is paid: the bonus for any tier just reached (once per tier) */
    public static function award(Customer $referrer): ?array
    {
        $tier = collect(self::all())->firstWhere('friends', self::count($referrer));
        $desc = 'Refer-a-Friend '.($tier['name'] ?? '').' bonus';
        if (! $tier || $tier['bonus'] <= 0 || LedgerEntry::where('customer_id', $referrer->id)->where('description', $desc)->exists()) {
            return null;
        }
        LedgerEntry::create(['customer_id' => $referrer->id, 'kind' => 'credit', 'amount' => $tier['bonus'], 'description' => $desc]);
        $referrer->notes()->create(['author' => 'System', 'category' => 'Billing', 'body' => 'Refer-a-Friend: reached '.$tier['name'].' ('.$tier['friends'].' friends). $'.number_format($tier['bonus'], 2).' bonus bill credit added.']);

        return $tier;
    }
}

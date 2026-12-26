<?php

namespace App\Support;

use App\Models\Customer;
use App\Models\LedgerEntry;
use App\Models\ReferralPayout;
use Illuminate\Support\Facades\DB;

/**
 * Refer-a-Friend credits: once a referred friend's service is on (config corral.referral_active_status),
 * both the friend and the customer who referred them get a bill credit (config corral.referral_credit, REFERRAL_CREDIT).
 * Once per friend. A note goes on both accounts. No credit when the code is the friend's own or no customer has it.
 */
class ReferralPayouts
{
    public static function amount(): float
    {
        return (float) config('corral.referral_credit');
    }

    /** Friends whose credit is due now */
    public static function due()
    {
        return Customer::whereNotNull('referred_by')->where('referred_by', '!=', '')->where('status', config('corral.referral_active_status'))
            ->whereNotIn('id', ReferralPayout::select('friend_id'));
    }

    /** Pay one friend's credit; null when there's nothing to pay */
    public static function pay(Customer $friend): ?ReferralPayout
    {
        $amount = self::amount();
        $referrer = Customer::where('referral_code', $friend->referred_by)->first();
        if ($amount <= 0 || ! $referrer || $referrer->is($friend) || ReferralPayout::where('friend_id', $friend->id)->exists()) {
            return null;
        }

        return DB::transaction(function () use ($friend, $referrer, $amount) {
            $money = '$'.number_format($amount, 2);
            LedgerEntry::create(['customer_id' => $friend->id, 'kind' => 'credit', 'amount' => $amount, 'description' => 'Refer-a-Friend credit (referred by '.$referrer->account.')']);
            LedgerEntry::create(['customer_id' => $referrer->id, 'kind' => 'credit', 'amount' => $amount, 'description' => 'Refer-a-Friend credit (referred '.$friend->account.')']);
            $friend->notes()->create(['author' => 'System', 'category' => 'Billing', 'body' => 'Refer-a-Friend: '.$money.' bill credit added. Referred by account '.$referrer->account.', who got '.$money.' too.']);
            $referrer->notes()->create(['author' => 'System', 'category' => 'Billing', 'body' => 'Refer-a-Friend: '.$money.' bill credit added for referring account '.$friend->account.'.']);

            $payout = ReferralPayout::create(['friend_id' => $friend->id, 'referrer_id' => $referrer->id, 'amount' => $amount, 'created_at' => now()]);
            ReferralTiers::award($referrer); // a bonus when this friend reaches a tier

            return $payout;
        });
    }
}

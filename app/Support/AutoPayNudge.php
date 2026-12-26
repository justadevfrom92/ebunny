<?php

namespace App\Support;

use App\Models\Customer;
use App\Models\PaymentMethod;

/** Customers paying on time by hand, with a saved card, who might like AutoPay (config billing.autopay_nudge). */
class AutoPayNudge
{
    /** They qualify for the suggestion (shown in My Account whenever this is true). */
    public static function fits(Customer $c): bool
    {
        return ! $c->autopay && ! $c->prepaid
            && PaymentMethod::where('customer_id', $c->id)->whereNull('removed_at')->exists()
            && DepositRefunds::onTime($c) >= (int) config('billing.autopay_nudge.on_time');
    }

    /** Fits, and wasn't sent the message in the last N days. */
    public static function due(Customer $c): bool
    {
        return self::fits($c) && (! $c->autopay_nudged_at || $c->autopay_nudged_at->lt(now()->subDays((int) config('billing.autopay_nudge.again_days'))));
    }

    public static function message(Customer $c): string
    {
        return CustomerText::get($c, 'autopay_nudge', ['n' => DepositRefunds::onTime($c), 'url' => route('myaccount.products').'#autopay']);
    }
}

<?php

namespace App\Support;

use App\Models\Customer;
use App\Models\Payment;

/**
 * AutoPay that keeps failing: once the last N AutoPay drafts in a row failed (config corral.autopay_failures, 3), the
 * customer gets one email and one routine text with a link to pay (et:autopay-failures). A new run of failures after a
 * good payment starts over.
 */
class AutoPayFailures
{
    /** The failed AutoPay drafts since the last good one, newest first */
    public static function streak(Customer $c)
    {
        $rows = Payment::where('customer_id', $c->id)->where('kind', 'AutoPay')->orderByDesc('paid_on')->orderByDesc('id')->limit(24)->get(['id', 'status', 'paid_on', 'amount']);

        return $rows->takeWhile(fn ($p) => $p->status === 'Failed')->values();
    }

    /** Should they hear about it now? (enough failures in a row, and not already told about this run) */
    public static function due(Customer $c): bool
    {
        $streak = self::streak($c);

        return $streak->count() >= config('corral.autopay_failures') && $c->autopay_notice_payment_id !== $streak->first()->id
            && ! $streak->contains('id', $c->autopay_notice_payment_id);
    }

    public static function message(Customer $c): string
    {
        $n = self::streak($c)->count();

        return 'Hi '.($c->first_name ?: 'there').', your AutoPay payment didn\'t go through the last '.$n.' times we tried. '
            .'Your balance is $'.number_format((float) $c->balance, 2).'. Pay or update your payment method in My Account: '.route('myaccount.pay');
    }
}

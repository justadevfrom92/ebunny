<?php

namespace App\Support;

use App\Models\Customer;
use App\Models\MeterRead;

/**
 * Prepaid accounts: money paid ahead is a credit balance. Days left = funds ÷ the average daily cost, from the last
 * 14 days of reads at the price per kWh of the last bill (energy, delivery and taxes together).
 */
class Prepaid
{
    /** @return array{funds: float, per_day: ?float, days: ?int} */
    public static function status(Customer $c): array
    {
        $funds = round(max(0, -(float) $c->balance), 2);
        $reads = MeterRead::where('customer_id', $c->id)->where('read_on', '>=', today()->subDays(14))->get();
        $last = $c->bills()->where('kwh', '>', 0)->latest('billed_on')->first();
        if ($reads->count() < 3 || ! $last) {
            return ['funds' => $funds, 'per_day' => null, 'days' => null];
        }
        $perDay = round((float) $reads->avg('kwh') * ((float) $last->amount / (int) $last->kwh), 2);

        return ['funds' => $funds, 'per_day' => $perDay, 'days' => $perDay > 0 ? (int) floor($funds / $perDay) : null];
    }

    public static function alertDays(Customer $c): int
    {
        return $c->prepaid_alert_days ?: (int) config('billing.prepaid.alert_days');
    }

    /** Low on funds, and not told since their last payment */
    public static function due(Customer $c): ?array
    {
        $s = self::status($c);
        if (! $c->prepaid || $s['days'] === null || $s['days'] > self::alertDays($c)) {
            return null;
        }
        $paid = $c->payments()->where('status', 'Success')->max('created_at');

        return ! $c->prepaid_alerted_at || ($paid && $c->prepaid_alerted_at->lt($paid)) ? $s : null;
    }
}

<?php

namespace App\Support;

use App\Models\Customer;
use App\Models\MeterRead;
use Illuminate\Support\Carbon;

/**
 * Usage alerts: this month's kWh so far, where the month is headed at that pace, and whether that passes the
 * customer's limit. One alert per customer per month.
 */
class UsageAlerts
{
    /** ['used' => kWh so far, 'days' => days with reads, 'projected' => kWh at this pace for the whole month, 'month_days' => days in month]. */
    public static function month(Customer $c, ?Carbon $today = null): array
    {
        $today ??= today();
        $reads = MeterRead::where('customer_id', $c->id)->whereBetween('read_on', [$today->copy()->startOfMonth(), $today])->get();
        $used = (float) $reads->sum('kwh');
        $days = $reads->count();
        $monthDays = $today->daysInMonth;

        return ['used' => round($used), 'days' => $days, 'month_days' => $monthDays, 'projected' => $days ? (int) round($used / $days * $monthDays) : 0];
    }

    /** A suggested limit: 20% over their usual month (average billed kWh), rounded to 50. */
    public static function suggestedLimit(Customer $c): int
    {
        $avg = (float) $c->bills()->avg('kwh');

        return max(300, (int) (round($avg * 1.2 / 50) * 50) ?: 1200);
    }

    /** Should this customer get an alert today? On, has a limit, not alerted this month, at least 5 days of reads, on pace to pass it. */
    public static function due(Customer $c, ?Carbon $today = null): bool
    {
        $today ??= today();
        if (! $c->usage_alert || ! $c->usage_alert_kwh || ($c->usage_alerted_on && $c->usage_alerted_on->isSameMonth($today))) {
            return false;
        }
        $m = self::month($c, $today);

        return $m['days'] >= 5 && $m['projected'] > $c->usage_alert_kwh;
    }

    /** The message: "Heads up, Avery: you've used 640 kWh so far this month, on pace for about 1,480 kWh (your alert is 1,200)." */
    public static function message(Customer $c, ?Carbon $today = null): string
    {
        $m = self::month($c, $today);

        return 'Heads up, '.($c->first_name ?: 'there').': you\'ve used '.number_format($m['used']).' kWh so far this month, on pace for about '
            .number_format($m['projected']).' kWh (your alert is '.number_format($c->usage_alert_kwh).' kWh). '
            .'See your usage in My Account → Energy Insights; change alerts in Profile & Preferences.';
    }
}

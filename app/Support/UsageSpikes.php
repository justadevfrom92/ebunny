<?php

namespace App\Support;

use App\Models\Customer;
use App\Models\MeterRead;

/**
 * High-usage day alerts (config billing.usage_spike): the newest daily read is at least N times the customer's
 * average day over the 30 days before it, and over a minimum kWh. For customers who turned it on in
 * Profile → Usage Alerts; at most once a week, by their usage alert channel.
 */
class UsageSpikes
{
    /** ['day' => date, 'kwh' => that day, 'usual' => average day, 'times' => kwh / usual] or null */
    public static function check(Customer $c): ?array
    {
        $cfg = config('billing.usage_spike');
        $last = MeterRead::where('customer_id', $c->id)->orderByDesc('read_on')->first();
        if (! $last || $last->read_on->lt(today()->subDays(3))) {
            return null;
        }
        $before = MeterRead::where('customer_id', $c->id)->where('read_on', '<', $last->read_on)->where('read_on', '>=', $last->read_on->copy()->subDays($cfg['baseline_days']))->get();
        if ($before->count() < 14) {
            return null;
        }
        $usual = (float) $before->avg('kwh');
        $kwh = (float) $last->kwh;
        if ($usual <= 0 || $kwh < $cfg['min_kwh'] || $kwh < $usual * $cfg['factor']) {
            return null;
        }

        return ['day' => $last->read_on, 'kwh' => $kwh, 'usual' => round($usual, 1), 'times' => round($kwh / $usual, 1)];
    }

    public static function due(Customer $c): ?array
    {
        if (! $c->spike_alert || ($c->spike_alerted_on && $c->spike_alerted_on->gt(today()->subDays(config('billing.usage_spike.every_days'))))) {
            return null;
        }

        return self::check($c);
    }

    public static function message(Customer $c, array $s): string
    {
        return CustomerText::get($c, 'usage_spike', ['day' => $s['day']->format('n/j'), 'kwh' => number_format($s['kwh']), 'usual' => number_format($s['usual'], 1), 'times' => $s['times']]);
    }
}

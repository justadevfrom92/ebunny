<?php

namespace App\Support;

use App\Models\Customer;
use App\Models\MeterRead;
use App\Services\AccountActions;
use Illuminate\Support\Collection;

/** The optional weekly usage summary email (My Account → Profile & Preferences → Usage Alerts), sent Mondays */
class WeeklyUsage
{
    /** Last 7 days (Mon–Sun) of kWh vs the 7 days before */
    public static function summary(Customer $c): array
    {
        $end = today()->startOfWeek()->subDay();          // last Sunday
        $start = $end->copy()->subDays(6);
        $reads = MeterRead::where('customer_id', $c->id)->whereBetween('read_on', [$start->copy()->subDays(7), $end])->get(['read_on', 'kwh']);
        $week = (float) $reads->filter(fn ($r) => $r->read_on->gte($start))->sum('kwh');
        $before = (float) $reads->filter(fn ($r) => $r->read_on->lt($start))->sum('kwh');

        return ['start' => $start, 'end' => $end, 'kwh' => round($week), 'before' => round($before), 'days' => $reads->filter(fn ($r) => $r->read_on->gte($start))->count()];
    }

    public static function due(): Collection
    {
        return Customer::where('weekly_usage_email', true)->whereNotNull('email')->whereNull('email_bounced_at')
            ->where(fn ($q) => $q->whereNull('weekly_usage_sent_at')->orWhere('weekly_usage_sent_at', '<', today()->startOfWeek()))->get();
    }

    public static function send(): int
    {
        $n = 0;
        foreach (self::due() as $c) {
            $s = self::summary($c);
            if ($s['days'] === 0) {
                continue;
            }
            $change = $s['before'] > 0 ? (int) round(($s['kwh'] - $s['before']) / $s['before'] * 100) : null;
            $body = CustomerText::get($c, 'weekly_usage', ['kwh' => number_format($s['kwh']), 'from' => $s['start']->format('n/j'), 'to' => $s['end']->format('n/j'),
                'change' => $change === null ? '' : trans($change >= 0 ? 'customer.weekly_usage_up' : 'customer.weekly_usage_down', ['pct' => abs($change)], CustomerText::lang($c)),
                'url' => route('myaccount.insights')]);
            (new AccountActions($c, null, 'System'))->alert('Email', 'Weekly usage', $body);
            $c->forceFill(['weekly_usage_sent_at' => now()])->saveQuietly();
            $n++;
        }

        return $n;
    }
}

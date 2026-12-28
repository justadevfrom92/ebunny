<?php

namespace App\Support;

use App\Models\Customer;
use App\Models\Plan;
use App\Models\Rate;
use App\Services\AccountActions;
use App\Services\Catalog;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Rate change notices (Astro → Rate Change Notices): when a month-to-month plan (term at most
 * config billing.rate_change.max_term months) has a new energy rate starting within config billing.rate_change.notice_days,
 * every customer with service on that plan in that utility area gets one text (or email) about it, logged per customer.
 */
class RateChangeNotices
{
    /** Upcoming rates that need notices: [rate, plan, current energy or null, customers] */
    public static function upcoming(): Collection
    {
        $cfg = config('billing.rate_change');
        $current = app(Catalog::class)->currentRates();
        $plans = Plan::where('term', '<=', (int) $cfg['max_term'])->pluck('id');

        return Rate::with(['plan', 'market'])->whereIn('plan_id', $plans)->whereDate('effective_on', '>', today())
            ->whereDate('effective_on', '<=', today()->addDays((int) $cfg['notice_days']))->orderBy('effective_on')->get()
            ->map(function (Rate $r) use ($current, $cfg) {
                $old = $current[$r->plan_id.'-'.$r->market_id] ?? null;
                $up = ! $old || (float) $r->energy > (float) $old->energy;
                if (! $up && $cfg['increases_only']) {
                    return null;
                }
                $customers = Customer::where('plan_id', $r->plan_id)->where('market_id', $r->market_id)->whereIn('status', config('corral.weather_statuses'))->whereNull('merged_into_id')->get();

                return ['rate' => $r, 'old' => $old ? (float) $old->energy : null, 'customers' => $customers,
                    'sent' => DB::table('rate_change_notices')->where('rate_id', $r->id)->count()];
            })->filter()->values();
    }

    /** Send the notices not sent yet; returns how many */
    public static function send(): int
    {
        if (! Feature::on('rate_change_notices')) {
            return 0;
        }
        $n = 0;
        foreach (self::upcoming() as $u) {
            $r = $u['rate'];
            $done = DB::table('rate_change_notices')->where('rate_id', $r->id)->pluck('customer_id')->flip();
            foreach ($u['customers'] as $c) {
                if (isset($done[$c->id])) {
                    continue;
                }
                $body = CustomerText::get($c, 'rate_change', ['plan' => $r->plan->name, 'date' => $r->effective_on->format('n/j/Y'),
                    'old' => $u['old'] !== null ? number_format($u['old'], 1) : '—', 'new' => number_format((float) $r->energy, 1), 'url' => url('/myaccount/plan-and-services')]);
                $a = new AccountActions($c, null, 'System');
                $channel = null;
                if ($c->phone && CustomerReminders::textable($c)) {
                    $a->alert('SMS', 'Rate change notice', $body);
                    $channel = 'SMS';
                } elseif ($c->email && ! $c->email_bounced_at) {
                    $a->alert('Email', 'Rate change notice', $body);
                    $channel = 'Email';
                }
                DB::table('rate_change_notices')->insert(['customer_id' => $c->id, 'rate_id' => $r->id, 'old_energy' => $u['old'], 'new_energy' => $r->energy,
                    'effective_on' => $r->effective_on->toDateString(), 'channel' => $channel, 'created_at' => now()]);
                $n++;
            }
        }

        return $n;
    }
}

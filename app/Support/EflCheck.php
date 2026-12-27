<?php

namespace App\Support;

use App\Models\EflPrice;
use App\Models\Market;
use App\Models\Plan;
use App\Services\Catalog;
use Illuminate\Support\Collection;

/**
 * EFL Price Check (Astro): for each active plan and utility area that has a rate, the average prices the live rates
 * give at 500 / 1,000 / 2,000 kWh (the website shows these) next to the prices printed on the plan's EFL. A printed
 * price more than config cms.efl_tolerance cents off is a mismatch.
 */
class EflCheck
{
    public const KWH = [500, 1000, 2000];

    /** Live prices for one plan and market, [500 => 15.9, …], or null with no current rate or TDSP fee */
    public static function live(Plan $plan, int $marketId, ?Collection $rates = null, ?Collection $fees = null): ?array
    {
        $catalog = app(Catalog::class);
        $rate = ($rates ?? $catalog->currentRates())[$plan->id.'-'.$marketId] ?? null;
        $fee = ($fees ?? $catalog->currentFees())[$marketId] ?? null;
        if (! $rate || ! $fee) {
            return null;
        }

        return collect(self::KWH)->mapWithKeys(fn ($k) => [$k => round(Catalog::averagePrice((float) $rate->energy, (float) $fee->per_kwh, (float) $fee->per_bill, (float) $plan->mrc, $k), 1)])->all();
    }

    /** Every plan × market row: plan, market, live, printed (EflPrice or null), status match | mismatch | missing */
    public static function rows(): Collection
    {
        $catalog = app(Catalog::class);
        $rates = $catalog->currentRates();
        $fees = $catalog->currentFees();
        $printed = EflPrice::get()->keyBy(fn ($e) => $e->plan_id.'-'.$e->market_id);
        $markets = Market::orderBy('name')->get();
        $tol = (float) config('cms.efl_tolerance');

        return Plan::where('active', true)->orderBy('name')->get()->flatMap(fn ($plan) => $markets->map(function ($m) use ($plan, $rates, $fees, $printed, $tol) {
            $live = self::live($plan, $m->id, $rates, $fees);
            if (! $live) {
                return null;
            }
            $p = $printed[$plan->id.'-'.$m->id] ?? null;
            $off = $p ? collect(self::KWH)->filter(fn ($k) => abs($p->{'kwh'.$k} - $live[$k]) > $tol + 0.0001)->values()->all() : [];

            return ['plan' => $plan, 'market' => $m, 'live' => $live, 'printed' => $p, 'off' => $off, 'status' => ! $p ? 'missing' : ($off ? 'mismatch' : 'match')];
        })->filter())->values();
    }
}

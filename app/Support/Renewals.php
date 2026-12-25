<?php

namespace App\Support;

use App\Models\Customer;
use App\Models\PlanGroup;
use App\Services\Catalog;
use Illuminate\Support\Collection;

/** Renewal offers for a customer: the plans in Lando → Plan Groups "renew" (business accounts: "business") with their price. */
class Renewals
{
    /** [['plan' => Plan, 'price' => cents per kWh at 1,000 kWh], …] */
    public static function offers(Customer $c, ?Catalog $catalog = null): Collection
    {
        $catalog ??= app(Catalog::class);
        $rates = $catalog->currentRates();
        $fee = $catalog->currentFees()[$c->market_id] ?? null;
        $group = PlanGroup::where('slug', $c->type === 'Residential' ? 'renew' : 'business')->first();

        return ($group ? $group->plans()->where('active', true)->where('term', '>', 1)->get() : collect())
            ->filter(fn ($p) => isset($rates[$p->id.'-'.$c->market_id]) && $fee)
            ->map(fn ($p) => ['plan' => $p, 'price' => Catalog::averagePrice($rates[$p->id.'-'.$c->market_id]->energy, $fee->per_kwh, $fee->per_bill, $p->mrc, 1000)])->values();
    }

    /**
     * Plan recommendation: each offer priced on the customer's own last 12 bills (each month's kWh at today's energy
     * rate, delivery per kWh and per bill, and the plan's monthly charge; before taxes), cheapest first, with the
     * current plan priced the same way when it's still sold. Needs 3+ bills.
     *
     * @return array{months: int, kwh: int, offers: Collection, current: ?float}|null
     */
    public static function recommend(Customer $c, ?Catalog $catalog = null): ?array
    {
        $catalog ??= app(Catalog::class);
        $bills = $c->bills()->where('kwh', '>', 0)->latest('billed_on')->limit(12)->pluck('kwh');
        $fee = $catalog->currentFees()[$c->market_id] ?? null;
        if ($bills->count() < 3 || ! $fee) {
            return null;
        }
        $rates = $catalog->currentRates();
        $cost = fn ($plan) => isset($rates[$plan->id.'-'.$c->market_id]) ? round($bills->sum(fn ($k) => ($rates[$plan->id.'-'.$c->market_id]->energy + $fee->per_kwh) * $k / 100 + $fee->per_bill + $plan->mrc), 2) : null;
        $offers = self::offers($c, $catalog)->map(fn ($o) => $o + ['cost' => $cost($o['plan'])])->filter(fn ($o) => $o['cost'] !== null)->sortBy('cost')->values();

        return $offers->isEmpty() ? null : ['months' => $bills->count(), 'kwh' => (int) $bills->sum(), 'offers' => $offers, 'current' => $c->plan ? $cost($c->plan) : null];
    }
}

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
}

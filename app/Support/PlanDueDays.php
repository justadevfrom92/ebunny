<?php

namespace App\Support;

use App\Models\Bill;
use App\Models\Plan;
use Illuminate\Support\Collection;

/**
 * Due Days per plan (Lando → Plans): how many days after the bill date a plan's bills are due. Utilibill sets the real
 * due date on each bill, so this is a check: bills in the last 60 days whose gap doesn't match their customer's plan.
 */
class PlanDueDays
{
    public static function check(): Collection
    {
        $plans = Plan::whereNotNull('due_days')->pluck('id');
        if ($plans->isEmpty()) {
            return collect();
        }

        return Bill::with('customer.plan')->whereNotNull('due_on')->where('billed_on', '>=', today()->subDays(60))
            ->whereHas('customer', fn ($c) => $c->whereIn('plan_id', $plans))->orderByDesc('billed_on')->get()
            ->filter(fn ($b) => (int) $b->billed_on->diffInDays($b->due_on) !== (int) $b->customer->plan->due_days)->values();
    }
}

<?php

namespace App\Support;

use App\Models\Bill;
use App\Models\LedgerEntry;
use App\Models\PlanTerm;
use App\Models\TdspFee;
use Illuminate\Support\Collection;

/**
 * The charges on a bill. A bill keeps its own lines (bill_charges); a bill without them gets them worked out from what
 * was in effect for its billing period:
 *   energy    = kWh × the energy rate of the plan the customer was on (Plan Change Log)
 *   base      = that plan's monthly base charge
 *   delivery  = the utility's per-kWh and per-bill delivery charges in effect (Lando → TDSP fees)
 *   credits and charges applied to the bill (Caboose → Credits & Debits)
 *   taxes     = config('billing.taxes') on all of the above
 * Anything left between those and the bill's total shows as "Other charges and adjustments", so the lines always add up
 * to what the customer was billed.
 */
class BillCharges
{
    public const LABELS = [
        'energy' => 'Energy charge', 'base' => 'Base charge', 'delivery_kwh' => 'Delivery charge (per kWh)', 'delivery_fixed' => 'Delivery charge (monthly)',
        'credit' => 'Credit', 'fee' => 'Fee', 'charge' => 'Charge', 'tax' => 'Tax', 'other' => 'Other charges and adjustments',
    ];

    /** The bill's lines as plain arrays: kind, label, quantity, rate, amount, ledger_entry_id. */
    public static function lines(Bill $b): Collection
    {
        $stored = $b->relationLoaded('charges') ? $b->charges : $b->charges()->get();
        if ($stored->isNotEmpty()) {
            return $stored->map(fn ($c) => ['kind' => $c->kind, 'label' => $c->label, 'quantity' => $c->quantity, 'rate' => $c->rate, 'amount' => round($c->amount, 2), 'ledger_entry_id' => $c->ledger_entry_id])->values();
        }

        return self::derive($b);
    }

    /** Work the lines out from the rates in effect, with any gap to the billed total as "Other charges and adjustments". */
    public static function derive(Bill $b, bool $fitTotal = true): Collection
    {
        $c = $b->customer;
        $end = ($b->period_end ?? $b->billed_on)->toDateString();
        $kwh = (int) $b->kwh;
        $lines = collect();

        $term = self::termOn($b);
        $rate = $term ? (float) $term->energy_charge : null;
        if ($rate !== null) {
            $lines->push(['kind' => 'energy', 'label' => 'Energy charge', 'quantity' => $kwh, 'rate' => $rate, 'amount' => round($kwh * $rate, 2), 'ledger_entry_id' => null]);
        }
        $mrc = (float) ($term?->plan?->mrc ?? $c->plan?->mrc ?? 0);
        if ($mrc > 0) {
            $lines->push(['kind' => 'base', 'label' => 'Base charge', 'quantity' => null, 'rate' => null, 'amount' => round($mrc, 2), 'ledger_entry_id' => null]);
        }
        if ($fee = self::feeOn($c->market_id, $end)) {
            $tdsp = $c->market?->short ?? 'utility';
            $lines->push(['kind' => 'delivery_kwh', 'label' => 'Delivery charge ('.$tdsp.')', 'quantity' => $kwh, 'rate' => round($fee->per_kwh / 100, 6), 'amount' => round($kwh * $fee->per_kwh / 100, 2), 'ledger_entry_id' => null]);
            $lines->push(['kind' => 'delivery_fixed', 'label' => 'Delivery charge, monthly ('.$tdsp.')', 'quantity' => null, 'rate' => null, 'amount' => round($fee->per_bill, 2), 'ledger_entry_id' => null]);
        }
        foreach ($b->exists ? LedgerEntry::where('bill_id', $b->id)->where('status', 'applied')->orderBy('id')->get() : [] as $e) {
            $kind = $e->kind === 'credit' ? 'credit' : (preg_match('/fee/i', $e->description) ? 'fee' : 'charge');
            $lines->push(['kind' => $kind, 'label' => $e->description, 'quantity' => null, 'rate' => null, 'amount' => round($e->kind === 'credit' ? -$e->amount : $e->amount, 2), 'ledger_entry_id' => $e->id]);
        }
        // Low-income discount (config billing.low_income) while certified on the bill's last day
        if ($c->lowIncomeOn($b->period_end ?? $b->billed_on)) {
            $off = config('billing.low_income.kind') === 'per_kwh' ? round($kwh * config('billing.low_income.amount'), 2) : round(config('billing.low_income.amount'), 2);
            $lines->push(['kind' => 'credit', 'label' => 'Low-income discount', 'quantity' => config('billing.low_income.kind') === 'per_kwh' ? $kwh : null,
                'rate' => config('billing.low_income.kind') === 'per_kwh' ? config('billing.low_income.amount') : null, 'amount' => -$off, 'ledger_entry_id' => null]);
        }
        $taxable = max(0, $lines->sum('amount'));
        foreach (config('billing.taxes') as $label => $pct) {
            $lines->push(['kind' => 'tax', 'label' => $label, 'quantity' => null, 'rate' => $pct, 'amount' => round($taxable * $pct, 2), 'ledger_entry_id' => null]);
        }
        $gap = round((float) $b->amount - $lines->sum('amount'), 2);
        if ($fitTotal && abs($gap) >= 0.01) {
            $lines->push(['kind' => 'other', 'label' => 'Other charges and adjustments', 'quantity' => null, 'rate' => null, 'amount' => $gap, 'ledger_entry_id' => null]);
        }

        return $lines->values();
    }

    /** Save worked-out lines on the bill (replacing any). With $setTotal the bill's amount becomes their sum. */
    public static function store(Bill $b, bool $setTotal = false): Collection
    {
        $lines = self::derive($b, ! $setTotal);
        $b->charges()->delete();
        foreach ($lines->values() as $i => $l) {
            $b->charges()->create($l + ['position' => $i]);
        }
        if ($setTotal) {
            $b->forceFill(['amount' => round($lines->sum('amount'), 2)])->saveQuietly();
        }
        $b->unsetRelation('charges');

        return $lines;
    }

    /** The plan the customer was on when the billing period ended (Plan Change Log). */
    public static function termOn(Bill $b): ?PlanTerm
    {
        $end = ($b->period_end ?? $b->billed_on)->copy()->endOfDay();
        $terms = PlanTerm::with('plan')->where('customer_id', $b->customer_id)->orderBy('contract_start')->orderBy('id')->get()->filter(fn ($t) => $t->contract_start);

        return $terms->filter(fn ($t) => $t->contract_start->lte($end))->last() ?? $terms->first();
    }

    /** Delivery charges in effect on $date for the market (the earliest on file before any change). */
    public static function feeOn(?int $marketId, string $date): ?TdspFee
    {
        if (! $marketId) {
            return null;
        }

        return TdspFee::where('market_id', $marketId)->whereDate('effective_on', '<=', $date)->orderByDesc('effective_on')->orderByDesc('id')->first()
            ?? TdspFee::where('market_id', $marketId)->orderBy('effective_on')->first();
    }

    /** Sum of the lines of a kind (or kinds). */
    public static function sum(Collection $lines, string|array $kinds): float
    {
        return round($lines->whereIn('kind', (array) $kinds)->sum('amount'), 2);
    }
}

<?php

namespace App\Support;

use App\Models\Bill;
use Illuminate\Support\Collection;

/**
 * Why a bill is higher or lower than the one before it, from the two bills' actual charges. The difference is split
 * into parts that add up exactly to it:
 *   - billing days: more or fewer days in the period, at the last bill's daily use and price per kWh
 *   - daily use: more or fewer kWh a day, at the last bill's price per kWh
 *   - energy rate: the price per kWh changed (new plan, contract ended, renewal)
 *   - delivery: the utility's per-kWh or monthly delivery charges changed
 *   - base charge, credits, fees and other charges on one bill and not the other
 *   - taxes, which follow the other charges
 */
class BillExplainer
{
    /**
     * @return array{bill: Bill, prev: ?Bill, change: float, direction: string, lines: Collection, prevLines: ?Collection,
     *               reasons: Collection, facts: array, summary: string}
     */
    public static function explain(Bill $b): array
    {
        $prev = $b->previous();
        $lines = BillCharges::lines($b);
        $out = ['bill' => $b, 'prev' => $prev, 'lines' => $lines, 'prevLines' => null, 'reasons' => collect(), 'facts' => self::facts($b), 'change' => 0.0, 'direction' => 'first'];
        if (! $prev) {
            $out['summary'] = 'This is the first bill on the account, so there is no earlier bill to compare it with.';

            return $out;
        }
        $prevLines = BillCharges::lines($prev);
        $change = round((float) $b->amount - (float) $prev->amount, 2);
        $reasons = self::reasons($b, $prev, $lines, $prevLines, $change);

        $out['prevLines'] = $prevLines;
        $out['change'] = $change;
        $out['direction'] = abs($change) < 0.01 ? 'same' : ($change > 0 ? 'higher' : 'lower');
        $out['reasons'] = $reasons;
        $out['summary'] = self::summary($out['direction'], $change, $reasons);

        return $out;
    }

    private static function reasons(Bill $b, Bill $prev, Collection $l1, Collection $l0, float $change): Collection
    {
        $money = fn ($v) => '$'.number_format(abs($v), 2);
        $cents = fn ($v) => rtrim(rtrim(number_format($v * 100, 3), '0'), '.').'¢';
        $kwh0 = max(0, (int) $prev->kwh);
        $kwh1 = max(0, (int) $b->kwh);
        $days0 = $prev->days();
        $days1 = $b->days();
        $e0 = BillCharges::sum($l0, 'energy');
        $e1 = BillCharges::sum($l1, 'energy');
        $d0 = BillCharges::sum($l0, 'delivery_kwh');
        $d1 = BillCharges::sum($l1, 'delivery_kwh');
        $eRate0 = $kwh0 ? $e0 / $kwh0 : 0;
        $eRate1 = $kwh1 ? $e1 / $kwh1 : 0;
        $dRate0 = $kwh0 ? $d0 / $kwh0 : 0;
        $dRate1 = $kwh1 ? $d1 / $kwh1 : 0;
        $price0 = $eRate0 + $dRate0;   // what each kWh cost on the last bill, before taxes
        $perDay0 = $days0 ? $kwh0 / $days0 : 0;
        $perDay1 = $days1 ? $kwh1 / $days1 : 0;

        $r = collect();
        $add = function (string $key, float $amount, string $up, string $down, string $detail) use ($r) {
            $r->push(['key' => $key, 'amount' => $amount, 'title' => $amount >= 0 ? $up : $down, 'detail' => $detail]);
        };

        // Usage, split into billing days and daily use
        $usage = ($kwh1 - $kwh0) * $price0;
        $daysPart = ($days1 - $days0) * $perDay0 * $price0;
        $period = fn (Bill $x) => ($x->period_start?->format('M j') ?? '?').' – '.($x->period_end?->format('M j') ?? '?');
        if ($days1 !== $days0) {
            $n = abs($days1 - $days0);
            $add('days', $daysPart, $n.' more '.str('day')->plural($n).' in this billing period', $n.' fewer '.str('day')->plural($n).' in this billing period',
                'This bill covers '.$days1.' days ('.$period($b).'); the last one covered '.$days0.' ('.$period($prev).'). At your last bill\'s '.number_format($perDay0, 1)
                .' kWh a day, that is about '.number_format(abs(($days1 - $days0) * $perDay0)).' kWh '.($days1 > $days0 ? 'more' : 'less').' at '.$cents($price0).' per kWh.');
        }
        $daily = $usage - $daysPart;
        if (abs($perDay1 - $perDay0) >= 0.05 || abs($daily) >= 0.01) {
            $add('daily', $daily, 'You used more electricity each day', 'You used less electricity each day',
                'You used '.number_format($perDay1, 1).' kWh a day, compared with '.number_format($perDay0, 1).' kWh a day on your last bill ('.number_format($kwh1).' kWh in all, compared with '.number_format($kwh0).' kWh). '
                .'At '.$cents($price0).' per kWh for energy and delivery, the difference in daily use comes to '.$money($daily).'.');
        }

        // Energy rate
        $rateFx = ($e1 - $e0) - ($kwh1 - $kwh0) * $eRate0;
        if (abs($rateFx) >= 0.01) {
            $t0 = BillCharges::termOn($prev);
            $t1 = BillCharges::termOn($b);
            $why = $t0 && $t1 && $t0->id !== $t1->id
                ? 'You moved from '.($t0->plan?->name ?? 'your earlier plan').' at '.$cents($eRate0).' per kWh to '.($t1->plan?->name ?? 'a new plan').' at '.$cents($eRate1).' per kWh'
                    .($t1->contract_start ? ', starting '.$t1->contract_start->format('M j, Y') : '').($t0->contract_end && $t1->contract_start && $t0->contract_end->lt($t1->contract_start->copy()->addDay()) ? ', when your earlier contract ended' : '').'.'
                : 'Your energy rate went from '.$cents($eRate0).' to '.$cents($eRate1).' per kWh.';
            $add('rate', $rateFx, 'Your energy rate went up', 'Your energy rate went down', $why.' On '.number_format($kwh1).' kWh, that is '.$money($rateFx).'.');
        }

        // Delivery (set by the utility, passed through)
        $delFx = ($d1 - $d0) - ($kwh1 - $kwh0) * $dRate0;
        $fixFx = BillCharges::sum($l1, 'delivery_fixed') - BillCharges::sum($l0, 'delivery_fixed');
        if (abs($delFx) >= 0.01 || abs($fixFx) >= 0.01) {
            $tdsp = $b->customer->market?->short ?? 'Your utility';
            $fee = BillCharges::feeOn($b->customer->market_id, ($b->period_end ?? $b->billed_on)->toDateString());
            $when = $fee && $fee->effective_on->gt(($prev->period_end ?? $prev->billed_on)) ? ' on '.$fee->effective_on->format('M j, Y') : '';
            $add('delivery', $delFx + $fixFx, $tdsp.' raised its delivery charges', $tdsp.' lowered its delivery charges',
                $tdsp.' changed its delivery charges'.$when.': '.$cents($dRate0).' to '.$cents($dRate1).' per kWh, and '.$money(BillCharges::sum($l0, 'delivery_fixed')).' to '
                .$money(BillCharges::sum($l1, 'delivery_fixed')).' a month. Delivery charges are set by the utility that owns the poles and wires, and are passed through on your bill without markup.');
        }

        // Base charge
        $baseFx = BillCharges::sum($l1, 'base') - BillCharges::sum($l0, 'base');
        if (abs($baseFx) >= 0.01) {
            $add('base', $baseFx, 'Your monthly base charge went up', 'Your monthly base charge went down',
                'The base charge went from '.$money(BillCharges::sum($l0, 'base')).' to '.$money(BillCharges::sum($l1, 'base')).' a month.');
        }

        // Credits, fees and other one-time charges
        foreach ([['credit', 'credits'], ['fee', 'fees'], ['charge', 'charges']] as [$kind, $plural]) {
            $fx = BillCharges::sum($l1, $kind) - BillCharges::sum($l0, $kind);
            if (abs($fx) < 0.01) {
                continue;
            }
            $list = fn (Collection $ls) => $ls->where('kind', $kind)->map(fn ($l) => $l['label'].' ('.$money($l['amount']).')')->implode(', ');
            $was = $list($l0);
            $now = $list($l1);
            $detail = $kind === 'credit'
                ? ($was ? 'Your last bill had '.$was.'. ' : 'Your last bill had no credits. ').($now ? 'This bill has '.$now.'.' : 'This bill has none.')
                : ($now ? 'This bill has '.$now.'. ' : 'This bill has none. ').($was ? 'Your last bill had '.$was.'.' : 'Your last bill had none.');
            $titles = ['credit' => ['Your last bill had a credit this bill doesn\'t', 'This bill has a credit'], 'fee' => ['This bill has a fee', 'Your last bill had a fee this one doesn\'t'],
                'charge' => ['This bill has a one-time charge', 'Your last bill had a one-time charge this one doesn\'t']][$kind];
            $add($kind, $fx, $titles[0], $titles[1], $detail);
        }

        // Taxes follow the other charges; anything else
        $taxFx = BillCharges::sum($l1, 'tax') - BillCharges::sum($l0, 'tax');
        if (abs($taxFx) >= 0.01) {
            $pct = collect(config('billing.taxes'))->sum() * 100;
            $add('tax', $taxFx, 'Taxes and fees went up with your charges', 'Taxes and fees went down with your charges',
                'Taxes and fees are a share of your charges ('.number_format($pct, 2).'% here), so they move with everything above: '.$money(BillCharges::sum($l0, 'tax')).' on your last bill, '.$money(BillCharges::sum($l1, 'tax')).' on this one.');
        }
        $otherFx = BillCharges::sum($l1, 'other') - BillCharges::sum($l0, 'other');
        if (abs($otherFx) >= 0.01) {
            $add('other', $otherFx, 'Other charges and adjustments went up', 'Other charges and adjustments went down',
                'Other charges and adjustments were '.$money(BillCharges::sum($l0, 'other')).' on your last bill and '.$money(BillCharges::sum($l1, 'other')).' on this one.');
        }

        // Round to cents; any rounding difference goes on the largest part, so the parts add up to the bill difference exactly
        $r = $r->map(fn ($x) => ['amount' => round($x['amount'], 2)] + $x)->filter(fn ($x) => abs($x['amount']) >= 0.01)->values();
        $gap = round($change - $r->sum('amount'), 2);
        if (abs($gap) >= 0.01) {
            if ($r->isEmpty()) {
                $r->push(['key' => 'other', 'amount' => $gap, 'title' => 'Other charges and adjustments', 'detail' => 'Small differences in rounding between the two bills.']);
            } else {
                $i = $r->keys()->sortByDesc(fn ($k) => abs($r[$k]['amount']))->first();
                $r[$i] = ['amount' => round($r[$i]['amount'] + $gap, 2)] + $r[$i];
            }
        }

        // Biggest first; within a direction, the parts that pushed the same way as the total lead
        return $r->sortByDesc(fn ($x) => ($x['amount'] * ($change >= 0 ? 1 : -1) > 0 ? 1_000_000 : 0) + abs($x['amount']))->values();
    }

    private static function summary(string $direction, float $change, Collection $reasons): string
    {
        if ($direction === 'same') {
            return 'This bill is the same as your last bill.';
        }
        $main = $reasons->first(fn ($r) => ($r['amount'] > 0) === ($change > 0));

        return 'This bill is $'.number_format(abs($change), 2).' '.$direction.' than your last bill.'
            .($main ? ' The biggest reason: '.lcfirst($main['title']).' ('.($main['amount'] > 0 ? '+' : '−').'$'.number_format(abs($main['amount']), 2).').' : '');
    }

    /** Usage compared with the same time last year and the 12-month average. */
    private static function facts(Bill $b): array
    {
        $facts = [];
        $perDay = $b->days() ? $b->kwh / $b->days() : 0;
        $lastYear = Bill::where('customer_id', $b->customer_id)->whereBetween('billed_on', [$b->billed_on->copy()->subYear()->subDays(20), $b->billed_on->copy()->subYear()->addDays(20)])->orderByDesc('billed_on')->first();
        if ($lastYear) {
            $facts[] = 'Same time last year ('.$lastYear->billed_on->format('M Y').'): '.number_format($lastYear->kwh).' kWh, '.number_format($lastYear->kwh / max(1, $lastYear->days()), 1).' kWh a day, $'.number_format((float) $lastYear->amount, 2).'.';
        }
        $year = Bill::where('customer_id', $b->customer_id)->where('billed_on', '<=', $b->billed_on)->orderByDesc('billed_on')->limit(12)->get();
        if ($year->count() >= 3) {
            $avg = $year->avg('kwh');
            $facts[] = 'Your average over the last '.$year->count().' bills: '.number_format($avg).' kWh and $'.number_format($year->avg('amount'), 2).' a bill. This bill used '
                .number_format(abs($b->kwh - $avg) / max(1, $avg) * 100).'% '.($b->kwh >= $avg ? 'more' : 'less').' than that.';
        }
        $facts[] = 'You used '.number_format($perDay, 1).' kWh a day over '.$b->days().' days. Average price this bill, all charges included: '.number_format((float) $b->amount / max(1, $b->kwh) * 100, 1).'¢ per kWh.';

        return $facts;
    }
}

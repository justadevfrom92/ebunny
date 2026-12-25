<?php

namespace App\Support;

use App\Models\Bill;
use App\Models\CommissionPayment;
use App\Models\CrmLead;
use App\Models\CrmPartner;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Partner and broker commissions for a month, from the accounts their won leads became (crm_leads.partner_id and
 * customer_id) and those accounts' bills that month. Per kWh partners: billed kWh × rate. Percent partners
 * ("% of first-year revenue"): the bill amounts × rate, for bills in the account's first 12 months.
 */
class Commissions
{
    /** @return Collection<int, array{partner: CrmPartner, accounts: Collection, kwh: int, revenue: float, amount: float, paid: ?CommissionPayment}> */
    public static function month(Carbon $month): Collection
    {
        $from = $month->copy()->startOfMonth();
        $to = $month->copy()->endOfMonth();
        $leads = CrmLead::with('customer')->whereNotNull('partner_id')->whereNotNull('customer_id')->get()->groupBy('partner_id');
        $paid = CommissionPayment::with('payer')->where('month', $from->format('Y-m'))->get()->keyBy('crm_partner_id');

        return CrmPartner::whereIn('id', $leads->keys())->orderBy('name')->get()->map(function (CrmPartner $p) use ($leads, $from, $to, $paid) {
            $accounts = $leads[$p->id]->map(function ($lead) use ($p, $from, $to) {
                $c = $lead->customer;
                $bills = Bill::where('customer_id', $c->id)->whereBetween('billed_on', [$from->toDateString(), $to->toDateString()])->get();
                $firstYear = $c->actual_start ? $bills->filter(fn ($b) => $b->billed_on->lt($c->actual_start->copy()->addYear())) : $bills;
                $kwh = (int) $bills->sum('kwh');
                $revenue = round((float) $firstYear->sum('amount'), 2);

                return ['customer' => $c, 'kwh' => $kwh, 'revenue' => $revenue, 'bills' => $bills->count(),
                    'amount' => round($p->commission_basis === 'kwh' ? $kwh * $p->commission_rate : $revenue * $p->commission_rate, 2)];
            })->filter(fn ($a) => $a['bills'] > 0)->values();

            return ['partner' => $p, 'accounts' => $accounts, 'kwh' => $accounts->sum('kwh'), 'revenue' => round($accounts->sum('revenue'), 2),
                'amount' => round($accounts->sum('amount'), 2), 'paid' => $paid[$p->id] ?? null];
        })->filter(fn ($r) => $r['accounts']->isNotEmpty() || $r['paid'])->values();
    }
}

<?php

namespace App\Support;

use App\Models\Bill;
use App\Services\AccountActions;

/**
 * The first bill on an account: a text and email saying what it covers and why it's a partial month (when it is),
 * sent once when the bill arrives (config billing.first_bill_explainer). Texts wait for the customer's text hours.
 */
class FirstBill
{
    public static function explain(Bill $b): bool
    {
        $c = $b->customer;
        // Only a bill that just arrived (not one loaded from history) on an account with no other bill
        if (! config('billing.first_bill_explainer') || ! $c || $c->first_bill_explained_at || ! $b->billed_on || $b->billed_on->lt(today()->subDays(7)) || $c->bills()->count() !== 1) {
            return false;
        }
        $es = CustomerText::lang($c) === 'es';
        $fmt = fn ($d) => $d?->locale($es ? 'es' : 'en')->translatedFormat($es ? 'j \d\e F' : 'M j');
        $days = $b->days();
        $msg = CustomerText::get($c, 'first_bill', ['amount' => number_format($b->amount, 2), 'due' => $fmt($b->due_on ?? $c->due_date) ?? '—', 'days' => $days,
            'from' => $fmt($b->period_start) ?? '—', 'to' => $fmt($b->period_end) ?? '—',
            'partial' => trans('customer.first_bill_'.($days < (int) config('billing.first_bill_full_days') ? 'partial' : 'full'), [], CustomerText::lang($c)),
            'url' => route('myaccount.bills')]);
        $a = new AccountActions($c, null, 'System');
        $c->phone && CustomerReminders::textable($c) && $a->alert('SMS', 'First bill explainer', $msg);
        $c->email && $a->alert('Email', 'First bill explainer', $msg);
        $c->forceFill(['first_bill_explained_at' => now()])->saveQuietly();
        $c->notes()->create(['author' => 'System', 'category' => 'Contact', 'action' => 'First Bill Explainer', 'priority' => 'Low',
            'body' => 'First bill explainer sent: $'.number_format($b->amount, 2).' for '.$days.' days.']);

        return true;
    }
}

<?php

namespace App\Support;

use App\Models\Customer;

/** Monthly budget (My Account → Profile): tell the customer once a billing cycle when the next bill is on pace to go over it. */
class Budget
{
    /** ['projected' => dollars, 'budget' => dollars, 'over' => bool, 'cycle_of' => last bill date] or null when there's no budget or no estimate yet. */
    public static function status(Customer $c): ?array
    {
        if (! $c->budget_amount || ! $p = BillShock::project($c)) {
            return null;
        }

        return ['projected' => $p['projected'], 'budget' => (float) $c->budget_amount, 'over' => $p['projected'] > (float) $c->budget_amount, 'cycle_of' => $p['last_bill']->billed_on, 'since' => $p['since'], 'days' => $p['days']];
    }

    /** Over budget and not told yet this cycle. */
    public static function due(Customer $c): ?array
    {
        $s = self::status($c);

        return $s && $s['over'] && ! ($c->budget_alerted_for && $c->budget_alerted_for->gte($s['cycle_of'])) ? $s : null;
    }

    public static function message(Customer $c, array $s): string
    {
        return CustomerText::get($c, 'budget_alert', ['projected' => number_format($s['projected']), 'budget' => number_format($s['budget']), 'url' => route('myaccount.dashboard')]);
    }
}

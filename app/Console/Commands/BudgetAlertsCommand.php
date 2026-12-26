<?php

namespace App\Console\Commands;

use App\Models\Customer;
use App\Services\AccountActions;
use App\Support\Budget;
use App\Support\CustomerReminders;

/** Daily: customers who set a monthly budget hear once a billing cycle when the next bill is on pace to go over it. */
class BudgetAlertsCommand extends TrackedCommand
{
    protected $signature = 'et:budget-alerts {--user= : ID of the admin who ran it}';

    protected $description = 'Tell customers when their next bill is on pace to go over their budget';

    protected function work(): array
    {
        $n = 0;
        Customer::whereNotNull('budget_amount')->each(function (Customer $c) use (&$n) {
            if (! $s = Budget::due($c)) {
                return;
            }
            $a = new AccountActions($c, null, 'System');
            CustomerReminders::textable($c) ? $a->alert('SMS', 'Budget alert', Budget::message($c, $s)) : ($c->email ? $a->alert('Email', 'Budget alert', Budget::message($c, $s)) : null);
            $c->forceFill(['budget_alerted_for' => $s['cycle_of']])->saveQuietly();
            $c->notes()->create(['author' => 'System', 'category' => 'Contact', 'action' => 'Budget Alert', 'priority' => 'Low',
                'body' => 'Budget alert: next bill on pace for about $'.number_format($s['projected'], 2).', over their $'.number_format($s['budget'], 2).' budget.']);
            $n++;
        });

        return ['OK', $n ? $n.' budget '.str('alert')->plural($n).' sent.' : 'No one over budget today.'];
    }
}

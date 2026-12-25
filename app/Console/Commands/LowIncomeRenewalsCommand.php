<?php

namespace App\Console\Commands;

use App\Models\Customer;
use App\Services\AccountActions;
use App\Support\CustomerText;
use App\Support\LowIncome;

/** Remind low-income discount customers to re-certify before it ends (config billing.low_income.remind_days). Once per certification. */
class LowIncomeRenewalsCommand extends TrackedCommand
{
    protected $signature = 'et:low-income-renewals {--user= : ID of the admin who ran it}';

    protected $description = 'Remind customers to re-certify for the low-income discount';

    protected function work(): array
    {
        $n = 0;
        LowIncome::dueReminder()->each(function (Customer $c) use (&$n) {
            $text = CustomerText::get($c, 'low_income_renewal', ['date' => $c->low_income_expires_on->format('n/j/Y'), 'phone' => config('brand.phone')]);
            $a = new AccountActions($c, null, 'System');
            $c->email ? $a->alert('Email', 'Low-income discount renewal', $text) : $a->alert('SMS', 'Low-income discount renewal', $text);
            $c->forceFill(['low_income_reminded_on' => today()])->saveQuietly();
            $c->notes()->create(['author' => 'System', 'category' => 'Contact', 'body' => 'Reminded to re-certify for the low-income discount (ends '.$c->low_income_expires_on->format('n/j/Y').').']);
            $n++;
        });

        return ['OK', $n ? $n.' re-certification '.str('reminder')->plural($n).' sent.' : 'No low-income renewals due.'];
    }
}

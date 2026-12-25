<?php

namespace App\Console\Commands;

use App\Models\Customer;
use App\Services\AccountActions;
use App\Support\CustomerText;
use App\Support\Prepaid;

/** Daily: tell prepaid customers when only a few days of funds are left (once until they pay again). */
class PrepaidAlertsCommand extends TrackedCommand
{
    protected $signature = 'et:prepaid-alerts {--user= : ID of the admin who ran it}';

    protected $description = 'Tell prepaid customers when their funds are running low';

    protected function work(): array
    {
        $n = 0;
        Customer::where('prepaid', true)->each(function (Customer $c) use (&$n) {
            if (! $s = Prepaid::due($c)) {
                return;
            }
            $text = CustomerText::get($c, 'prepaid_low', ['funds' => number_format($s['funds'], 2), 'days' => $s['days'], 'url' => route('myaccount.pay')]);
            $a = new AccountActions($c, null, 'System');
            $c->phone ? $a->alert('SMS', 'Prepaid funds low', $text) : $a->alert('Email', 'Prepaid funds low', $text);
            $c->forceFill(['prepaid_alerted_at' => now()])->saveQuietly();
            $c->notes()->create(['author' => 'System', 'category' => 'Billing', 'body' => 'Prepaid low-funds alert: $'.number_format($s['funds'], 2).' left, about '.$s['days'].' days.']);
            $n++;
        });

        return ['OK', $n ? $n.' low-funds '.str('alert')->plural($n).' sent.' : 'No prepaid accounts running low.'];
    }
}

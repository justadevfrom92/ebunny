<?php

namespace App\Console\Commands;

use App\Models\Customer;
use App\Services\AccountActions;
use App\Support\BillShock;

/** Daily: tell customers whose next bill is on pace to be well over their usual one (one alert per billing cycle). */
class BillShockCommand extends TrackedCommand
{
    protected $signature = 'et:bill-shock {--user= : ID of the admin who ran it}';

    protected $description = 'Warn customers whose next bill is on pace to be much higher than usual';

    protected function work(): array
    {
        $sent = 0;
        Customer::where('status', 'Good - On Flow')->has('bills')->chunkById(200, function ($customers) use (&$sent) {
            foreach ($customers as $c) {
                if (! $p = BillShock::due($c)) {
                    continue;
                }
                $a = new AccountActions($c, null, 'System');
                $msg = BillShock::message($c, $p);
                if ($c->phone) {
                    $a->alert('SMS', 'Bill shock alert', $msg);
                }
                if ($c->email) {
                    $a->alert('Email', 'Bill shock alert', $msg);
                }
                $c->forceFill(['bill_shock_on' => today()])->saveQuietly();
                $c->notes()->create(['author' => 'System', 'category' => 'Contact', 'action' => 'Bill Shock Alert', 'priority' => 'Low',
                    'body' => 'Bill shock alert sent: next bill on pace for $'.number_format($p['projected'], 2).' (usual $'.number_format($p['usual'], 2).'), '.$p['per_day'].' kWh a day over '.$p['days'].' days.']);
                $sent++;
            }
        });

        return ['OK', $sent ? $sent.' bill shock '.str('alert')->plural($sent).' sent.' : 'No bills on pace to be much higher than usual.'];
    }
}

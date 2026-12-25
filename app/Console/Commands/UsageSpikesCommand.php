<?php

namespace App\Console\Commands;

use App\Models\Customer;
use App\Services\AccountActions;
use App\Support\UsageSpikes;

/** Daily: tell customers who asked when a day's use was far above their usual (config billing.usage_spike). */
class UsageSpikesCommand extends TrackedCommand
{
    protected $signature = 'et:usage-spikes {--user= : ID of the admin who ran it}';

    protected $description = 'High-usage day alerts for customers who turned them on';

    protected function work(): array
    {
        $sent = 0;
        Customer::where('spike_alert', true)->chunkById(200, function ($customers) use (&$sent) {
            foreach ($customers as $c) {
                if (! $s = UsageSpikes::due($c)) {
                    continue;
                }
                (new AccountActions($c, null, 'System'))->alert($c->usage_alert_channel === 'email' ? 'Email' : 'SMS', 'High usage day', UsageSpikes::message($c, $s));
                $c->forceFill(['spike_alerted_on' => today()])->saveQuietly();
                $c->notes()->create(['author' => 'System', 'category' => 'Contact', 'body' => 'High-usage day alert: '.number_format($s['kwh']).' kWh on '.$s['day']->format('n/j').', '.$s['times'].'× their usual '.$s['usual'].' kWh a day.']);
                $sent++;
            }
        });

        return ['OK', $sent ? $sent.' high-usage day '.str('alert')->plural($sent).' sent.' : 'No high-usage days to report.'];
    }
}

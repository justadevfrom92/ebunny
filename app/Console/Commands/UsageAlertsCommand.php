<?php

namespace App\Console\Commands;

use App\Models\Customer;
use App\Services\AccountActions;
use App\Support\UsageAlerts;

/** Daily: text or email customers whose month is on pace to pass the limit they set (one alert a month). */
class UsageAlertsCommand extends TrackedCommand
{
    protected $signature = 'et:usage-alerts {--user= : ID of the admin who ran it}';

    protected $description = 'Send usage alerts to customers on pace to pass their limit';

    protected function work(): array
    {
        $sent = 0;
        Customer::where('usage_alert', true)->whereNotNull('usage_alert_kwh')->chunkById(200, function ($customers) use (&$sent) {
            foreach ($customers as $c) {
                if (! UsageAlerts::due($c)) {
                    continue;
                }
                (new AccountActions($c, null, 'System'))->alert($c->usage_alert_channel === 'email' ? 'Email' : 'SMS', 'Usage alert', UsageAlerts::message($c));
                $c->forceFill(['usage_alerted_on' => today()])->saveQuietly();
                $c->notes()->create(['author' => 'System', 'category' => 'Contact', 'action' => 'Usage Alert', 'priority' => 'Low',
                    'body' => 'Usage alert sent by '.($c->usage_alert_channel === 'email' ? 'email' : 'text').': on pace for '.number_format(UsageAlerts::month($c)['projected']).' kWh (limit '.number_format($c->usage_alert_kwh).').']);
                $sent++;
            }
        });

        return ['OK', $sent ? $sent.' usage '.str('alert')->plural($sent).' sent.' : 'No customers over their limit.'];
    }
}

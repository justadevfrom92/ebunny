<?php

namespace App\Console\Commands;

use App\Models\PeakDay;
use App\Support\PeakDays;

/** Daily, mid-afternoon Central: send the alert for tomorrow's peak days (Rodeo → Peak Days) that haven't gone out. */
class PeakDayAlertsCommand extends TrackedCommand
{
    protected $signature = 'et:peak-day-alerts {--user= : ID of the admin who ran it}';

    protected $description = 'Text customers the afternoon before a peak day';

    protected function work(): array
    {
        $days = PeakDay::whereNull('sent_at')->whereDate('day', today('America/Chicago')->addDay()->toDateString())->get();
        $n = $days->sum(fn ($d) => PeakDays::send($d));

        return ['OK', $days->isEmpty() ? 'No peak day tomorrow.' : 'Peak day alert sent to '.number_format($n).' customers.'];
    }
}

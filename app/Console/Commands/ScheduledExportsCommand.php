<?php

namespace App\Console\Commands;

use App\Models\ExportSchedule;
use App\Support\ScheduledExports;

/** Hourly: email the scheduled exports whose time has come. */
class ScheduledExportsCommand extends TrackedCommand
{
    protected $signature = 'et:scheduled-exports {--user= : ID of the admin who ran it}';

    protected $description = 'Email scheduled exports (saved searches and reports) as CSV';

    protected function work(): array
    {
        $n = 0;
        foreach (ExportSchedule::with(['user', 'savedSearch', 'savedReport'])->where('active', true)->get() as $s) {
            if ($s->isDue()) {
                ScheduledExports::send($s);
                $n++;
            }
        }

        return ['OK', $n ? $n.' scheduled '.str('export')->plural($n).' sent.' : 'No scheduled exports due.'];
    }
}

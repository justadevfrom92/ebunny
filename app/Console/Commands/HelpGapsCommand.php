<?php

namespace App\Console\Commands;

use App\Models\AdminNotification;
use App\Support\HelpGaps;

/** 1st of the month: last month's help article gaps report (Lando → Help Articles) */
class HelpGapsCommand extends TrackedCommand
{
    protected $signature = 'et:help-gaps {--user= : ID of the admin who ran it}';

    protected $description = 'Monthly report of customer issues with no help article';

    protected function work(): array
    {
        $run = HelpGaps::run();
        $open = $run->items()->where('status', 'open')->count();
        if ($open) {
            AdminNotification::notify(AdminNotification::appUsers('lando'), 'report', 'Help article gaps for '.$run->month->format('F').': '.$open.' issues need an article', null, route('lando.help-articles', ['run' => $run->id]));
        }

        return ['OK', $run->month->format('F Y').': '.$run->tickets.' tickets, '.$run->calls.' calls, '.$open.' issues need an article.'];
    }
}

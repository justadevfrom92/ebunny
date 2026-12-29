<?php

namespace App\Console\Commands;

use App\Support\WeeklyUsage;

/** Mondays: email last week's usage to customers who turned it on in My Account */
class WeeklyUsageCommand extends TrackedCommand
{
    protected $signature = 'et:weekly-usage {--user= : ID of the admin who ran it}';

    protected $description = 'Email the weekly usage summary to customers who asked for it';

    protected function work(): array
    {
        $n = WeeklyUsage::send();

        return ['OK', $n.' weekly usage '.str('email')->plural($n).' sent.'];
    }
}

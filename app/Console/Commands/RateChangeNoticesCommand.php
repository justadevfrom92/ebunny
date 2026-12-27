<?php

namespace App\Console\Commands;

use App\Support\RateChangeNotices;

/** Daily: tell customers on month-to-month plans about a rate change coming up. */
class RateChangeNoticesCommand extends TrackedCommand
{
    protected $signature = 'et:rate-change-notices {--user= : ID of the admin who ran it}';

    protected $description = 'Tell month-to-month customers about an upcoming rate change';

    protected function work(): array
    {
        $n = RateChangeNotices::send();

        return ['OK', $n ? $n.' rate change '.str('notice')->plural($n).' sent.' : 'No new rate change notices to send.'];
    }
}

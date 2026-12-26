<?php

namespace App\Console\Commands;

use App\Models\SiteNotice;
use App\Support\OutageTexts;

/** Every 10 minutes: an outage banner that turned itself off (its end time passed) sends its all-clear text. */
class OutageAllClearCommand extends TrackedCommand
{
    protected $signature = 'et:outage-all-clear {--user= : ID of the admin who ran it}';

    protected $description = 'All-clear texts for outages whose banner turned itself off';

    protected function work(): array
    {
        $n = 0;
        foreach (SiteNotice::where('tone', 'outage')->where('text_customers', true)->whereNull('all_clear_at')->whereNull('ended_at')->whereNotNull('ends_at')->where('ends_at', '<=', now())->get() as $notice) {
            $n += OutageTexts::allClear($notice);
        }

        return ['OK', $n ? $n.' all-clear '.str('text')->plural($n).' sent.' : 'No outages ended on their own.'];
    }
}

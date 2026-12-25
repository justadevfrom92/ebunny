<?php

namespace App\Console\Commands;

use App\Models\Customer;
use App\Support\PastDue;

/** Daily: past-due reminders, disconnect notices and the review queue (config billing.past_due). */
class PastDueSteps extends TrackedCommand
{
    protected $signature = 'et:past-due {--user= : ID of the admin who ran it}';

    protected $description = 'Past-due reminders, disconnect notices, and the review queue for accounts past their disconnect date';

    protected function work(): array
    {
        $done = [];
        Customer::where('status', 'Good - On Flow')->where('balance', '>=', (float) config('billing.past_due.min_balance'))->chunkById(200, function ($customers) use (&$done) {
            foreach ($customers as $c) {
                if ($step = PastDue::run($c)) {
                    $done[$step] = ($done[$step] ?? 0) + 1;
                }
            }
        });

        return ['OK', $done ? collect($done)->map(fn ($n, $s) => $s.': '.$n)->implode(', ').'.' : 'No past-due steps today.'];
    }
}

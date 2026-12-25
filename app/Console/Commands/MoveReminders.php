<?php

namespace App\Console\Commands;

use App\Support\CustomerReminders;

/** Daily: remind customers a few days before service starts or ends at an address (once each). */
class MoveReminders extends TrackedCommand
{
    protected $signature = 'et:move-reminders {--user= : ID of the admin who ran it}';

    protected $description = 'Remind customers a few days before their service starts or ends at an address';

    protected function work(): array
    {
        $n = 0;
        foreach (CustomerReminders::movesDue() as $which => $addresses) {
            foreach ($addresses as $a) {
                CustomerReminders::move($a, $which);
                $n++;
            }
        }

        return ['OK', $n ? $n.' move '.str('reminder')->plural($n).' sent.' : 'No move dates coming up.'];
    }
}

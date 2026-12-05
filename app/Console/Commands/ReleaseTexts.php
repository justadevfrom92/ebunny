<?php

namespace App\Console\Commands;

use App\Models\ContactLog;

/** Texts held for quiet hours (before 9 AM or after 8 PM the customer's time): send the ones whose 9 AM has come. */
class ReleaseTexts extends TrackedCommand
{
    protected $signature = 'et:release-texts {--user= : ID of the admin who ran it}';

    protected $description = 'Send texts held until the customer\'s 9 AM';

    protected function work(): array
    {
        $n = ContactLog::where('channel', 'SMS')->where('status', 'held')->where('send_after', '<=', now())
            ->update(['status' => 'queued', 'updated_at' => now()]);

        return ['OK', $n ? $n.' held '.str('text')->plural($n).' sent.' : 'No held texts due.'];
    }
}

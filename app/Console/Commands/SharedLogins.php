<?php

namespace App\Console\Commands;

use App\Support\StaffWatch;

/** Every 15 minutes: warn when a staff account is active from two places at once. */
class SharedLogins extends TrackedCommand
{
    protected $signature = 'et:shared-logins {--user= : ID of the admin who ran it}';

    protected $description = 'Warn when a staff account is active from two places at once';

    protected function work(): array
    {
        $n = StaffWatch::alertShared();

        return ['OK', $n ? $n.' shared sign-in '.str('alert')->plural($n).' sent.' : 'No accounts signed in from two places.'];
    }
}

<?php

namespace App\Console\Commands;

use App\Support\LeadDigest;

/** Weekdays 7:30am Central: one email to each Lead with what's waiting on Leads */
class LeadDigestCommand extends TrackedCommand
{
    protected $signature = 'et:lead-digest {--user= : ID of the admin who ran it}';

    protected $description = 'Email Leads a morning digest of what is waiting on them';

    protected function work(): array
    {
        $n = LeadDigest::send();

        return ['OK', 'Digest sent to '.$n.' '.str('Lead')->plural($n).'.'];
    }
}

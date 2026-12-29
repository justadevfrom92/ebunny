<?php

namespace App\Console\Commands;

use App\Support\MissedCalls;

/** Every 10 minutes: turn missed calls (callers who hung up waiting) into call backs */
class MissedCallsCommand extends TrackedCommand
{
    protected $signature = 'et:missed-calls {--user= : ID of the admin who ran it}';

    protected $description = 'Turn missed calls into call backs';

    protected function work(): array
    {
        $n = MissedCalls::queue();

        return ['OK', $n.' call '.str('back')->plural($n).' added.'];
    }
}

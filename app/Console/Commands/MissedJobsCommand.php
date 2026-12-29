<?php

namespace App\Console\Commands;

use App\Models\AdminNotification;
use App\Support\MissedJobs;
use App\Support\OnCall;
use Illuminate\Support\Facades\Cache;

/** Every 15 minutes: tell Sheriff once about each scheduled job that didn't run when it was due. */
class MissedJobsCommand extends TrackedCommand
{
    protected $signature = 'et:missed-jobs {--user= : ID of the admin who ran it}';

    protected $description = 'Alert when a scheduled job did not run on time';

    protected function work(): array
    {
        $missed = MissedJobs::all();
        $new = $missed->filter(fn ($due, $command) => Cache::add('missed-job.'.$command.'.'.$due->timestamp, true, now()->addDays(2)));
        if ($new->isNotEmpty()) {
            OnCall::alert(AdminNotification::appUsers('sheriff'), 'missed_job', $new->count().' scheduled '.str('job')->plural($new->count()).' didn\'t run on time',
                $new->map(fn ($due, $command) => (config('admin.jobs.'.$command)[0] ?? $command).' (due '.$due->copy()->setTimezone('America/Chicago')->format('n/j g:i A').' Central)')->implode(', ').'.',
                route('sheriff.jobs.index'));
        }

        return [$missed->isNotEmpty() ? 'Warning' : 'OK', $missed->isEmpty() ? 'Every job ran on time.' : $missed->count().' missed: '.$missed->keys()->implode(', ').'.'];
    }
}

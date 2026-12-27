<?php

namespace App\Support;

use App\Models\JobRun;
use Cron\CronExpression;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * A scheduled job is missed when it was due (its cron in config admin.jobs) more than config admin.missed_job_grace
 * minutes ago and no run started since then. Jobs that have never run are not counted until they have run once
 * (a new install has no history). Not counted while the scheduler or crons are taken down in Sheriff → Heartbeat.
 */
class MissedJobs
{
    /** [command => due Carbon] for each missed job */
    public static function all(): Collection
    {
        if (HeartbeatControl::isDown('scheduler') || HeartbeatControl::isDown('crons')) {
            return collect();
        }
        $grace = (int) config('admin.missed_job_grace');
        $last = JobRun::selectRaw('command, max(started_at) as at')->groupBy('command')->pluck('at', 'command');

        return collect(config('admin.jobs'))->map(function ($job, $command) use ($grace, $last) {
            if (! isset($last[$command])) {
                return null;
            }
            $due = Carbon::instance(CronExpression::factory($job[1])->getPreviousRunDate(now()->subMinutes($grace), 0, true, config('app.timezone')));

            return Carbon::parse($last[$command])->lt($due) ? $due : null;
        })->filter();
    }
}

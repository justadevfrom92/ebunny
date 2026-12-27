<?php

namespace App\Console\Commands;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Nightly: delete log rows older than their keep-for days (config admin.log_retention; 0 keeps them). */
class LogCleanupCommand extends TrackedCommand
{
    protected $signature = 'et:log-cleanup {--user= : ID of the admin who ran it}';

    protected $description = 'Delete old log rows by the keep-for days';

    protected function work(): array
    {
        $done = [];
        foreach (config('admin.log_retention') as $table => [$label, $column, $days]) {
            if ($days > 0 && Schema::hasTable($table)) {
                // In chunks so a big table doesn't lock everything at once
                $n = 0;
                do {
                    $ids = DB::table($table)->where($column, '<', now()->subDays($days))->limit(1000)->pluck('id');
                    $n += $ids->isEmpty() ? 0 : DB::table($table)->whereIn('id', $ids)->delete();
                } while ($ids->count() === 1000);
                $n && $done[] = number_format($n).' '.lcfirst($label).' (over '.$days.' days)';
            }
        }

        return ['OK', $done ? 'Deleted '.implode(', ', $done).'.' : 'Nothing old enough to delete.'];
    }
}

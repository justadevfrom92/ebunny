<?php

namespace App\Console\Commands;

use App\Models\AdminNotification;
use App\Support\OnCall;
use Illuminate\Support\Facades\DB;
use PDO;
use Throwable;

/**
 * Nightly: copy the database to storage/app/backups, then test the copy (SQLite integrity check and the same row
 * counts in every table as the live database). Keeps the newest config admin.backups_keep. Sheriff is told on a failure.
 * Only SQLite databases are backed up this way; another database needs its own backup tool.
 */
class BackupCommand extends TrackedCommand
{
    protected $signature = 'et:backup {--user= : ID of the admin who ran it}';

    protected $description = 'Back up the database and test the copy';

    protected function work(): array
    {
        if (DB::connection()->getDriverName() !== 'sqlite') {
            return ['Skipped', 'This backup works with SQLite only; the '.DB::connection()->getDriverName().' database needs its own backup tool.'];
        }
        $dir = storage_path('app/backups');
        is_dir($dir) || mkdir($dir, 0750, true);
        $file = $dir.'/database-'.now()->format('Y-m-d-His').'.sqlite';
        try {
            DB::statement('VACUUM INTO ?', [$file]);
            $copy = new PDO('sqlite:'.$file);
            $copy->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $check = $copy->query('PRAGMA integrity_check')->fetchColumn();
            if ($check !== 'ok') {
                throw new \RuntimeException('The copy failed its integrity check: '.$check);
            }
            $tables = collect(DB::select("select name from sqlite_master where type = 'table' and name not like 'sqlite_%'"))->pluck('name');
            $off = $tables->filter(fn ($t) => (int) DB::table($t)->count() !== (int) $copy->query('select count(*) from "'.str_replace('"', '""', $t).'"')->fetchColumn());
            // Rows written while the copy ran can differ by a few; only the job tables change that fast
            $off = $off->reject(fn ($t) => in_array($t, ['job_runs', 'jobs', 'heartbeats', 'heartbeat_pulses', 'cache', 'cache_locks', 'sessions'], true));
            if ($off->isNotEmpty()) {
                throw new \RuntimeException('The copy has different row counts in: '.$off->implode(', '));
            }
            $copy = null;
        } catch (Throwable $e) {
            is_file($file) && @unlink($file);
            OnCall::alert(AdminNotification::appUsers('sheriff'), 'backup', 'Database backup failed', $e->getMessage(), route('sheriff.jobs.index'));

            return ['Failed', 'Backup failed: '.$e->getMessage()];
        }
        $all = collect(glob($dir.'/database-*.sqlite'))->sort()->values();
        $all->slice(0, max(0, $all->count() - (int) config('admin.backups_keep')))->each(fn ($f) => @unlink($f));
        $kept = min($all->count(), (int) config('admin.backups_keep'));

        return ['OK', 'Backed up and tested '.$tables->count().' tables ('.number_format(filesize($file) / 1048576, 1).' MB). Keeping '.$kept.' '.str('backup')->plural($kept).'.'];
    }
}

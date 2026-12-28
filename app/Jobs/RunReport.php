<?php

namespace App\Jobs;

use App\Models\AdminNotification;
use App\Models\ReportRun;
use App\Models\SavedReport;
use App\Reports\Report;
use App\Support\Export;
use App\Support\ExportApproval;
use App\Support\ExportStamp;
use App\Support\HeartbeatControl;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Runs a report in the background (the queue worker: php artisan queue:work),
 * saves it as an .xlsx and keeps the first rows for the run's page in Walker.
 */
class RunReport implements ShouldQueue
{
    use Queueable;

    public int $timeout = 1800;

    public int $tries = 1;

    public function __construct(public int $runId) {}

    public function handle(): void
    {
        if (HeartbeatControl::isDown('reports')) {
            self::dispatch($this->runId)->delay(now()->addMinutes(5));   // reports are taken down in Heartbeat: try again later

            return;
        }
        $run = ReportRun::findOrFail($this->runId);
        $run->update(['status' => 'running', 'started_at' => now(), 'error' => null]);
        $started = microtime(true);

        $report = Report::make($run->report);
        $records = $report->query($run->params + $report->defaults());
        // A summary (counts) or every row with the report's export columns
        [$header, $rows] = $run->summary ? $report->summary($records) : $report->detail($records, $run->report);
        $rows = collect($rows)->values();
        $format = array_key_exists($run->format, Export::FORMATS) ? $run->format : 'xlsx';
        $file = 'reports/'.$run->report.($run->summary ? '-summary' : '').'-'.$run->id.'.'.Export::FORMATS[$format][1];
        $content = Export::build($format, $header, $rows, $run->title ?? $run->report, ExportStamp::text($run->user));
        Storage::disk('local')->put($file, $content);

        // The first rows are kept with the run so its page can show them without running the report again
        $run->update(['status' => 'done', 'file' => $file, 'file_size' => strlen($content), 'rows' => $records->count(), 'finished_at' => now(),
            'duration_ms' => (int) round((microtime(true) - $started) * 1000),
            'preview' => ['header' => $header, 'rows' => $rows->take(25)->map(fn ($r) => array_values((array) $r))->all()]]);
        // Big exports wait for a Lead to approve them (config admin.export_approval)
        ExportApproval::check($run->fresh());
        $waiting = ExportApproval::blocked($run->fresh());
        // Walker reports are "reports done"; Corral exports are "files finished"
        AdminNotification::notify($run->user, $run->app === 'walker' ? 'report' : 'file', ($run->app === 'walker' ? 'Report ready: ' : 'Export ready: ').$run->label(),
            number_format($run->rows).' rows · '.$run->formatLabel().($waiting ? ' · waiting for a Lead to approve the download' : ''), route('admin.files.show', $run));
        if (! $waiting) {
            $this->copyToSubscribers($run->fresh());
        }
    }

    /** A saved report someone subscribed to (Walker → Saved Reports): their own copy in My Files, and a notification. */
    private function copyToSubscribers(ReportRun $run): void
    {
        $saved = $run->saved_report_id ? SavedReport::with('subscribers')->find($run->saved_report_id) : null;
        foreach ($saved?->subscribers ?? [] as $u) {
            if ($u->id === $run->user_id || ! $u->active || ! $u->hasPerm('walker')) {
                continue;
            }
            $copy = $run->replicate(['saved_report_id']);
            $copy->forceFill(['user_id' => $u->id, 'copied_from_id' => $run->id, 'file' => $run->file ? preg_replace('#(\.[a-z]+)$#', '-u'.$u->id.'$1', $run->file) : null])->save();
            if ($run->file) {
                Storage::disk('local')->copy($run->file, $copy->file);
            }
            AdminNotification::notify($u, 'report', 'Subscribed report ready: '.$saved->name, number_format($run->rows).' rows · '.$run->formatLabel().' · run by '.($run->user?->name ?? 'System'), route('admin.files.show', $copy));
        }
    }

    public function failed(Throwable $e): void
    {
        ReportRun::whereKey($this->runId)->update(['status' => 'failed', 'finished_at' => now(), 'error' => mb_substr($e->getMessage(), 0, 2000)]);
        if ($run = ReportRun::find($this->runId)) {
            AdminNotification::notify($run->user, $run->app === 'walker' ? 'report' : 'file', 'Report failed: '.$run->label(), mb_substr($e->getMessage(), 0, 200), route('admin.files.show', $run));
        }
    }
}

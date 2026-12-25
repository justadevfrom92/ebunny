<?php

namespace App\Support;

use App\Http\Controllers\Backend\Corral\CustomerController;
use App\Models\AdminNotification;
use App\Models\Customer;
use App\Models\ExportLog;
use App\Models\ExportSchedule;
use App\Reports\Report;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/** Builds a scheduled export's CSV and emails it (et:scheduled-exports). */
class ScheduledExports
{
    /** [file name, CSV, row count], or a reason it can't be built. */
    public static function build(ExportSchedule $s): array|string
    {
        $u = $s->user;
        if (! $u?->active) {
            return 'its owner\'s account is turned off';
        }
        if ($s->source === 'search') {
            if (! $s->savedSearch || ! $u->hasPerm('corral')) {
                return $s->savedSearch ? 'its owner can\'t open Corral' : 'the saved search was removed';
            }
            $q = Customer::with(['plan', 'market'])->latest();
            CustomerController::applyFilters($q, $s->savedSearch->filters ?? []);
            $rows = $q->get()->map(fn ($c) => [$c->account, $c->created_at->toDateString(), $c->status, $c->name, $c->type, $c->email, $c->phone, $c->address, $c->city, $c->zip,
                $c->plan?->name, $c->market?->name, number_format((float) $c->balance, 2, '.', '')]);
            $header = ['Account', 'Created', 'Status', 'Name', 'Type', 'Email', 'Phone', 'Address', 'City', 'ZIP', 'Plan', 'Market', 'Balance'];
            $title = $s->savedSearch->name;
        } else {
            $saved = $s->savedReport;
            if (! $saved || ! $saved->definition() || ! $u->hasPerm('walker') || (! $saved->shared && $saved->user_id !== $u->id)) {
                return ! $saved || ! $saved->definition() ? 'the saved report was removed' : 'its owner can\'t open this report';
            }
            $report = Report::make($saved->report);
            $params = array_merge($report->defaults(), $saved->params ?? []);
            // Reports with dates cover the day, week or month before each send
            if (array_key_exists('start', $params) && array_key_exists('end', $params)) {
                [$params['start'], $params['end']] = $s->period();
            }
            $records = $report->query($params);
            [$header, $rows] = $saved->summary ? $report->summary($records) : $report->detail($records, $saved->report);
            $rows = collect($rows)->values();
            $title = $saved->name;
        }
        $file = Str::slug($title).'-'.now()->setTimezone(config('corral.text_hours.timezone'))->format('Y-m-d').'.csv';

        return [$file, Export::build('csv', $header, $rows, $title), $rows->count()];
    }

    /** Send it now. Returns a one-line result. */
    public static function send(ExportSchedule $s): string
    {
        $built = self::build($s);
        if (is_string($built)) {
            $s->forceFill(['last_sent_at' => now()])->save();
            AdminNotification::notify($s->user, 'export', 'Scheduled export not sent: '.$s->name, 'It wasn\'t emailed because '.$built.'.', route('admin.scheduled-exports'));

            return 'Not sent: '.$built.'.';
        }
        [$file, $csv, $n] = $built;
        Mail::raw('Your scheduled export "'.$s->name.'" ('.$s->sourceName().') is attached: '.number_format($n).' '.Str::plural('row', $n).'.'
            ."\n\n".$s->scheduleLabel().'. Change or stop it in the admin: Account → Scheduled Exports.', function ($m) use ($s, $file, $csv) {
                $m->to($s->email)->subject($s->name.' ('.now()->setTimezone(config('corral.text_hours.timezone'))->format('n/j/Y').')')->attachData($csv, $file, ['mime' => 'text/csv']);
            });
        $s->forceFill(['last_sent_at' => now(), 'last_rows' => $n])->save();
        // In Sheriff → Export Log with the person's other exports
        ExportLog::create(['user_id' => $s->user_id, 'file' => $file, 'type' => 'csv', 'bytes' => strlen($csv), 'route' => 'scheduled-export',
            'url' => 'scheduled export #'.$s->id.' emailed to '.$s->email, 'created_at' => now()]);

        return 'Emailed '.number_format($n).' '.Str::plural('row', $n).' to '.$s->email.'.';
    }
}

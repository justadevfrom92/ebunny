<?php

namespace App\Http\Controllers\Backend\Corral;

use App\Http\Controllers\Controller;
use App\Models\Phonecall;
use App\Models\SupportTicket;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * Corral → Queue Forecast (Leads): how many calls and tickets to expect each hour of a day, from the
 * average of the same weekday over the last config corral.queue_forecast.weeks weeks (Central time).
 */
class QueueForecastController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless($request->user()->isLead() || $request->user()->can('configure'), 403);
        $tz = 'America/Chicago';
        $weeks = (int) config('corral.queue_forecast.weeks');
        $day = rescue(fn () => Carbon::parse((string) $request->query('day', ''), $tz)->startOfDay(), null, false);
        $day = $request->filled('day') && $day ? $day : today($tz)->addDay();
        [$open, $close] = config('corral.queue_forecast.hours');
        // Same weekday, each of the last N weeks before the picked day
        $past = collect(range(1, $weeks))->map(fn ($w) => $day->copy()->subWeeks($w))->filter(fn ($d) => $d->lt(today($tz)));
        $calls = $tickets = array_fill($open, $close - $open, 0);
        foreach ($past as $d) {
            [$from, $to] = [$d->copy()->setTimezone('UTC'), $d->copy()->endOfDay()->setTimezone('UTC')];
            foreach (Phonecall::whereBetween('started_at', [$from, $to])->where('direction', '!=', 'outbound')->pluck('started_at') as $t) {
                $h = (int) $t->copy()->setTimezone($tz)->format('G');
                isset($calls[$h]) && $calls[$h]++;
            }
            foreach (SupportTicket::whereBetween('created_at', [$from, $to])->pluck('created_at') as $t) {
                $h = (int) $t->copy()->setTimezone($tz)->format('G');
                isset($tickets[$h]) && $tickets[$h]++;
            }
        }
        $n = max(1, $past->count());
        $rows = collect(array_keys($calls))->map(fn ($h) => ['hour' => $h, 'calls' => round($calls[$h] / $n, 1), 'tickets' => round($tickets[$h] / $n, 1)])
            ->map(fn ($r) => $r + ['total' => round($r['calls'] + $r['tickets'], 1)]);

        return view('backend.corral.queue-forecast', ['day' => $day, 'rows' => $rows, 'weeksUsed' => $past->count(), 'peak' => max(1, $rows->max('total'))]);
    }
}

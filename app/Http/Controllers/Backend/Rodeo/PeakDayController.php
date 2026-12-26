<?php

namespace App\Http\Controllers\Backend\Rodeo;

use App\Http\Controllers\Controller;
use App\Models\PeakDay;
use App\Models\WeatherNotice;
use App\Support\History;
use App\Support\PeakDays;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Rodeo → Peak Days: busy grid days. Alerts go out the afternoon before (et:peak-day-alerts), or right away with Send Now. */
class PeakDayController extends Controller
{
    public function index(): View
    {
        return view('backend.rodeo.customers.peak-days', ['items' => PeakDay::with('user')->orderByDesc('day')->paginate(10)]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'day' => ['required', 'date', 'after_or_equal:today', 'before:+60 days'],
            'start_hour' => ['required', 'integer', 'between:0,23'],
            'end_hour' => ['required', 'integer', 'between:1,24', 'gt:start_hour'],
            'zips' => ['nullable', 'string', 'max:500'],
            'note' => ['nullable', 'string', 'max:300'],
        ], ['end_hour.gt' => 'The end has to be after the start.', 'day.before' => 'Pick a day in the next 60 days.']);
        $zips = WeatherNotice::parseZips((string) ($data['zips'] ?? ''));
        if (! empty($data['zips']) && ! $zips) {
            return back()->withInput()->withErrors(['zips' => 'Enter ZIP codes (5 digits) or the first 3 digits for a whole area, or leave it blank for everyone.']);
        }
        $d = PeakDay::create(['zips' => $zips ? implode(', ', $zips) : null, 'user_id' => $request->user()->id] + collect($data)->except('zips')->all());
        History::record(['model' => 'PeakDay_model', 'group' => 'Admin Changes', 'record_id' => $d->id, 'action' => 'created', 'summary' => 'Peak day '.$d->day->format('n/j/Y').' '.$d->hours()]);

        return redirect()->route('rodeo.peak-days')->with('status', 'Peak day #'.$d->id.' added: '.number_format($d->recipients()->count()).' customers get an alert the afternoon before.');
    }

    public function send(PeakDay $peakDay): RedirectResponse
    {
        abort_if($peakDay->sent_at || $peakDay->day->lt(today()), 404);
        $n = PeakDays::send($peakDay);

        return redirect()->route('rodeo.peak-days')->with('status', 'Peak day #'.$peakDay->id.' alert sent to '.number_format($n).' customers (texts go out inside each one\'s text window).');
    }

    public function destroy(PeakDay $peakDay): RedirectResponse
    {
        abort_if((bool) $peakDay->sent_at, 404);
        $peakDay->delete();

        return redirect()->route('rodeo.peak-days')->with('status', 'Peak day #'.$peakDay->id.' removed.');
    }
}

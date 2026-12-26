<?php

namespace App\Http\Controllers\Backend\Caboose;

use App\Http\Controllers\Controller;
use App\Support\CashReport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/** Caboose → Daily Cash: one day's money in and out, and the last 14 days; anyone with Caboose can have it emailed each morning. */
class CashReportController extends Controller
{
    public function index(Request $request): View
    {
        $request->validate(['day' => ['nullable', 'date', 'before_or_equal:today']]);
        $day = $request->filled('day') ? Carbon::parse($request->query('day')) : today('America/Chicago');
        $days = collect(range(0, 13))->map(fn ($i) => CashReport::day($day->copy()->subDays($i)));

        return view('backend.caboose.cash', ['r' => $days->first(), 'days' => $days, 'day' => $day]);
    }

    public function subscribe(Request $request): RedirectResponse
    {
        $u = $request->user();
        $u->forceFill(['cash_report_email' => ! $u->cash_report_email])->save();

        return back()->with('status', $u->cash_report_email ? 'You\'ll get the daily cash report by email each morning.' : 'Daily cash emails stopped.');
    }
}

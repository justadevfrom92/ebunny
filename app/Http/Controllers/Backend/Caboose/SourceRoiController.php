<?php

namespace App\Http\Controllers\Backend\Caboose;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\MarketingChannel;
use App\Support\SourceRoi;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

/** Caboose → Source ROI: what each MSID brought in against what was spent on it, and the monthly spend entry */
class SourceRoiController extends Controller
{
    public function index(Request $request): View
    {
        $months = in_array((int) $request->query('months'), [3, 6, 12, 24], true) ? (int) $request->query('months') : 12;

        return view('backend.caboose.source-roi', ['months' => $months, 'rows' => SourceRoi::table($months), 'channels' => MarketingChannel::orderBy('msid')->get(),
            'spend' => DB::table('channel_spend')->leftJoin('users', 'users.id', '=', 'channel_spend.user_id')->select('channel_spend.*', 'users.name as by')
                ->orderByDesc('month')->orderBy('msid')->paginate(10, ['*'], 'spend')->withQueryString()]);
    }

    public function saveSpend(Request $request): RedirectResponse
    {
        $in = $request->validate(['msid' => ['required', 'exists:marketing_channels,msid'], 'month' => ['required', 'date_format:Y-m', 'before_or_equal:'.now()->format('Y-m')], 'amount' => ['required', 'numeric', 'min:0', 'max:10000000']],
            ['month.before_or_equal' => 'Spend is entered for this month or earlier.']);
        DB::table('channel_spend')->updateOrInsert(['msid' => $in['msid'], 'month' => $in['month']], ['amount' => $in['amount'], 'user_id' => $request->user()->id, 'updated_at' => now(), 'created_at' => now()]);

        return redirect()->route('caboose.source-roi')->with('status', 'Spend for MSID '.$in['msid'].' in '.Carbon::parse($in['month'].'-01')->format('F Y').' saved.');
    }

    /**
     * Early Cancels: accounts that closed within config corral.early_cancel_days of signing up, by MSID (sales channel),
     * against everyone who signed up through that MSID in the period.
     */
    public function earlyCancels(Request $request): View
    {
        $months = in_array((int) $request->query('months'), [3, 6, 12, 24], true) ? (int) $request->query('months') : 12;
        $days = (int) config('corral.early_cancel_days');
        $signups = Customer::where('created_at', '>=', today()->subMonths($months)->startOfMonth())->whereNull('merged_into_id')->get(['id', 'account', 'name', 'msid', 'status', 'created_at', 'closed_on']);
        $early = fn ($c) => $c->closed_on && $c->created_at && $c->closed_on->lte($c->created_at->copy()->startOfDay()->addDays($days));
        $channels = MarketingChannel::get()->keyBy('msid');
        $rows = $signups->groupBy(fn ($c) => SourceRoi::code($c->msid))->map(function ($g, $code) use ($early, $channels) {
            $n = $g->filter($early)->count();

            return ['msid' => $code, 'name' => $channels[$code]->name ?? ($code === 'None' ? 'No MSID' : 'MSID '.$code), 'signups' => $g->count(), 'early' => $n,
                'rate' => $g->count() ? round($n / $g->count() * 100, 1) : 0];
        })->sortByDesc('rate')->values();
        $list = $signups->filter($early)->sortByDesc('closed_on')->values();
        $reasons = Schema::hasTable('leave_reasons')
            ? DB::table('leave_reasons')->whereIn('customer_id', $list->pluck('id'))->selectRaw('reason, count(*) n')->groupBy('reason')->orderByDesc('n')->limit(5)->pluck('n', 'reason') : collect();

        return view('backend.caboose.early-cancels', ['months' => $months, 'days' => $days, 'rows' => $rows, 'reasons' => $reasons,
            'list' => new LengthAwarePaginator($list->forPage(Paginator::resolveCurrentPage(), 10)->values(), $list->count(), 10, null, ['path' => $request->url(), 'query' => $request->query()]),
            'total' => ['signups' => $signups->count(), 'early' => $list->count()]]);
    }
}

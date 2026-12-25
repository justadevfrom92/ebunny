<?php

namespace App\Http\Controllers\Backend\Caboose;

use App\Http\Controllers\Controller;
use App\Models\MarketingChannel;
use App\Support\SourceRoi;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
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
}

<?php

namespace App\Http\Controllers\Backend\Rodeo;

use App\Http\Controllers\Controller;
use App\Models\LeaveReason;
use App\Models\PromoCode;
use App\Models\WinBackOffer;
use App\Models\WinBackSend;
use App\Support\History;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Rodeo → Customers: why people leave, win-back emails, unfinished sign-ups, referrals and weather notices. */
class CustomerController extends Controller
{
    /** Leaving Reasons: counts by reason, and everyone who left */
    public function leaveReasons(Request $request): View
    {
        $count = fn ($since) => LeaveReason::when($since, fn ($q) => $q->where('created_at', '>=', $since))->selectRaw('reason, count(*) as n')->groupBy('reason')->pluck('n', 'reason');
        $reason = array_key_exists((string) $request->query('reason'), config('corral.leave_reasons')) ? $request->query('reason') : null;

        return view('backend.rodeo.customers.leave-reasons', ['d30' => $count(now()->subDays(30)), 'd90' => $count(now()->subDays(90)), 'all' => $count(null), 'reason' => $reason,
            'items' => LeaveReason::with(['customer', 'user'])->when($reason, fn ($q) => $q->where('reason', $reason))->latest('id')->paginate(10)->withQueryString()]);
    }

    /** Win-Back Emails: the offers (turned on or off) and who got them */
    public function winBack(): View
    {
        return view('backend.rodeo.customers.win-back', [
            'offers' => WinBackOffer::with('editor')->orderBy('days')->get(),
            'codes' => PromoCode::where('active', true)->orderBy('code')->get(['code', 'description']),
            'sends' => WinBackSend::with(['customer', 'contactLog'])->latest('id')->paginate(10),
        ]);
    }

    public function saveWinBack(Request $request, WinBackOffer $offer): RedirectResponse
    {
        $data = $request->validate(['offer' => ['required', 'string', 'max:500'], 'promo_code' => ['nullable', Rule::exists('promo_codes', 'code')]]);
        $offer->update($data + ['active' => $request->boolean('active'), 'updated_by' => $request->user()->id]);
        History::record(['model' => 'WinBackOffer_model', 'group' => 'Admin Changes', 'record_id' => $offer->id, 'action' => 'updated',
            'summary' => 'Win-back email ('.$offer->days.' days) '.($offer->active ? 'on' : 'off').': '.$offer->offer]);

        return back()->with('status', 'Win-back email ('.$offer->days.' days after leaving) saved'.($offer->active ? ' and on.' : '. It\'s off.'));
    }
}

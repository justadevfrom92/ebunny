<?php

namespace App\Http\Controllers\Backend\Rodeo;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\LeaveReason;
use App\Models\PromoCode;
use App\Models\RewardRule;
use App\Models\Signup;
use App\Models\StarEntry;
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

    /** Unfinished Sign-Ups: people who started on the website and stopped, and whether the follow-up email brought them back */
    public function signups(Request $request): View
    {
        $since = now()->subDays(30);
        $base = Signup::where('created_at', '>=', $since);

        return view('backend.rodeo.customers.signups', [
            'stats' => ['started' => (clone $base)->count(), 'followed' => (clone $base)->whereNotNull('followed_up_at')->count(),
                'back' => (clone $base)->whereNotNull('followed_up_at')->whereNotNull('customer_id')->count()],
            'items' => Signup::with('customer')->latest('id')->paginate(10),
        ]);
    }

    /** Referrals: who referred whom, the stars it earned, and the top referrers */
    public function referrals(): View
    {
        $friends = Customer::whereNotNull('referred_by')->where('referred_by', '!=', '');
        $active = config('corral.referral_active_status');
        $top = Customer::whereNotNull('referral_code')->whereIn('referral_code', (clone $friends)->select('referred_by'))
            ->withCount(['referredFriends as friends', 'referredFriends as active_friends' => fn ($q) => $q->where('status', $active)])
            ->orderByDesc('friends')->orderByDesc('active_friends')->limit(10)->get();

        return view('backend.rodeo.customers.referrals', [
            'stats' => ['friends' => (clone $friends)->count(), 'active' => (clone $friends)->where('status', $active)->count(),
                'stars' => (int) StarEntry::where('reason', 'like', (RewardRule::stars('referral')?->label ?? 'Referral').' %')->sum('stars')],
            'top' => $top,
            'items' => (clone $friends)->with('referrer')->latest('created_at')->latest('id')->paginate(10),
            'rule' => RewardRule::stars('referral'),
        ]);
    }
}

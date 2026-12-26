<?php

namespace App\Http\Controllers\Backend\Rodeo;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\LeaveReason;
use App\Models\PromoCode;
use App\Models\ReferralPayout;
use App\Models\RewardRule;
use App\Models\Signup;
use App\Models\StarEntry;
use App\Models\WeatherNotice;
use App\Models\WinBackOffer;
use App\Models\WinBackSend;
use App\Services\AccountActions;
use App\Support\CustomerText;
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
        $data = $request->validate(['offer' => ['required', 'string', 'max:500'], 'offer_es' => ['nullable', 'string', 'max:500'], 'promo_code' => ['nullable', Rule::exists('promo_codes', 'code')]]);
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
            ->withCount(['referralPayouts as credited'])->orderByDesc('friends')->orderByDesc('active_friends')->limit(10)->get();

        return view('backend.rodeo.customers.referrals', [
            'stats' => ['friends' => (clone $friends)->count(), 'active' => (clone $friends)->where('status', $active)->count(),
                'stars' => (int) StarEntry::where('reason', 'like', (RewardRule::stars('referral')?->label ?? 'Referral').' %')->sum('stars'),
                'credits' => 2 * (float) ReferralPayout::sum('amount')],
            'top' => $top,
            'items' => (clone $friends)->with('referrer')->latest('created_at')->latest('id')->paginate(10),
            'payouts' => ReferralPayout::pluck('created_at', 'friend_id'),
            'rule' => RewardRule::stars('referral'),
        ]);
    }

    /** Weather Notices: write one, see how many customers it reaches, send it */
    public function weather(Request $request): View
    {
        $kind = array_key_exists((string) $request->query('kind'), config('corral.weather_notices')) ? $request->query('kind') : 'heat';
        $zips = WeatherNotice::parseZips((string) $request->query('zips', ''));

        return view('backend.rodeo.customers.weather', ['kind' => $kind, 'zips' => implode(', ', $zips),
            'reach' => $zips ? WeatherNotice::recipients($zips)->count() : null,
            'items' => WeatherNotice::with('user')->latest('id')->paginate(10)]);
    }

    public function sendWeather(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(array_keys(config('corral.weather_notices')))],
            'zips' => ['required', 'string', 'max:2000'],
            'channel' => ['required', Rule::in(['SMS', 'Email', 'Both'])],
            'subject' => ['nullable', 'required_unless:channel,SMS', 'string', 'max:150'],
            'message' => ['required', 'string', 'max:640'],
            'subject_es' => ['nullable', 'string', 'max:150'],
            'message_es' => ['nullable', 'string', 'max:640'],
        ]);
        $zips = WeatherNotice::parseZips($data['zips']);
        if (! $zips) {
            return back()->withInput()->withErrors(['zips' => 'Enter ZIP codes (5 digits) or the first 3 digits for a whole area.']);
        }
        $n = ['customers' => 0, 'texts' => 0, 'emails' => 0];
        WeatherNotice::recipients($zips)->chunkById(200, function ($customers) use ($data, &$n) {
            foreach ($customers as $c) {
                $a = new AccountActions($c, null, 'System');
                $n['customers']++;
                $es = CustomerText::lang($c) === 'es' && ! empty($data['message_es']);
                $message = $es ? $data['message_es'] : $data['message'];
                $subject = $es && ! empty($data['subject_es']) ? $data['subject_es'] : ($data['subject'] ?? '');
                if ($data['channel'] !== 'Email' && $c->phone) {
                    $a->alert('SMS', 'Weather notice', $message);   // routine: inside their text window
                    $n['texts']++;
                }
                if ($data['channel'] !== 'SMS' && $c->email) {
                    $a->alert('Email', 'Weather notice: '.$subject, $message);
                    $n['emails']++;
                }
            }
        });
        $notice = WeatherNotice::create(['kind' => $data['kind'], 'zips' => implode(', ', $zips), 'channel' => $data['channel'], 'subject' => $data['subject'] ?? null,
            'message' => $data['message'], 'subject_es' => $data['subject_es'] ?? null, 'message_es' => $data['message_es'] ?? null, 'user_id' => $request->user()->id] + $n);
        History::record(['model' => 'WeatherNotice_model', 'group' => 'Admin Changes', 'record_id' => $notice->id, 'action' => 'created',
            'summary' => 'Weather notice ('.$notice->kindLabel().') sent to '.$n['customers'].' customers in '.$notice->zips]);

        return redirect()->route('rodeo.weather')->with('status', 'Weather notice sent to '.number_format($n['customers']).' customers: '.number_format($n['texts']).' texts, '.number_format($n['emails']).' emails.');
    }
}

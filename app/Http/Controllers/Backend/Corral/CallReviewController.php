<?php

namespace App\Http\Controllers\Backend\Corral;

use App\Http\Controllers\Controller;
use App\Models\AdminNotification;
use App\Models\CallReview;
use App\Models\Phonecall;
use App\Models\User;
use App\Support\WeeklyKpis;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Call quality reviews: Leads score a call on its page (config corral.call_review); Corral → Call Reviews lists them and each person's average */
class CallReviewController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless($request->user()->isLead() || $request->user()->can('configure'), 403);
        $f = $request->validate(['staff' => ['nullable', 'integer'], 'days' => ['nullable', 'in:30,90,365']]);
        $since = now()->subDays((int) ($f['days'] ?? 90));
        $q = CallReview::with(['call.customer', 'user', 'reviewer'])->where('created_at', '>=', $since)->when($f['staff'] ?? null, fn ($q, $s) => $q->where('user_id', $s));
        $people = CallReview::where('created_at', '>=', $since)->whereNotNull('user_id')->selectRaw('user_id, count(*) n, avg(percent) avg, min(percent) low')->groupBy('user_id')->get()
            ->map(fn ($r) => ['user' => User::find($r->user_id), 'n' => (int) $r->n, 'avg' => round((float) $r->avg, 1), 'low' => (float) $r->low])->sortBy('avg')->values();
        // Which items are missed most: average score per item
        $all = (clone $q)->get(['scores']);
        $items = collect(config('corral.call_review'))->map(fn ($label, $k) => ['label' => $label, 'pct' => $all->isEmpty() ? null : round($all->avg(fn ($r) => $r->scores[$k] ?? 0) / 2 * 100)]);
        $toReview = Phonecall::with(['customer', 'user'])->whereNotNull('transcript')->whereNotNull('user_id')->where('started_at', '>=', now()->subDays(14))
            ->whereNotIn('id', CallReview::select('phonecall_id'))->latest('started_at')->limit(5)->get();

        return view('backend.corral.call-reviews', ['reviews' => $q->latest()->paginate(10)->withQueryString(), 'people' => $people, 'items' => $items, 'toReview' => $toReview, 'f' => $f,
            'staff' => User::whereIn('id', CallReview::select('user_id'))->orderBy('name')->get(['id', 'name'])]);
    }

    public function store(Request $request, Phonecall $call): RedirectResponse
    {
        abort_unless($request->user()->isLead(), 403);
        abort_if($call->user_id === $request->user()->id, 403, 'Someone else reviews your own calls.');
        $rules = ['comment' => ['nullable', 'string', 'max:2000']];
        foreach (array_keys(config('corral.call_review')) as $k) {
            $rules['scores.'.$k] = ['required', 'integer', 'between:0,2'];
        }
        $in = $request->validate($rules, ['scores.*.required' => 'Score every item.']);
        $scores = array_map('intval', $in['scores']);
        DB::transaction(function () use ($call, $scores, $in, $request) {
            CallReview::updateOrCreate(['phonecall_id' => $call->id], ['user_id' => $call->user_id, 'reviewer_id' => $request->user()->id, 'scores' => $scores,
                'percent' => CallReview::percentOf($scores), 'comment' => $in['comment'] ?? null]);
        });
        if ($call->user && $call->user_id !== $request->user()->id) {
            AdminNotification::notify(collect([$call->user]), 'call_review', 'Your call was reviewed: '.CallReview::percentOf($scores).'%', $request->user()->name.' scored your call of '.$call->started_at->format('n/j/Y'), route('corral.calls.transcript', $call));
        }

        return redirect()->to(route('corral.calls.transcript', $call).'#review')->with('status', 'Review saved: '.CallReview::percentOf($scores).'%.');
    }

    /** Corral → Weekly KPIs (Leads) */
    public function kpis(Request $request): View
    {
        abort_unless($request->user()->isLead() || $request->user()->can('configure'), 403);
        $weeks = collect(range(0, 11))->map(fn ($i) => now()->startOfWeek()->subWeeks($i));
        $start = $request->filled('week') ? $weeks->first(fn ($w) => $w->toDateString() === $request->query('week')) : null;
        $start ??= now()->startOfWeek()->subWeek();

        return view('backend.corral.kpis', ['weeks' => $weeks, 'start' => $start, 'now' => WeeklyKpis::week($start), 'before' => WeeklyKpis::week($start->copy()->subWeek())]);
    }
}

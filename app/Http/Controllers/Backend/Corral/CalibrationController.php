<?php

namespace App\Http\Controllers\Backend\Corral;

use App\Http\Controllers\Controller;
use App\Models\AdminNotification;
use App\Models\CallCalibration;
use App\Models\CallReview;
use App\Models\Phonecall;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Corral → Scoring Checks (Leads): several Leads score the same call on their own, then see where they scored it
 * differently, so call reviews are scored the same way whoever does them. Scores here don't count toward the
 * staff member's call review average.
 */
class CalibrationController extends Controller
{
    private function lead(Request $request): void
    {
        abort_unless($request->user()->isLead() || $request->user()->can('configure'), 403);
    }

    public function index(Request $request): View
    {
        $this->lead($request);
        $calls = Phonecall::with(['customer', 'user'])->whereNotNull('transcript')->whereNotNull('user_id')->where('started_at', '>=', now()->subDays(30))
            ->whereNotIn('id', CallCalibration::select('phonecall_id'))->latest('started_at')->limit(5)->get();

        return view('backend.corral.calibrations', ['rows' => CallCalibration::with(['call.user', 'creator'])->withCount('scores')->latest('id')->paginate(10), 'calls' => $calls]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->lead($request);
        $d = $request->validate(['phonecall_id' => ['required', 'integer', 'exists:phonecalls,id'], 'note' => ['nullable', 'string', 'max:500']]);
        $call = Phonecall::findOrFail($d['phonecall_id']);
        abort_if(! $call->transcript, 422, 'Pick a call with a transcript.');
        $c = CallCalibration::create($d + ['created_by' => $request->user()->id]);
        $leads = User::where('active', true)->get()->filter(fn ($u) => $u->isLead() && $u->id !== $request->user()->id && $u->id !== $call->user_id);
        AdminNotification::notify($leads, 'call_review', 'Scoring check: please score call #'.$call->id, $request->user()->name.' started a scoring check.', route('corral.calibrations.show', $c));

        return redirect()->route('corral.calibrations.show', $c)->with('status', 'Scoring check #'.$c->id.' started. The other Leads were asked to score it.');
    }

    public function show(Request $request, CallCalibration $calibration): View
    {
        $this->lead($request);
        $calibration->load(['call.user', 'call.customer', 'scores.reviewer', 'creator']);
        $mine = $calibration->scores->firstWhere('reviewer_id', $request->user()->id);
        // Leads see the others' scores only after scoring it themselves (or once it's closed), so nobody is swayed
        $reveal = $mine || $calibration->status === 'closed';

        return view('backend.corral.calibration', ['c' => $calibration, 'mine' => $mine, 'reveal' => $reveal, 'compare' => $reveal ? $calibration->compare() : []]);
    }

    public function score(Request $request, CallCalibration $calibration): RedirectResponse
    {
        $this->lead($request);
        abort_unless($calibration->status === 'open', 422, 'This scoring check is closed.');
        abort_if($calibration->call?->user_id === $request->user()->id, 403, 'Someone else scores your own calls.');
        $rules = ['comment' => ['nullable', 'string', 'max:1000']];
        foreach (array_keys(config('corral.call_review')) as $k) {
            $rules['scores.'.$k] = ['required', 'integer', 'between:0,2'];
        }
        $in = $request->validate($rules, ['scores.*.required' => 'Score every item.']);
        $scores = array_map('intval', $in['scores']);
        $calibration->scores()->updateOrCreate(['reviewer_id' => $request->user()->id], ['scores' => $scores, 'percent' => CallReview::percentOf($scores), 'comment' => $in['comment'] ?? null]);

        return back()->with('status', 'Your scores are saved: '.CallReview::percentOf($scores).'%.');
    }

    public function close(Request $request, CallCalibration $calibration): RedirectResponse
    {
        $this->lead($request);
        $d = $request->validate(['note' => ['nullable', 'string', 'max:500']]);
        $calibration->update(['status' => 'closed', 'note' => $d['note'] ?? $calibration->note]);

        return back()->with('status', 'Scoring check #'.$calibration->id.' closed.');
    }
}

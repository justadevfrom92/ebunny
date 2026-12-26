<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Models\AdminNotification;
use App\Models\ShiftSwap;
use App\Models\StaffShift;
use App\Models\TimeOffRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Account → Schedule: the week's shifts for everyone. Leads add and remove shifts. Anyone can ask a coworker to take
 * one of their shifts; the coworker accepts, then a Lead approves and the shift moves to them.
 */
class ScheduleController extends Controller
{
    private function leads()
    {
        return User::where('active', true)->get()->filter(fn ($u) => $u->isLead());
    }

    public function index(Request $request): View
    {
        $me = $request->user();
        $start = Carbon::parse($request->query('week', today('America/Chicago')->toDateString()))->startOfWeek();
        $days = collect(range(0, 6))->map(fn ($i) => $start->copy()->addDays($i));
        $shifts = StaffShift::with('user')->whereBetween('day', [$start->toDateString(), $start->copy()->addDays(6)->toDateString()])->orderBy('start_time')->get();
        $people = $shifts->pluck('user')->filter()->unique('id')->sortBy('name')->values();
        $off = TimeOffRequest::with('user')->where('status', 'approved')->whereDate('starts_on', '<=', $start->copy()->addDays(6)->toDateString())->whereDate('ends_on', '>=', $start->toDateString())->get();
        $people = $people->merge($off->pluck('user')->filter())->unique('id')->sortBy('name')->values();
        $swaps = ShiftSwap::with(['shift', 'from', 'to'])->whereIn('status', ['asked', 'accepted'])->whereHas('shift', fn ($q) => $q->whereDate('day', '>=', today()->toDateString()))->latest('id')->get();

        return view('backend.account.schedule', ['me' => $me, 'start' => $start, 'days' => $days, 'people' => $people,
            'grid' => $shifts->groupBy(fn ($s) => $s->user_id.'|'.$s->day->toDateString()),
            'mine' => StaffShift::where('user_id', $me->id)->whereDate('day', '>=', today()->toDateString())->orderBy('day')->orderBy('start_time')->limit(14)->with('swaps')->get(),
            'askedOfMe' => $swaps->where('to_user_id', $me->id)->where('status', 'asked'),
            'myAsks' => $swaps->where('from_user_id', $me->id),
            'toApprove' => $me->isLead() ? $swaps->where('status', 'accepted') : collect(),
            'coworkers' => User::where('active', true)->where('id', '!=', $me->id)->orderBy('name')->get(['id', 'name']),
            'everyone' => $me->isLead() ? User::where('active', true)->orderBy('name')->get(['id', 'name']) : collect(),
            'timeOff' => TimeOffRequest::where('status', 'approved')->whereDate('starts_on', '<=', $start->copy()->addDays(6)->toDateString())->whereDate('ends_on', '>=', $start->toDateString())->get(),
            'myTimeOff' => TimeOffRequest::with('decider')->where('user_id', $me->id)->whereDate('ends_on', '>=', today()->subDays(30)->toDateString())->orderByDesc('starts_on')->limit(10)->get(),
            'timeOffToApprove' => $me->isLead() ? TimeOffRequest::with('user')->where('status', 'asked')->where('user_id', '!=', $me->id)->orderBy('starts_on')->get() : collect(),
            'recent' => ShiftSwap::with(['shift', 'from', 'to', 'decider'])->whereIn('status', ['approved', 'declined', 'cancelled'])->latest('updated_at')->limit(10)->get()]);
    }

    /** Lead: add a shift */
    public function store(Request $request): RedirectResponse
    {
        abort_unless($request->user()->isLead(), 403);
        $data = $request->validate([
            'user_id' => ['required', Rule::exists('users', 'id')->where('active', true)],
            'day' => ['required', 'date'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'after:start_time'],
            'note' => ['nullable', 'string', 'max:200'],
        ], ['end_time.after' => 'The shift has to end after it starts.']);
        if (StaffShift::where('user_id', $data['user_id'])->whereDate('day', $data['day'])->where('start_time', '<', $data['end_time'])->where('end_time', '>', $data['start_time'])->exists()) {
            return back()->withInput()->withErrors(['start_time' => 'That overlaps a shift they already have that day.']);
        }
        $s = StaffShift::create($data + ['created_by' => $request->user()->id]);

        return redirect()->route('admin.schedule', ['week' => $s->day->toDateString()])->with('status', 'Shift added: '.$s->user->name.', '.$s->day->format('D n/j').' '.$s->hours().'.');
    }

    /** Lead: remove a shift */
    public function destroy(Request $request, StaffShift $shift): RedirectResponse
    {
        abort_unless($request->user()->isLead(), 403);
        $shift->delete();

        return back()->with('status', 'Shift removed.');
    }

    /** Ask a coworker to take one of your shifts */
    public function ask(Request $request, StaffShift $shift): RedirectResponse
    {
        abort_unless($shift->user_id === $request->user()->id && $shift->day->gte(today()), 403);
        abort_if($shift->swaps()->whereIn('status', ['asked', 'accepted'])->exists(), 422, 'You already asked someone to take this shift.');
        $data = $request->validate(['to_user_id' => ['required', Rule::exists('users', 'id')->where('active', true), Rule::notIn([$request->user()->id])], 'note' => ['nullable', 'string', 'max:300']],
            ['to_user_id.required' => 'Pick who you\'re asking.']);
        $swap = ShiftSwap::create(['staff_shift_id' => $shift->id, 'from_user_id' => $request->user()->id] + $data);
        AdminNotification::notify($swap->to, 'shift_swap', $request->user()->name.' asked you to take a shift', $shift->day->format('l n/j').' '.$shift->hours().($swap->note ? ' · “'.$swap->note.'”' : ''), route('admin.schedule'));

        return back()->with('status', 'Asked '.$swap->to->name.' to take your '.$shift->day->format('D n/j').' shift. Once they accept, a Lead approves it.');
    }

    /** The coworker answers: accept (then a Lead approves) or decline */
    public function answer(Request $request, ShiftSwap $swap): RedirectResponse
    {
        abort_unless($swap->to_user_id === $request->user()->id && $swap->status === 'asked', 403);
        $yes = $request->input('answer') === 'accept';
        $swap->update($yes ? ['status' => 'accepted', 'accepted_at' => now()] : ['status' => 'declined', 'decided_at' => now()]);
        AdminNotification::notify($swap->from, 'shift_swap', $swap->to->name.($yes ? ' will take your shift' : ' can\'t take your shift'), $swap->shift->day->format('l n/j').' '.$swap->shift->hours().($yes ? ' · waiting on a Lead to approve' : ''), route('admin.schedule'));
        if ($yes) {
            AdminNotification::notify($this->leads()->reject(fn ($l) => in_array($l->id, [$swap->from_user_id, $swap->to_user_id], true)), 'shift_swap', 'Shift swap to approve',
                $swap->from->name.' → '.$swap->to->name.' · '.$swap->shift->day->format('D n/j').' '.$swap->shift->hours(), route('admin.schedule'));
        }

        return back()->with('status', $yes ? 'Accepted: a Lead will approve it.' : 'Declined.');
    }

    /** Lead: approve (the shift moves) or deny an accepted swap */
    public function decide(Request $request, ShiftSwap $swap): RedirectResponse
    {
        abort_unless($request->user()->isLead() && $swap->status === 'accepted', 403);
        $yes = $request->input('decision') === 'approve';
        DB::transaction(function () use ($swap, $yes, $request) {
            $swap->update(['status' => $yes ? 'approved' : 'declined', 'decided_by' => $request->user()->id, 'decided_at' => now()]);
            if ($yes) {
                $swap->shift->update(['user_id' => $swap->to_user_id]);
            }
        });
        AdminNotification::notify(collect([$swap->from, $swap->to]), 'shift_swap', 'Shift swap '.($yes ? 'approved' : 'not approved'),
            $swap->shift->day->format('l n/j').' '.$swap->shift->hours().': '.($yes ? $swap->to->name.' works it.' : $swap->from->name.' keeps it.'), route('admin.schedule'));

        return back()->with('status', $yes ? 'Approved: '.$swap->to->name.' now has the '.$swap->shift->day->format('D n/j').' shift.' : 'Not approved: '.$swap->from->name.' keeps the shift.');
    }

    /** Take back your ask before it's approved */
    public function cancel(Request $request, ShiftSwap $swap): RedirectResponse
    {
        abort_unless($swap->from_user_id === $request->user()->id && in_array($swap->status, ['asked', 'accepted'], true), 403);
        $swap->update(['status' => 'cancelled']);

        return back()->with('status', 'Ask cancelled.');
    }

    // ---------- Time off ----------

    public function askTimeOff(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'starts_on' => ['required', 'date', 'after_or_equal:today'],
            'ends_on' => ['required', 'date', 'after_or_equal:starts_on', 'before:+1 year'],
            'reason' => ['required', Rule::in(array_keys(config('corral.time_off_reasons')))],
            'note' => ['nullable', 'string', 'max:300'],
        ], ['ends_on.after_or_equal' => 'The last day can\'t be before the first.']);
        $me = $request->user();
        if (TimeOffRequest::where('user_id', $me->id)->whereIn('status', ['asked', 'approved'])->whereDate('starts_on', '<=', $data['ends_on'])->whereDate('ends_on', '>=', $data['starts_on'])->exists()) {
            return back()->withInput()->withErrors(['starts_on' => 'You already asked for time off on some of those days.']);
        }
        $t = TimeOffRequest::create($data + ['user_id' => $me->id]);
        AdminNotification::notify($this->leads()->reject(fn ($l) => $l->is($me)), 'time_off', $me->name.' asked for time off',
            $t->range().' ('.config('corral.time_off_reasons')[$t->reason].')'.($t->note ? ' · “'.$t->note.'”' : ''), route('admin.schedule').'#time-off');

        return redirect()->to(route('admin.schedule').'#time-off')->with('status', 'Time off asked for '.$t->range().'. A Lead approves it.');
    }

    public function decideTimeOff(Request $request, TimeOffRequest $request_): RedirectResponse
    {
        $t = $request_;
        abort_unless($request->user()->isLead() && $t->status === 'asked' && $t->user_id !== $request->user()->id, 403);
        $data = $request->validate(['decision' => ['required', 'in:approve,deny'], 'decision_note' => ['nullable', 'string', 'max:300']]);
        $yes = $data['decision'] === 'approve';
        $t->update(['status' => $yes ? 'approved' : 'denied', 'decided_by' => $request->user()->id, 'decided_at' => now(), 'decision_note' => $data['decision_note'] ?? null]);
        AdminNotification::notify($t->user, 'time_off', 'Time off '.($yes ? 'approved' : 'not approved'), $t->range().($t->decision_note ? ' · '.$t->decision_note : ''), route('admin.schedule').'#time-off');
        // Their shifts on those days: a Lead may want to cover them
        $shifts = StaffShift::where('user_id', $t->user_id)->whereBetween('day', [$t->starts_on->toDateString(), $t->ends_on->toDateString()])->count();

        return back()->with('status', ($yes ? 'Approved' : 'Not approved').': '.$t->user->name.', '.$t->range().'.'.($yes && $shifts ? ' They have '.$shifts.' '.str('shift')->plural($shifts).' on those days to cover.' : ''));
    }

    public function cancelTimeOff(Request $request, TimeOffRequest $request_): RedirectResponse
    {
        abort_unless($request_->user_id === $request->user()->id && in_array($request_->status, ['asked', 'approved'], true) && $request_->ends_on->gte(today()), 403);
        $request_->update(['status' => 'cancelled']);

        return back()->with('status', 'Time off cancelled.');
    }
}

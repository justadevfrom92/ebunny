@extends('backend.layouts.app')

@section('crumb', 'Schedule')

{{-- The week's shifts; ask a coworker to take a shift (they accept, a Lead approves); Leads add and remove shifts --}}
@section('content')
    @include('backend.partials.page-head', ['title' => 'Schedule', 'sub' => 'Shifts for the week, in Central time. To swap a shift, ask a coworker below; once they accept, a Lead approves it and the shift moves to them.'])

    <div class="panel"><div class="panel-head"><h2>Week of {{ $start->format('M j, Y') }}</h2>
        <span class="actions"><a class="btn sm ghost" href="{{ route('admin.schedule', ['week' => $start->copy()->subWeek()->toDateString()]) }}">‹ Week Before</a>
            <a class="btn sm ghost" href="{{ route('admin.schedule') }}">This Week</a>
            <a class="btn sm ghost" href="{{ route('admin.schedule', ['week' => $start->copy()->addWeek()->toDateString()]) }}">Next Week ›</a></span></div>
        <div class="table-wrap"><table class="schedule-grid">
            <thead><tr><th>Staff</th>@foreach ($days as $d)<th @class(['today' => $d->isSameDay(today('America/Chicago'))])>{{ $d->format('D n/j') }}</th>@endforeach</tr></thead>
            <tbody>@forelse ($people as $p)
                <tr @class(['me' => $p->id === $me->id])><td class="nowrap"><b>{{ $p->name }}</b></td>
                    @foreach ($days as $d)
                        <td>@foreach ($grid->get($p->id.'|'.$d->toDateString(), collect()) as $s)<div class="shift">{{ $s->hours() }}@if ($s->note)<div class="help">{{ $s->note }}</div>@endif
                            @if ($me->isLead())<form method="post" action="{{ route('admin.schedule.destroy', $s) }}" data-confirm="Remove {{ $p->name }}'s {{ $d->format('D n/j') }} shift?">@csrf @method('delete')<button class="link-btn" aria-label="Remove shift">Remove</button></form>@endif</div>@endforeach</td>
                    @endforeach</tr>
            @empty <tr><td colspan="8" class="empty">No shifts this week.</td></tr> @endforelse</tbody>
        </table></div>
    </div>

    @if ($askedOfMe->isNotEmpty() || $toApprove->isNotEmpty())
    <div class="panel"><div class="panel-head"><h2>Waiting on You</h2></div><div class="table-wrap"><table>
        <thead><tr><th>Swap #</th><th>Shift</th><th>From</th><th>To</th><th>Note</th><th></th></tr></thead>
        <tbody>
            @foreach ($askedOfMe as $w)
                <tr><td class="nowrap"><b>#{{ $w->id }}</b></td><td class="nowrap">{{ $w->shift->day->format('D n/j') }} {{ $w->shift->hours() }}</td><td>{{ $w->from->name }}</td><td>You</td><td class="wrap">{{ $w->note ?? '—' }}</td>
                    <td class="actions"><form method="post" action="{{ route('admin.schedule.answer', $w) }}" class="form-row" style="gap:6px">@csrf<button class="btn sm cyan" name="answer" value="accept">I'll Take It</button><button class="btn sm ghost" name="answer" value="decline">Can't</button></form></td></tr>
            @endforeach
            @foreach ($toApprove as $w)
                <tr><td class="nowrap"><b>#{{ $w->id }}</b></td><td class="nowrap">{{ $w->shift->day->format('D n/j') }} {{ $w->shift->hours() }}</td><td>{{ $w->from->name }}</td><td>{{ $w->to->name }} <span class="help">accepted</span></td><td class="wrap">{{ $w->note ?? '—' }}</td>
                    <td class="actions"><form method="post" action="{{ route('admin.schedule.decide', $w) }}" class="form-row" style="gap:6px">@csrf<button class="btn sm cyan" name="decision" value="approve">Approve</button><button class="btn sm ghost" name="decision" value="deny">Don't Approve</button></form></td></tr>
            @endforeach
        </tbody>
    </table></div></div>
    @endif

    <div class="panel"><div class="panel-head"><h2>My Upcoming Shifts</h2><span class="muted">{{ $mine->count() }}</span></div><div class="table-wrap"><table>
        <thead><tr><th>Shift #</th><th>Day</th><th>Hours</th><th>Swap</th></tr></thead>
        <tbody>@forelse ($mine as $s)
            @php $open = $myAsks->firstWhere('staff_shift_id', $s->id); @endphp
            <tr><td class="nowrap"><b>#{{ $s->id }}</b></td><td class="nowrap">{{ $s->day->format('D n/j/Y') }}</td><td class="nowrap">{{ $s->hours() }}</td>
                <td>@if ($open)
                        @include('backend.partials.pill', ['text' => \App\Models\ShiftSwap::STATUSES[$open->status][0].' ('.$open->to->name.')', 'tone' => 'warn'])
                        <form method="post" action="{{ route('admin.schedule.cancel', $open) }}" style="display:inline">@csrf<button class="btn sm ghost">Cancel Ask</button></form>
                    @else
                        <form method="post" action="{{ route('admin.schedule.ask', $s) }}" class="form-row">@csrf
                            <select name="to_user_id" aria-label="Ask who takes your {{ $s->day->format('D n/j') }} shift" required><option value="">Ask a coworker…</option>@foreach ($coworkers as $u)<option value="{{ $u->id }}">{{ $u->name }}</option>@endforeach</select>
                            <input name="note" maxlength="300" placeholder="Note (optional)" aria-label="Note for the swap">
                            <button class="btn sm">Ask</button></form>
                    @endif</td></tr>
        @empty <tr><td colspan="4" class="empty">No upcoming shifts.</td></tr> @endforelse</tbody>
    </table></div></div>

    @if ($me->isLead())
    <form method="post" action="{{ route('admin.schedule.store') }}" class="panel">@csrf
        <div class="panel-head"><h2>Add a Shift</h2></div>
        <div class="panel-body form-stack">
            <div class="field"><label for="sh-user">Staff</label><select id="sh-user" name="user_id" required><option value="">Pick someone…</option>@foreach ($everyone as $u)<option value="{{ $u->id }}" @selected((int) old('user_id') === $u->id)>{{ $u->name }}</option>@endforeach</select></div>
            <div class="field"><label for="sh-day">Day</label><input id="sh-day" name="day" type="date" required value="{{ old('day', $start->copy()->max(today('America/Chicago'))->toDateString()) }}"></div>
            <div class="field"><label for="sh-start">Starts</label><input id="sh-start" name="start_time" type="time" required value="{{ old('start_time', '08:00') }}">@error('start_time')<div class="help" style="color:var(--red)">{{ $message }}</div>@enderror</div>
            <div class="field"><label for="sh-end">Ends</label><input id="sh-end" name="end_time" type="time" required value="{{ old('end_time', '16:30') }}">@error('end_time')<div class="help" style="color:var(--red)">{{ $message }}</div>@enderror</div>
            <div class="field"><label for="sh-note">Note</label><input id="sh-note" name="note" maxlength="200" value="{{ old('note') }}" placeholder="Optional, e.g. Phones only"></div>
            <button class="btn cyan">Add Shift</button>
        </div>
    </form>
    @endif

    <div class="panel"><div class="panel-head"><h2>Recent Swaps</h2></div><div class="table-wrap"><table>
        <thead><tr><th>Swap #</th><th>Shift</th><th>From</th><th>To</th><th>Result</th><th>By</th></tr></thead>
        <tbody>@forelse ($recent as $w)
            <tr><td class="nowrap"><b>#{{ $w->id }}</b></td><td class="nowrap">{{ $w->shift?->day->format('D n/j') }} {{ $w->shift?->hours() }}</td><td>{{ $w->from->name }}</td><td>{{ $w->to->name }}</td>
                <td>@include('backend.partials.pill', ['text' => \App\Models\ShiftSwap::STATUSES[$w->status][0], 'tone' => \App\Models\ShiftSwap::STATUSES[$w->status][1]])</td><td class="nowrap">{{ $w->decider?->name ?? ($w->status === 'cancelled' ? $w->from->name : $w->to->name) }}</td></tr>
        @empty <tr><td colspan="6" class="empty">None yet.</td></tr> @endforelse</tbody>
    </table></div></div>
@endsection

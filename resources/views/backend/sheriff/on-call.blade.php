@extends('backend.layouts.app')

@section('crumb', 'On-Call')

{{-- Who gets system alerts after hours --}}
@section('content')
    @include('backend.partials.page-head', ['title' => 'On-Call', 'sub' => 'System alerts (failed backup, an API failing, missed jobs, health checks) go to everyone with Sheriff. Outside business hours ('.implode('–', array_map(fn ($h) => \Illuminate\Support\Carbon::createFromTime($h)->format('ga'), config('admin.on_call.hours', [8, 18]))).' weekdays, Central, not on holidays) the person on call also gets an email and a notification right away.'])
    @if ($errors->any())<div class="alert bad" role="alert">{{ $errors->first() }}</div>@endif

    <div class="grid-2 stat-row">
        <div class="stat"><span>On Call Today</span><strong>{{ $now?->name ?? 'Nobody' }}</strong></div>
        <div class="stat"><span>Right Now</span><strong>{{ $afterHours ? 'After hours' : 'Business hours' }}</strong></div>
    </div>

    @can('configure')
    <div class="panel"><div class="panel-head"><h2>Add On-Call Dates</h2></div><div class="panel-body">
        <form method="post" action="{{ route('sheriff.on-call.store') }}" class="landing-form">@csrf
            <div class="field"><label for="oc-user">Who</label><select id="oc-user" name="user_id" required>@foreach ($staff as $u)<option value="{{ $u->id }}" @selected((int) old('user_id') === $u->id)>{{ $u->name }}</option>@endforeach</select></div>
            <div class="field"><label for="oc-start">From</label><input id="oc-start" type="date" name="starts_on" required value="{{ old('starts_on', today()->startOfWeek()->toDateString()) }}"></div>
            <div class="field"><label for="oc-end">Through</label><input id="oc-end" type="date" name="ends_on" required value="{{ old('ends_on', today()->endOfWeek()->toDateString()) }}"></div>
            <div class="field"><label for="oc-note">Note (optional)</label><input id="oc-note" name="note" maxlength="200" value="{{ old('note') }}"></div>
            <div class="field"><label>&nbsp;</label><button class="btn">Save</button></div>
        </form>
    </div></div>
    @endcan

    <div class="panel"><div class="panel-head"><h2>Schedule</h2></div><div class="table-wrap"><table>
        <thead><tr><th>On-Call #</th><th>From</th><th>Through</th><th>Who</th><th>Note</th><th></th></tr></thead>
        <tbody>@forelse ($shifts as $s)
            <tr @class(['row-hi' => $s->starts_on->lte(today()) && $s->ends_on->gte(today())])><td class="nowrap"><b>#{{ $s->id }}</b></td><td class="nowrap">{{ $s->starts_on->format('D n/j/Y') }}</td><td class="nowrap">{{ $s->ends_on->format('D n/j/Y') }}</td>
                <td><b>{{ $s->user?->name }}</b><div class="help">{{ $s->user?->email }}</div></td><td class="wrap">{{ $s->note ?? '—' }}</td>
                <td>@can('configure')<form method="post" action="{{ route('sheriff.on-call.destroy', $s) }}" data-confirm="Remove on-call #{{ $s->id }}?">@csrf @method('delete')<button class="btn sm ghost">Remove</button></form>@endcan</td></tr>
        @empty<tr><td colspan="6" class="empty">Nobody scheduled.</td></tr>@endforelse</tbody>
    </table></div>{{ $shifts->links() }}</div>
@endsection

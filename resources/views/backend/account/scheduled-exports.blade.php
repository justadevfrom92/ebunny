@extends('backend.layouts.app')

@section('crumb', 'Scheduled Exports')

{{-- Your saved Customer Searches and saved reports emailed to you as a CSV on a schedule --}}
@section('content')
    @include('backend.partials.page-head', ['title' => 'Scheduled Exports', 'sub' => 'A saved Customer Search or saved report emailed as a CSV every day, week or month. Reports with dates cover the day, week or month before each email.'])
    @php $tz = config('corral.text_hours.timezone'); $e = $edit; @endphp

    <div class="panel"><div class="panel-head"><h2>Your Scheduled Exports</h2><span class="muted">{{ $items->total() }}</span></div><div class="table-wrap"><table>
        <thead><tr><th>Export #</th><th>Created</th><th>Name</th><th>What</th><th>When</th><th>Last Sent</th><th></th></tr></thead>
        <tbody>@forelse ($items as $s)
            @php $u = route('admin.scheduled-exports', ['edit' => $s->id]).'#form'; @endphp
            <tr class="click" data-href="{{ $u }}"><td class="nowrap"><a href="{{ $u }}"><b>#{{ $s->id }}</b></a></td><td class="nowrap">{{ $s->created_at->format('n/j/Y') }}</td>
                <td><b>{{ $s->name }}</b><div class="help">to {{ $s->email }}</div></td><td class="wrap">{{ $s->sourceName() }}</td>
                <td class="wrap">@if ($s->active){{ $s->scheduleLabel() }}<div class="help">Next: {{ $s->nextRun()->setTimezone($tz)->format('D n/j g:i A') }}</div>@else @include('backend.partials.pill', ['text' => 'Paused', 'tone' => '']) @endif</td>
                <td class="nowrap">@if ($s->last_sent_at){{ $s->last_sent_at->setTimezone($tz)->format('n/j g:i A') }}<div class="help">{{ $s->last_rows !== null ? number_format($s->last_rows).' rows' : 'not sent' }}</div>@else — @endif</td>
                <td><form method="post" action="{{ route('admin.scheduled-exports.send', $s) }}" class="inline">@csrf<button class="btn sm ghost">Send Now</button></form></td></tr>
        @empty <tr><td colspan="7" class="empty">Nothing scheduled yet.</td></tr> @endforelse</tbody>
    </table></div>
    @include('backend.partials.pager', ['p' => $items])
    </div>

    @if ($searches->isEmpty() && $reports->isEmpty())
        <div class="alert info">Scheduled exports send your saved Customer Searches and saved reports. You don't have any saved yet.</div>
    @else
    <form method="post" action="{{ $e ? route('admin.scheduled-exports.update', $e) : route('admin.scheduled-exports.store') }}" class="panel" id="form">@csrf @if ($e) @method('put') @endif
        <div class="panel-head"><h2>{{ $e ? 'Export #'.$e->id : 'Schedule an Export' }}</h2>@if ($e)<a class="btn sm ghost" href="{{ route('admin.scheduled-exports') }}">New Instead</a>@endif</div>
        <div class="panel-body form-stack">
            <div class="field"><label for="x-name">Name</label><input id="x-name" name="name" maxlength="120" required value="{{ old('name', $e?->name) }}" placeholder="e.g. Monday past-due list"></div>
            @php $what = old('what', $e ? $e->source.':'.($e->saved_search_id ?? $e->saved_report_id) : ''); @endphp
            <div class="field"><label for="x-what">What to Send</label><select id="x-what" name="what" required><option value="">-- Pick one --</option>
                @if ($searches->isNotEmpty())<optgroup label="Saved Customer Searches">@foreach ($searches as $s)<option value="search:{{ $s->id }}" @selected($what === 'search:'.$s->id)>{{ $s->name }}</option>@endforeach</optgroup>@endif
                @if ($reports->isNotEmpty())<optgroup label="Saved Reports">@foreach ($reports as $r)<option value="report:{{ $r->id }}" @selected($what === 'report:'.$r->id)>{{ $r->name }}</option>@endforeach</optgroup>@endif
            </select></div>
            <div class="form-row">
                <div class="field"><label for="x-freq">How Often</label><select id="x-freq" name="frequency" data-show-for>@foreach (\App\Models\ExportSchedule::FREQUENCIES as $k => $l)<option value="{{ $k }}" @selected(old('frequency', $e?->frequency ?? 'weekly') === $k)>{{ $l }}</option>@endforeach</select></div>
                <div class="field" data-for="weekly"><label for="x-wd">Day</label><select id="x-wd" name="weekday">@foreach (\App\Models\ExportSchedule::WEEKDAYS as $k => $l)<option value="{{ $k }}" @selected((int) old('weekday', $e?->weekday ?? 1) === $k)>{{ $l }}</option>@endforeach</select></div>
                <div class="field" data-for="monthly"><label for="x-md">Day of Month</label><select id="x-md" name="month_day">@foreach (range(1, 28) as $d)<option value="{{ $d }}" @selected((int) old('month_day', $e?->month_day ?? 1) === $d)>{{ ucfirst(\App\Support\BillingChoices::dayLabel($d)) }}</option>@endforeach</select></div>
                <div class="field"><label for="x-hour">Time (Central)</label><select id="x-hour" name="hour">@foreach (range(0, 23) as $h)<option value="{{ $h }}" @selected((int) old('hour', $e?->hour ?? 7) === $h)>{{ \Illuminate\Support\Carbon::today()->setTime($h, 0)->format('g A') }}</option>@endforeach</select></div>
            </div>
            <div class="field"><label for="x-email">Email To</label><input id="x-email" type="email" name="email" maxlength="200" required value="{{ old('email', $e?->email ?? auth()->user()->email) }}"></div>
            @if ($e)<label class="check"><input type="hidden" name="active" value="0"><input type="checkbox" name="active" value="1" @checked(old('active', $e->active))> Sending</label>@endif
            <div class="actions"><button class="btn cyan">{{ $e ? 'Save' : 'Schedule It' }}</button></div>
        </div>
    </form>
    @if ($e)
        <form method="post" action="{{ route('admin.scheduled-exports.destroy', $e) }}" class="panel panel-body" data-confirm="Remove “{{ $e->name }}”?|No more emails from it.|Remove">@csrf @method('delete')<button class="btn sm red">Remove Export #{{ $e->id }}</button></form>
    @endif
    @endif
@endsection

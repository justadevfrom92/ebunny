@extends('backend.layouts.app')

@section('crumb', 'Wrap-up Time')

{{-- After-call work: from the end of a call to the note on the account --}}
@section('content')
    @include('backend.partials.page-head', ['title' => 'Wrap-up Time', 'sub' => 'How long after a call ends each staff member saves their note on the account. A note more than '.config('corral.wrap_up.max_minutes').' minutes later counts as no note.'])

    <form method="get" class="filters">
        <label>Period <select name="days" data-autosubmit>@foreach ([7 => 'Last 7 days', 30 => 'Last 30 days', 90 => 'Last 90 days'] as $d => $l)<option value="{{ $d }}" @selected($days === $d)>{{ $l }}</option>@endforeach</select></label>
    </form>
    <div class="grid-3 stat-row">
        <div class="stat"><span>Answered Calls</span><strong>{{ number_format($total) }}</strong></div>
        <div class="stat"><span>Average Wrap-up</span><strong>{{ \App\Support\WrapUp::label($avg) }}</strong></div>
        <div class="stat"><span>No Note</span><strong>{{ number_format($noNote) }}</strong></div>
    </div>

    <div class="panel"><div class="panel-head"><h2>By Staff Member</h2></div><div class="table-wrap"><table data-page="0">
        <thead><tr><th>Staff</th><th class="num">Calls</th><th class="num">With a Note</th><th class="num">Average</th><th class="num">Longest</th></tr></thead>
        <tbody>@forelse ($staff as $s)
            <tr><td><b>{{ $s['user']?->name ?? '—' }}</b></td><td class="num">{{ $s['calls'] }}</td><td class="num">{{ $s['noted'] }}@if ($s['calls'])<div class="help">{{ round($s['noted'] / $s['calls'] * 100) }}%</div>@endif</td>
                <td class="num">{{ \App\Support\WrapUp::label($s['avg']) }}</td><td class="num">{{ \App\Support\WrapUp::label($s['max']) }}</td></tr>
        @empty<tr><td colspan="5" class="empty">No answered calls in this period.</td></tr>@endforelse</tbody>
    </table></div></div>

    <div class="panel"><div class="panel-head"><h2>Longest Wrap-ups</h2></div><div class="table-wrap"><table data-page="0">
        <thead><tr><th>Call #</th><th>Call Ended</th><th>Staff</th><th>Account #</th><th class="num">Wrap-up</th></tr></thead>
        <tbody>@forelse ($longest as $r)
            <tr class="click" data-href="{{ route('corral.records.show', ['phonecall', $r['call']->id]) }}"><td class="nowrap"><a href="{{ route('corral.records.show', ['phonecall', $r['call']->id]) }}"><b>#{{ $r['call']->id }}</b></a></td>
                <td class="nowrap">{{ $r['ended']->format('n/j/Y g:i A') }}</td><td>{{ $r['call']->user?->name }}</td>
                <td>@include('backend.partials.account-link', ['c' => $r['call']->customer])</td><td class="num">{{ \App\Support\WrapUp::label($r['seconds']) }}</td></tr>
        @empty<tr><td colspan="5" class="empty">None.</td></tr>@endforelse</tbody>
    </table></div></div>
@endsection

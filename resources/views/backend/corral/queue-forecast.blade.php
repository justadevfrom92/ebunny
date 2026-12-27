@extends('backend.layouts.app')

@section('crumb', 'Queue Forecast')

{{-- Calls and tickets to expect each hour, from the same weekday in past weeks (Central time) --}}
@section('content')
    @include('backend.partials.page-head', ['title' => 'Queue Forecast', 'sub' => 'Calls and tickets to expect each hour on '.$day->format('l, F j').', from the average of the last '.$weeksUsed.' '.Str::plural($day->format('l'), $weeksUsed).'. Central time.'])

    <form method="get" class="panel"><div class="panel-body form-row">
        <div class="field"><label for="qf-day">Day</label><input type="date" id="qf-day" name="day" value="{{ $day->toDateString() }}" data-autosubmit></div>
        <div class="field"><label>Expected</label><p style="margin:6px 0 0"><b>{{ number_format($rows->sum('calls'), 0) }}</b> calls · <b>{{ number_format($rows->sum('tickets'), 0) }}</b> tickets</p></div>
    </div></form>

    <div class="panel"><div class="panel-head"><h2>By Hour</h2></div><div class="table-wrap"><table data-page="0">
        <thead><tr><th>Hour</th><th class="num">Calls</th><th class="num">Tickets</th><th class="num">Total</th><th style="width:45%">Volume</th></tr></thead>
        <tbody>@foreach ($rows as $r)
            <tr><td class="nowrap"><b>{{ \Illuminate\Support\Carbon::createFromTime($r['hour'])->format('g A') }}</b></td><td class="num">{{ $r['calls'] }}</td><td class="num">{{ $r['tickets'] }}</td><td class="num"><b>{{ $r['total'] }}</b></td>
                <td><div class="qf-bar" title="{{ $r['total'] }} expected"><span class="qf-calls" style="width:{{ round($r['calls'] / $peak * 100) }}%"></span><span class="qf-tickets" style="width:{{ round($r['tickets'] / $peak * 100) }}%"></span></div></td></tr>
        @endforeach</tbody>
    </table></div>
    <div class="panel-body help"><span class="qf-key qf-calls"></span> Calls <span class="qf-key qf-tickets"></span> Tickets @if ($weeksUsed === 0) · No past {{ $day->format('l') }}s to go on yet.@endif</div>
    </div>
@endsection

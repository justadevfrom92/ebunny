@extends('backend.layouts.app')

@section('crumb', 'Sign-up Drop-off')

{{-- Website sign-up: how many visitors reach each step, by week --}}
@section('content')
    @include('backend.partials.page-head', ['title' => 'Sign-up Drop-off', 'sub' => 'How many website visitors reach each sign-up step, by the week they started. A big drop between two steps shows where people give up. Counted by browser visit; nothing personal is kept.'])
    <form method="get" class="panel"><div class="panel-body form-row">
        <div class="field"><label for="do-weeks">Period</label><select id="do-weeks" name="weeks" data-autosubmit>@foreach ([4 => 'Last 4 weeks', 8 => 'Last 8 weeks', 12 => 'Last 12 weeks'] as $w => $l)<option value="{{ $w }}" @selected((int) ($f['weeks'] ?? 8) === $w)>{{ $l }}</option>@endforeach</select></div>
        <div class="field"><label for="do-msid">MSID</label><select id="do-msid" name="msid" data-autosubmit><option value="">All</option>@foreach ($msids as $m)<option @selected(($f['msid'] ?? '') === $m)>{{ $m }}</option>@endforeach</select></div>
    </div></form>
    @php $steps = \App\Support\SignupSteps::STEPS; $keys = array_keys($steps); @endphp
    <div class="panel"><div class="panel-head"><h2>All Weeks</h2></div><div class="panel-body"><div class="funnel">
        @foreach ($steps as $k => $label)
            @php $i = array_search($k, $keys); $prev = $i ? $total[$keys[$i - 1]] : null; $pct = $total['started'] ? round($total[$k] / $total['started'] * 100) : 0; @endphp
            <div class="funnel-step"><div class="funnel-bar" style="width:{{ max(2, $pct) }}%"></div><b>{{ $label }}</b> <span>{{ number_format($total[$k]) }} ({{ $pct }}%)</span>
                @if ($prev)<span class="help">{{ round(($prev - $total[$k]) / $prev * 100) }}% stopped after the step before</span>@endif</div>
        @endforeach
    </div></div></div>
    <div class="panel"><div class="panel-head"><h2>By Week</h2></div><div class="table-wrap"><table data-page="0">
        <thead><tr><th>Week Of</th>@foreach ($steps as $label)<th class="num">{{ $label }}</th>@endforeach<th class="num">Finished</th></tr></thead>
        <tbody>@foreach ($weeks as $w)
            <tr><td class="nowrap"><b>{{ $w['from']->format('n/j/Y') }}</b></td>@foreach ($keys as $i => $k)<td class="num">{{ number_format($w['counts'][$k]) }}@if ($i && $w['counts'][$keys[$i - 1]])<div class="help">−{{ round(($w['counts'][$keys[$i - 1]] - $w['counts'][$k]) / $w['counts'][$keys[$i - 1]] * 100) }}%</div>@endif</td>@endforeach
                <td class="num">{{ $w['counts']['started'] ? round($w['counts']['done'] / $w['counts']['started'] * 100) : 0 }}%</td></tr>
        @endforeach</tbody>
    </table></div></div>
@endsection

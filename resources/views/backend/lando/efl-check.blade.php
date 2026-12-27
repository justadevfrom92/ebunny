@extends('backend.layouts.app')

@section('crumb', 'EFL Price Check')

{{-- Prices printed on each plan's EFL against the live rates; mismatches first --}}
@section('content')
    @include('backend.partials.page-head', ['title' => 'EFL Price Check', 'sub' => 'Average prices from today\'s rates and TDSP fees (what the website shows) next to the prices printed on each plan\'s EFL. More than '.config('cms.efl_tolerance').'¢ apart is a mismatch. Checked every morning; Astro is told about mismatches.'])

    <form method="get" class="filters">
        <label>Show <select name="show" data-autosubmit><option value="">All ({{ $counts->sum() }})</option>
            @foreach (['mismatch' => 'Mismatches', 'missing' => 'EFL prices not entered', 'match' => 'Matching'] as $k => $l)<option value="{{ $k }}" @selected(request('show') === $k)>{{ $l }} ({{ $counts[$k] ?? 0 }})</option>@endforeach</select></label>
    </form>

    <div class="panel"><div class="table-wrap"><table>
        <thead><tr><th>Plan #</th><th>Plan</th><th>Utility Area</th>@foreach (\App\Support\EflCheck::KWH as $k)<th class="num">{{ number_format($k) }} kWh<div class="help">live / EFL</div></th>@endforeach<th>EFL Date</th><th>Result</th></tr></thead>
        <tbody>@forelse ($p as $r)
            @php $u = route('astro.efl.edit', [$r['plan'], $r['market']]); @endphp
            <tr class="click" data-href="{{ $u }}"><td class="nowrap"><a href="{{ $u }}"><b>#{{ $r['plan']->id }}</b></a></td><td>{{ $r['plan']->name }}<div class="help">{{ $r['plan']->internal }}</div></td><td>{{ $r['market']->short }}</td>
                @foreach (\App\Support\EflCheck::KWH as $k)<td class="num nowrap">{{ number_format($r['live'][$k], 1) }}¢ / @if ($r['printed'])<span @class(['bad-text' => in_array($k, $r['off'], true)])>{{ number_format($r['printed']->{'kwh'.$k}, 1) }}¢</span>@else — @endif</td>@endforeach
                <td class="nowrap">{{ $r['printed']?->effective_on->format('n/j/Y') ?? '—' }}</td>
                <td>@include('backend.partials.pill', ['text' => ['mismatch' => 'Mismatch', 'missing' => 'Not entered', 'match' => 'Match'][$r['status']], 'tone' => ['mismatch' => 'bad', 'missing' => 'warn', 'match' => 'ok'][$r['status']]])</td></tr>
        @empty <tr><td colspan="8" class="empty">Nothing to show.</td></tr> @endforelse</tbody>
    </table></div>@include('backend.partials.pager', ['p' => $p])</div>
@endsection

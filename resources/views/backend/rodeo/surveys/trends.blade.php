@extends('backend.layouts.app')

@section('crumb', 'Survey Trends')

{{-- NPS and average scores month by month (last 12 months), and the scores that moved most (last 3 months vs the 3 before) --}}
@section('content')
    @include('backend.partials.page-head', ['title' => 'Survey Trends', 'sub' => 'NPS and average scores month by month, and the scores that moved most in the last 3 months compared with the 3 before.'])
    @if (! $survey)
        <div class="panel"><div class="panel-body empty">No surveys yet.</div></div>
    @else
    <div class="panel"><div class="panel-head"><h2>Survey #{{ $survey->id }}: {{ $survey->title }}</h2>
        <form method="get"><select name="survey" aria-label="Survey" data-autosubmit>@foreach ($surveys as $s)<option value="{{ $s->id }}" @selected($s->is($survey))>#{{ $s->id }} {{ $s->title }} ({{ number_format($s->responses_count) }})</option>@endforeach</select></form></div>
        <div class="panel-body trend-chart">
            @php $max = max(1, $months->max('n')); @endphp
            @foreach ($months as $m)
                <div class="tc-col" title="{{ $m['month']->format('F Y') }}: {{ $m['n'] }} responses{{ $m['nps'] !== null ? ', NPS '.$m['nps'] : '' }}">
                    <b class="{{ $m['nps'] === null ? 'muted' : ($m['nps'] >= 30 ? 'good' : ($m['nps'] < 0 ? 'bad' : '')) }}">{{ $m['nps'] ?? '—' }}</b>
                    <div class="tc-bar"><i style="height:{{ round(100 * $m['n'] / $max) }}%"></i></div>
                    <span>{{ $m['month']->format('M') }}<small>{{ $m['n'] }}</small></span>
                </div>
            @endforeach
        </div>
        <div class="panel-body help">Top number: NPS that month (promoters minus detractors). Bar: responses.</div>
    </div>

    <div class="panel"><div class="panel-head"><h2>Biggest Changes</h2><span class="muted">last 3 months vs the 3 before</span></div><div class="table-wrap"><table>
        <thead><tr><th>Question</th><th class="num">Before</th><th class="num">Now</th><th class="num">Change</th></tr></thead>
        <tbody>@forelse ($movers as $m)
            <tr><td class="wrap">{{ $m['q']->question }}</td><td class="num">{{ number_format($m['before'], 2) }} <span class="help">/ {{ $m['of'] }}</span></td><td class="num">{{ number_format($m['now'], 2) }}</td>
                <td class="num nowrap"><span class="{{ $m['change'] > 0 ? 'trend-up' : ($m['change'] < 0 ? 'trend-down' : '') }}">{{ $m['change'] > 0 ? '▲ +' : ($m['change'] < 0 ? '▼ ' : '') }}{{ number_format($m['change'], 2) }}</span></td></tr>
        @empty <tr><td colspan="4" class="empty">Not enough answers in both stretches to compare yet.</td></tr> @endforelse</tbody>
    </table></div></div>

    <div class="panel"><div class="panel-head"><h2>Month by Month</h2></div><div class="table-wrap"><table>
        <thead><tr><th>Score</th>@foreach ($months as $m)<th class="num">{{ $m['month']->format('M') }}<div class="help">{{ $m['month']->format('Y') }}</div></th>@endforeach</tr></thead>
        <tbody>
            <tr><td><b>Responses</b></td>@foreach ($months as $m)<td class="num">{{ number_format($m['n']) }}</td>@endforeach</tr>
            <tr><td><b>NPS</b></td>@foreach ($months as $m)<td class="num">{{ $m['nps'] ?? '—' }}</td>@endforeach</tr>
            @foreach ($scored as $q)
                <tr><td class="wrap" style="min-width:24ch">{{ $q->question }} <span class="help">/ {{ $q->type === 'rating' ? 10 : count($q->choices()) }}</span></td>
                    @foreach ($months as $m)<td class="num">{{ $m['avg'][$q->id] !== null ? number_format($m['avg'][$q->id], 2) : '—' }}</td>@endforeach</tr>
            @endforeach
        </tbody>
    </table></div><div class="panel-body help">Averages: 0–10 questions as answered; scales from 1 (lowest choice) up.</div></div>
    @endif
@endsection

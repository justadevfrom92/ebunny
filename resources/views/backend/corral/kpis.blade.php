@extends('backend.layouts.app')

@section('crumb', 'Weekly KPIs')

{{-- The week's numbers, against the week before; Leads get last week's by email on Monday mornings --}}
@section('content')
    @include('backend.partials.page-head', ['title' => 'Weekly KPIs', 'sub' => 'Monday to Sunday. Leads get last week\'s numbers by email every Monday morning.'])
    <form method="get" class="panel"><div class="panel-body form-row">
        <div class="field"><label for="k-week">Week of</label><select id="k-week" name="week" data-autosubmit>
            @foreach ($weeks as $w)<option value="{{ $w->toDateString() }}" @selected($w->isSameDay($start))>{{ $w->format('M j, Y') }}{{ $w->isSameDay(now()->startOfWeek()) ? ' (this week so far)' : '' }}</option>@endforeach</select></div>
    </div></form>
    <div class="grid-4 stat-row kpi-grid">
        @foreach (\App\Support\WeeklyKpis::MEASURES as $k => [$label])
            @php [$chg, $good] = \App\Support\WeeklyKpis::change($k, $now[$k], $before[$k]); @endphp
            <div class="stat"><span>{{ $label }}</span><strong>{{ \App\Support\WeeklyKpis::format($k, $now[$k]) }}</strong>
                <small>@if ($chg)<b @class(['ok' => $good === true, 'bad' => $good === false])>{{ $chg }}</b> vs {{ \App\Support\WeeklyKpis::format($k, $before[$k]) }}@else week before: {{ \App\Support\WeeklyKpis::format($k, $before[$k]) }}@endif</small></div>
        @endforeach
    </div>
@endsection

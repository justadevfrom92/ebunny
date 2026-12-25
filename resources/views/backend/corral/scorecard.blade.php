@extends('backend.layouts.app')

@section('crumb', 'Staff #'.$u->id.' Scorecard')

{{-- One person's scorecard, day by day --}}
@section('content')
    @include('backend.partials.page-head', ['title' => $u->name.': Scorecard', 'sub' => e($u->role?->name ?? '').' · '.\App\Support\Scorecards::PERIODS[$period],
        'actions' => '<a class="btn ghost" href="'.route('corral.scorecards', ['period' => $period]).'">All Staff</a>'])
    @if ($total)
    <div class="grid-4">
        @foreach (['calls', 'texts', 'notes', 'fixed'] as $k)<div class="stat"><span>{{ \App\Support\Scorecards::MEASURES[$k] }}</span><strong>{{ number_format($total[$k]) }}</strong></div>@endforeach
    </div>
    @endif
    <div class="panel"><div class="panel-head"><h2>Day by Day</h2>
        <form method="get"><select name="period" aria-label="Period" data-autosubmit>@foreach (\App\Support\Scorecards::PERIODS as $k => $l)<option value="{{ $k }}" @selected($period === $k)>{{ $l }}</option>@endforeach</select></form></div>
        <div class="table-wrap"><table>
        <thead><tr><th>Day</th>@foreach (\App\Support\Scorecards::MEASURES as $l)<th class="num">{{ $l }}</th>@endforeach</tr></thead>
        <tbody>@foreach ($days as $d)
            <tr><td class="nowrap"><b>{{ $d['date']->format('D n/j/Y') }}</b></td>@foreach (array_keys(\App\Support\Scorecards::MEASURES) as $k)<td class="num">{{ $k === 'talk' ? \App\Support\Scorecards::talk($d['talk']) : number_format($d[$k]) }}</td>@endforeach</tr>
        @endforeach</tbody>
    </table></div></div>
@endsection

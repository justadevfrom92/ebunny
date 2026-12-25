@extends('backend.layouts.app')

@section('crumb', 'Staff Scorecards')

{{-- What each staff member did: calls, texts, emails, notes, queue items fixed, call backs done --}}
@section('content')
    @include('backend.partials.page-head', ['title' => 'Staff Scorecards', 'sub' => 'Calls, texts, emails, notes, queue items fixed and call backs done by each person who works in Corral.'])
    <div class="grid-4">
        @foreach (['calls', 'texts', 'notes', 'fixed'] as $k)<div class="stat"><span>{{ \App\Support\Scorecards::MEASURES[$k] }}</span><strong>{{ number_format($totals[$k]) }}</strong></div>@endforeach
    </div>
    <div class="panel"><div class="panel-head"><h2>{{ \App\Support\Scorecards::PERIODS[$period] }}</h2>
        <form method="get"><select name="period" aria-label="Period" data-autosubmit>@foreach (\App\Support\Scorecards::PERIODS as $k => $l)<option value="{{ $k }}" @selected($period === $k)>{{ $l }}</option>@endforeach</select></form></div>
        <div class="table-wrap"><table>
        <thead><tr><th>Staff #</th><th>Name</th>@foreach (\App\Support\Scorecards::MEASURES as $l)<th class="num">{{ $l }}</th>@endforeach</tr></thead>
        <tbody>@forelse ($rows as $r)
            @php $u = route('corral.scorecards.show', [$r['user'], 'period' => $period]); @endphp
            <tr class="click" data-href="{{ $u }}"><td class="nowrap"><a href="{{ $u }}"><b>#{{ $r['user']->id }}</b></a></td><td><b>{{ $r['user']->name }}</b><div class="help">{{ $r['user']->role?->name }}</div></td>
                @foreach (array_keys(\App\Support\Scorecards::MEASURES) as $k)<td class="num">{{ $k === 'talk' ? \App\Support\Scorecards::talk($r['talk']) : number_format($r[$k]) }}</td>@endforeach</tr>
        @empty <tr><td colspan="9" class="empty">No staff in Corral.</td></tr> @endforelse</tbody>
    </table></div>
    @include('backend.partials.pager', ['p' => $rows])
    </div>
@endsection

@extends('backend.layouts.app')

@section('crumb', 'Call Reasons')

{{-- Why customers call, week by week (the Call Reason staff pick when they log a call) --}}
@section('content')
    @include('backend.partials.page-head', ['title' => 'Call Reasons', 'sub' => 'Why customers call, week by week, from the call reason picked on each phone call.'])
    <div class="grid-3 stat-row">
        <div class="stat"><span>Calls This Week</span><strong>{{ number_format($thisWeek->sum()) }}</strong><small>since {{ $starts->last()->format('M j') }}</small></div>
        <div class="stat"><span>Top Reason This Week</span><strong class="sm">{{ $thisWeek->keys()->first() ?? '—' }}</strong><small>@if ($thisWeek->isNotEmpty()){{ number_format($thisWeek->first()) }} calls @php $lw = $lastWeek[$thisWeek->keys()->first()] ?? 0; @endphp ({{ $lw }} last week)@else no calls yet @endif</small></div>
        <div class="stat"><span>No Reason Picked</span><strong>{{ number_format($missing) }}</strong><small>calls in these {{ $weeks }} weeks</small></div>
    </div>
    <div class="panel"><div class="panel-head"><h2>By Week</h2>
        <form method="get"><select name="weeks" aria-label="Weeks" data-autosubmit>@foreach ([4, 8, 12] as $w)<option value="{{ $w }}" @selected($weeks === $w)>Last {{ $w }} weeks</option>@endforeach</select></form></div>
        <div class="table-wrap"><table>
            <thead><tr><th>Reason</th>@foreach ($starts as $w)<th class="num nowrap">{{ $w->format('M j') }}</th>@endforeach<th class="num">Total</th></tr></thead>
            <tbody>@forelse ($rows as $reason => $byWeek)
                @php $u = route('corral.calls', ['issue' => $reason, 'start' => $starts->first()->toDateString()]); @endphp
                <tr class="click" data-href="{{ $u }}"><td><a href="{{ $u }}"><b>{{ $reason }}</b></a></td>
                    @foreach ($byWeek as $start => $n)<td class="num">{{ $n ?: '·' }}</td>@endforeach<td class="num"><b>{{ number_format($byWeek->sum()) }}</b></td></tr>
            @empty <tr><td colspan="{{ $weeks + 2 }}" class="empty">No calls in these weeks.</td></tr> @endforelse</tbody>
            @if ($rows->isNotEmpty())<tfoot><tr><td><b>All reasons</b></td>@foreach ($starts as $w)<td class="num"><b>{{ number_format($rows->sum(fn ($r) => $r[$w->toDateString()])) }}</b></td>@endforeach<td class="num"><b>{{ number_format($rows->sum(fn ($r) => $r->sum())) }}</b></td></tr></tfoot>@endif
        </table></div>
    </div>
@endsection

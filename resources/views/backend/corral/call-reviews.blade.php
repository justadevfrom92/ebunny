@extends('backend.layouts.app')

@section('crumb', 'Call Reviews')

{{-- Quality scores Leads give phone calls (on each call's page) --}}
@section('content')
    @include('backend.partials.page-head', ['title' => 'Call Reviews', 'sub' => 'Leads score calls on the call\'s page: each item Yes (2), Partly (1) or No (0). The person who took the call is told and sees the review.'])
    <form method="get" class="panel"><div class="panel-body form-row">
        <div class="field"><label for="cr-staff">Staff</label><select id="cr-staff" name="staff" data-autosubmit><option value="">Everyone</option>@foreach ($staff as $s)<option value="{{ $s->id }}" @selected(($f['staff'] ?? '') == $s->id)>{{ $s->name }}</option>@endforeach</select></div>
        <div class="field"><label for="cr-days">Period</label><select id="cr-days" name="days" data-autosubmit>@foreach ([30 => 'Last 30 days', 90 => 'Last 90 days', 365 => 'Last year'] as $d => $l)<option value="{{ $d }}" @selected((int) ($f['days'] ?? 90) === $d)>{{ $l }}</option>@endforeach</select></div>
    </div></form>
    @if ($toReview->isNotEmpty())
    <div class="panel"><div class="panel-head"><h2>Recent Calls to Review</h2><span class="help">last 14 days, with a transcript</span></div><div class="table-wrap"><table>
        <thead><tr><th>Call #</th><th>Called</th><th>Account</th><th>Answered By</th><th>Issue</th></tr></thead>
        <tbody>@foreach ($toReview as $c)
            @php $u = route('corral.calls.transcript', $c).'#review'; @endphp
            <tr class="click" data-href="{{ $u }}"><td class="nowrap"><a href="{{ $u }}"><b>#{{ $c->id }}</b></a></td><td class="nowrap">{{ $c->started_at->format('n/j/Y g:i A') }}</td>
                <td class="nowrap">{{ $c->customer?->account ?? '—' }}</td><td>{{ $c->user?->name }}</td><td>{{ $c->disposition ?? '—' }}</td></tr>
        @endforeach</tbody>
    </table></div></div>
    @endif
    <div class="grid-2" style="align-items:start">
        <div class="panel"><div class="panel-head"><h2>By Staff</h2><span class="help">lowest average first</span></div><div class="table-wrap"><table>
            <thead><tr><th>Staff</th><th class="num">Reviews</th><th class="num">Average</th><th class="num">Lowest</th></tr></thead>
            <tbody>@forelse ($people as $p)
                @php $u = route('corral.call-reviews', ['staff' => $p['user']?->id] + array_filter(['days' => $f['days'] ?? null])); @endphp
                <tr class="click" data-href="{{ $u }}"><td><a href="{{ $u }}"><b>{{ $p['user']?->name ?? 'Former staff' }}</b></a></td><td class="num">{{ $p['n'] }}</td>
                    <td class="num"><b class="approval {{ $p['avg'] >= 85 ? 'ok' : ($p['avg'] >= 70 ? 'warn' : 'bad') }}">{{ rtrim(rtrim(number_format($p['avg'], 1), '0'), '.') }}%</b></td><td class="num">{{ rtrim(rtrim(number_format($p['low'], 1), '0'), '.') }}%</td></tr>
            @empty <tr><td colspan="4" class="empty">No reviews in this period.</td></tr> @endforelse</tbody>
        </table></div></div>
        <div class="panel"><div class="panel-head"><h2>By Item</h2><span class="help">how often each is done</span></div><div class="table-wrap"><table>
            <thead><tr><th>Item</th><th class="num">Score</th></tr></thead>
            <tbody>@foreach ($items->sortBy('pct') as $it)
                <tr><td class="wrap">{{ $it['label'] }}</td><td class="num">{{ $it['pct'] === null ? '—' : $it['pct'].'%' }}</td></tr>
            @endforeach</tbody>
        </table></div></div>
    </div>
    <div class="panel"><div class="panel-head"><h2>Reviews</h2><span class="muted">{{ number_format($reviews->total()) }}</span></div><div class="table-wrap"><table>
        <thead><tr><th>Call #</th><th>Reviewed</th><th>Staff</th><th>Account</th><th class="num">Score</th><th>Reviewer</th><th>Coaching Note</th></tr></thead>
        <tbody>@forelse ($reviews as $r)
            @php $u = route('corral.calls.transcript', $r->phonecall_id).'#review'; @endphp
            <tr class="click" data-href="{{ $u }}"><td class="nowrap"><a href="{{ $u }}"><b>#{{ $r->phonecall_id }}</b></a></td><td class="nowrap">{{ $r->created_at->format('n/j/Y') }}</td><td>{{ $r->user?->name ?? '—' }}</td>
                <td class="nowrap">{{ $r->call?->customer?->account ?? '—' }}</td><td class="num"><b class="approval {{ $r->percent >= 85 ? 'ok' : ($r->percent >= 70 ? 'warn' : 'bad') }}">{{ rtrim(rtrim(number_format($r->percent, 1), '0'), '.') }}%</b></td>
                <td>{{ $r->reviewer?->name ?? '—' }}</td><td class="wrap">{{ \Illuminate\Support\Str::limit($r->comment, 90) ?: '—' }}</td></tr>
        @empty <tr><td colspan="7" class="empty">No reviews in this period.</td></tr> @endforelse</tbody>
    </table></div>
    @include('backend.partials.pager', ['p' => $reviews])
    </div>
@endsection

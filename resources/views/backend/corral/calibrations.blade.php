@extends('backend.layouts.app')

@section('crumb', 'Scoring Checks')

{{-- Several Leads score the same call on their own, then compare (Leads) --}}
@section('content')
    @include('backend.partials.page-head', ['title' => 'Scoring Checks', 'sub' => 'Pick a call; each Lead scores it on their own, then everyone sees where the scores differ. These scores don\'t count toward anyone\'s call review average.'])
    @if ($errors->any())<div class="alert bad" role="alert">{{ $errors->first() }}</div>@endif
    @if ($calls->isNotEmpty())
    <div class="panel"><div class="panel-head"><h2>Start a Scoring Check</h2><span class="help">recent calls with a transcript</span></div><div class="table-wrap"><table data-page="0">
        <thead><tr><th>Call #</th><th>Called</th><th>Answered By</th><th>Issue</th><th>Start</th></tr></thead>
        <tbody>@foreach ($calls as $c)
            <tr><td class="nowrap"><b>#{{ $c->id }}</b></td><td class="nowrap">{{ $c->started_at->format('n/j/Y g:i A') }}</td><td>{{ $c->user?->name }}</td><td>{{ $c->disposition ?? '—' }}</td>
                <td><form method="post" action="{{ route('corral.calibrations.store') }}">@csrf<input type="hidden" name="phonecall_id" value="{{ $c->id }}"><button class="btn sm">Start Check</button></form></td></tr>
        @endforeach</tbody>
    </table></div></div>
    @endif
    <div class="panel"><div class="panel-head"><h2>Scoring Checks</h2><span class="muted">{{ $rows->total() }}</span></div><div class="table-wrap"><table>
        <thead><tr><th>Check #</th><th>Started</th><th>Call #</th><th>Answered By</th><th class="num">Scored By</th><th>Status</th></tr></thead>
        <tbody>@forelse ($rows as $r)
            @php $u = route('corral.calibrations.show', $r); @endphp
            <tr class="click" data-href="{{ $u }}"><td class="nowrap"><a href="{{ $u }}"><b>#{{ $r->id }}</b></a></td><td class="nowrap">{{ $r->created_at->format('n/j/Y') }}<div class="help">{{ $r->creator?->name }}</div></td>
                <td class="nowrap">#{{ $r->phonecall_id }}</td><td>{{ $r->call?->user?->name ?? '—' }}</td><td class="num">{{ $r->scores_count }}</td>
                <td>@include('backend.partials.pill', ['text' => $r->status === 'open' ? 'Open' : 'Closed', 'tone' => $r->status === 'open' ? 'warn' : ''])</td></tr>
        @empty <tr><td colspan="6" class="empty">No scoring checks yet.</td></tr> @endforelse</tbody>
    </table></div>@include('backend.partials.pager', ['p' => $rows])</div>
@endsection

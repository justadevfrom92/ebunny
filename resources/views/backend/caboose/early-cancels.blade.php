@extends('backend.layouts.app')

@section('crumb', 'Early Cancels')

{{-- Accounts that closed soon after signing up, by sales channel (MSID) --}}
@section('content')
    @include('backend.partials.page-head', ['title' => 'Early Cancels', 'sub' => 'Accounts that closed within '.$days.' days of signing up, by the MSID they signed up through.'])
    <form method="get" class="filters" style="margin-bottom:16px"><label>Signed up in the last <select name="months" data-autosubmit>@foreach ([3, 6, 12, 24] as $m)<option value="{{ $m }}" @selected($months === $m)>{{ $m }} months</option>@endforeach</select></label></form>

    <div class="grid-3 stat-row">
        <div class="stat"><span>Sign-ups</span><strong>{{ number_format($total['signups']) }}</strong></div>
        <div class="stat"><span>Early Cancels</span><strong>{{ number_format($total['early']) }}</strong></div>
        <div class="stat"><span>Early Cancel Rate</span><strong>{{ $total['signups'] ? round($total['early'] / $total['signups'] * 100, 1) : 0 }}%</strong></div>
    </div>

    <div class="grid-2-1">
        <div class="panel"><div class="panel-head"><h2>By MSID</h2><span class="muted">highest rate first</span></div><div class="table-wrap"><table data-page="10">
            <thead><tr><th>MSID</th><th>Channel</th><th class="num">Sign-ups</th><th class="num">Early Cancels</th><th class="num">Rate</th></tr></thead>
            <tbody>@forelse ($rows as $r)
                <tr><td class="mono">{{ $r['msid'] }}</td><td>{{ $r['name'] }}</td><td class="num">{{ number_format($r['signups']) }}</td><td class="num">{{ number_format($r['early']) }}</td>
                    <td class="num">@include('backend.partials.pill', ['text' => $r['rate'].'%', 'tone' => $r['rate'] >= 20 ? 'bad' : ($r['rate'] >= 10 ? 'warn' : 'ok')])</td></tr>
            @empty <tr><td colspan="5" class="empty">No sign-ups in this period.</td></tr> @endforelse</tbody>
        </table></div></div>
        <div class="panel"><div class="panel-head"><h2>Top Reasons Given</h2></div><div class="table-wrap"><table data-page="0">
            <thead><tr><th>Reason</th><th class="num">Accounts</th></tr></thead>
            <tbody>@forelse ($reasons as $why => $n)<tr><td>{{ config('corral.leave_reasons.'.$why) ?? Str::headline($why) }}</td><td class="num">{{ $n }}</td></tr>@empty<tr><td colspan="2" class="empty">No reasons recorded.</td></tr>@endforelse</tbody>
        </table></div></div>
    </div>

    <div class="panel"><div class="panel-head"><h2>Accounts</h2><span class="muted">{{ $list->total() }}</span></div><div class="table-wrap"><table>
        <thead><tr><th>Account #</th><th>Customer</th><th>MSID</th><th>Signed Up</th><th>Closed</th><th class="num">Days</th><th>Status</th></tr></thead>
        <tbody>@forelse ($list as $c)
            <tr><td class="nowrap">@include('backend.partials.account-link', ['c' => $c])</td><td>{{ $c->name }}</td><td class="mono">{{ \App\Support\SourceRoi::code($c->msid) }}</td>
                <td class="nowrap">{{ $c->created_at->format('n/j/Y') }}</td><td class="nowrap">{{ $c->closed_on->format('n/j/Y') }}</td><td class="num">{{ (int) $c->created_at->copy()->startOfDay()->diffInDays($c->closed_on) }}</td><td>{{ $c->status }}</td></tr>
        @empty <tr><td colspan="7" class="empty">No early cancels.</td></tr> @endforelse</tbody>
    </table></div>@include('backend.partials.pager', ['p' => $list])</div>
@endsection

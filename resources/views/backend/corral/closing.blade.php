@extends('backend.layouts.app')

@section('crumb', 'Closing Accounts')

{{-- Accounts that closed recently and what's left on their closing checklist --}}
@section('content')
    @include('backend.partials.page-head', ['title' => 'Closing Accounts', 'sub' => 'Accounts that closed (dropped, moved out, cancelled or disconnected) and what\'s left: final read, final bill, deposit, balance, goodbye email and the hand-checked items.'])
    <div class="grid-3 stat-row">
        <div class="stat"><span>Closed</span><strong>{{ number_format($counts['all']) }}</strong><small>in the last {{ $days }} days</small></div>
        <div class="stat"><span>Not Finished</span><strong>{{ number_format($counts['open']) }}</strong><small>something still to do</small></div>
        <div class="stat"><span>Finished</span><strong>{{ number_format($counts['all'] - $counts['open']) }}</strong><small>every item done</small></div>
    </div>
    <div class="panel"><div class="panel-head"><h2>Accounts</h2><span class="muted">{{ $rows->count() }}</span>
        <form method="get" class="form-row"><select name="days" aria-label="Closed in" data-autosubmit>@foreach ([30 => 'Last 30 days', 90 => 'Last 90 days', 365 => 'Last year'] as $k => $l)<option value="{{ $k }}" @selected($days === $k)>{{ $l }}</option>@endforeach</select>
            <select name="show" aria-label="Show" data-autosubmit><option value="open" @selected($show === 'open')>Not finished</option><option value="all" @selected($show === 'all')>All</option></select></form></div>
        <div class="table-wrap"><table data-page="10">
            <thead><tr><th>Account</th><th>Closed</th><th>Customer</th><th>Status</th><th>Done</th><th>Still to Do</th></tr></thead>
            <tbody>@forelse ($rows as $r)
                @php $u = route('corral.customers.show', $r['c']).'#closing'; @endphp
                <tr class="click" data-href="{{ $u }}"><td class="nowrap"><a href="{{ $u }}"><b>{{ $r['c']->account }}</b></a></td>
                    <td class="nowrap">{{ $r['c']->closed_on->format('n/j/Y') }}</td><td>{{ $r['c']->name }}</td><td>{{ $r['c']->status }}</td>
                    <td class="nowrap">@include('backend.partials.pill', ['text' => $r['done'].' of '.$r['total'], 'tone' => $r['done'] === $r['total'] ? 'ok' : 'warn'])</td>
                    <td class="wrap">{{ collect($r['items'])->where('done', false)->pluck('label')->implode(', ') ?: '—' }}</td></tr>
            @empty <tr><td colspan="6" class="empty">{{ $show === 'open' ? 'Every closed account is finished.' : 'No accounts closed in this time.' }}</td></tr> @endforelse</tbody>
        </table></div>
    </div>
@endsection

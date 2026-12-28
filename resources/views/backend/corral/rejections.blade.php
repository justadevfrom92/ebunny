@extends('backend.layouts.app')

@section('crumb', 'Rejected Orders')

{{-- Switches and move-ins the utility turned down: why, how to fix it, and whether it was fixed --}}
@section('content')
    @include('backend.partials.page-head', ['title' => 'Rejected Orders', 'sub' => 'Orders the utility rejected. Staff record the reason on the account (Rejected Orders panel); the fix shows next to it. Mark each one fixed and resent, or cancelled. Oldest first.'])
    @if ($errors->any())<div class="alert bad" role="alert">{{ $errors->first() }}</div>@endif

    <div class="grid-3 stat-row">
        @foreach (\App\Models\OrderRejection::STATUSES as $k => [$l])
            <div class="stat"><span>{{ $l }}</span><strong>{{ (int) ($counts[$k] ?? 0) }}</strong></div>
        @endforeach
    </div>

    @if ($reasons->isNotEmpty())
    <div class="panel"><div class="panel-head"><h2>Reasons, Last 90 Days</h2></div><div class="table-wrap"><table data-page="0">
        <thead><tr><th>Reason</th><th class="num">Orders</th><th>How to Fix</th></tr></thead>
        <tbody>@foreach ($reasons as $reason => $n)<tr><td><b>{{ $reason }}</b></td><td class="num">{{ $n }}</td><td class="wrap">{{ config('corral.rejections.'.$reason) }}</td></tr>@endforeach</tbody>
    </table></div></div>
    @endif

    <form method="get" class="filters">
        <label>Show <select name="status" data-autosubmit>@foreach (\App\Models\OrderRejection::STATUSES as $k => [$l])<option value="{{ $k }}" @selected($status === $k)>{{ $l }} ({{ (int) ($counts[$k] ?? 0) }})</option>@endforeach</select></label>
    </form>

    <div class="panel"><div class="table-wrap"><table>
        <thead><tr><th>Rejection #</th><th>Recorded</th><th>Account #</th><th>Reason</th><th>{{ $status === 'open' ? 'How to Fix' : 'Note' }}</th><th>{{ $status === 'open' ? 'Done' : 'Closed By' }}</th></tr></thead>
        <tbody>@forelse ($rows as $r)
            <tr><td class="nowrap"><b>#{{ $r->id }}</b></td><td class="nowrap">{{ $r->created_at->format('n/j/Y') }}<div class="help">{{ $r->user?->name ?? 'System' }}</div></td>
                <td class="nowrap">@include('backend.partials.account-link', ['c' => $r->customer])<div class="help">{{ $r->customer?->name }}</div></td>
                <td class="wrap"><b>{{ $r->reason }}</b>@if ($r->note)<div class="help">{{ $r->note }}</div>@endif</td>
                @if ($r->status === 'open')
                    <td class="wrap">{{ $r->fix() }}</td>
                    <td><form method="post" action="{{ route('corral.rejections.resolve', $r) }}" class="review-form">@csrf
                        <select name="do" aria-label="What was done with rejection #{{ $r->id }}"><option value="resent">Fixed and resent</option><option value="cancelled">Cancelled</option></select>
                        <button class="btn sm">Save</button>
                        <input name="note" maxlength="500" placeholder="What was done" aria-label="What was done" style="grid-column:1/-1"></form></td>
                @else
                    <td class="wrap">{{ $r->note ?? '—' }}</td>
                    <td>@include('backend.partials.pill', ['text' => \App\Models\OrderRejection::STATUSES[$r->status][0], 'tone' => \App\Models\OrderRejection::STATUSES[$r->status][1]])<div class="help">{{ $r->resolver?->name }} · {{ $r->resolved_at?->format('n/j/Y') }}</div></td>
                @endif</tr>
        @empty <tr><td colspan="6" class="empty">Nothing here.</td></tr> @endforelse</tbody>
    </table></div>@include('backend.partials.pager', ['p' => $rows])</div>
@endsection

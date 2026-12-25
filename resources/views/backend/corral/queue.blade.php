@extends('backend.layouts.app')

@section('crumb', $queue[0])

@section('content')
    @include('backend.partials.page-head', ['title' => $queue[0], 'sub' => e($queue[1]), 'actions' => '<a class="btn ghost" href="'.route('corral.queues.index').'">All Queues</a>'])
    <div class="panel"><div class="panel-head"><h2>Open Items</h2><span class="muted">{{ number_format($items->total()) }}</span>
        <form method="get"><select name="who" aria-label="Show" data-autosubmit><option value="">-- Everyone's --</option>
            @foreach (['mine' => 'Assigned to me', 'unassigned' => 'Unassigned'] as $k => $l)<option value="{{ $k }}" @selected($who === $k)>{{ $l }}</option>@endforeach</select></form></div>
    <div class="table-wrap"><table>
        <thead><tr><th>Item #</th><th>Account</th><th>Customer</th><th>Status</th><th>Item</th><th>Age</th><th>Assigned To</th><th></th></tr></thead>
        <tbody>@forelse ($items as $item)
            <tr>
                <td class="nowrap"><b>#{{ $item->id }}</b></td>
                <td>@include('backend.partials.account-link', ['c' => $item->customer])</td>
                <td>{{ $item->customer?->name }}<div class="help">{{ $item->customer?->plan?->name }}</div></td>
                <td>@if ($item->customer)@include('backend.partials.pill', ['text' => $item->customer->status, 'tone' => $item->customer->statusTone()])@endif</td>
                <td class="wrap">{{ $item->summary }}</td>
                <td>{{ $item->created_at->diffForHumans(null, true) }}</td>
                <td class="nowrap"><form method="post" action="{{ route('corral.queues.assign', $item) }}" class="inline">@csrf
                    <select name="user_id" aria-label="Assign item #{{ $item->id }} to" data-autosubmit><option value="">-- Nobody --</option>
                        @foreach ($staff as $u)<option value="{{ $u->id }}" @selected($item->assigned_to === $u->id)>{{ $u->id === auth()->id() ? $u->name.' (me)' : $u->name }}</option>@endforeach</select></form>
                    @if ($item->assigned_at)<div class="help">since {{ $item->assigned_at->format('n/j g:i A') }}</div>@endif</td>
                <td><form method="post" action="{{ route('corral.queues.resolve', $item) }}" class="inline">@csrf<button class="btn sm cyan">Mark Fixed</button></form></td>
            </tr>
        @empty <tr><td colspan="8" class="empty">{{ $who === 'mine' ? 'Nothing assigned to you here.' : ($who === 'unassigned' ? 'Everything here is assigned.' : 'Queue is clear.') }}</td></tr> @endforelse</tbody>
    </table></div>
    @include('backend.partials.pager', ['p' => $items])
    </div>
    @include('backend.corral._queue-history', ['history' => $history, 'showQueue' => false])
@endsection

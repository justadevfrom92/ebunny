@extends('backend.layouts.app')

@section('crumb', 'Call Backs')

{{-- Call backs customers booked in My Account (Support) or staff booked from the account's Actions --}}
@section('content')
    @include('backend.partials.page-head', ['title' => 'Call Backs', 'sub' => 'Customers who asked us to call them, soonest first. Times are Central. Late ones are red. '.config('corral.callbacks.overdue_minutes').' minutes late, whoever took it (or the Leads, when nobody did) gets an alert.'])

    <form method="get" class="filters"><label for="cb-show">Show</label><select id="cb-show" name="show" data-autosubmit>@foreach (\App\Http\Controllers\Backend\Corral\CallbackController::SHOW as $k => $l)<option value="{{ $k }}" @selected($show === $k)>{{ $l }}{{ $k === 'overdue' ? ' ('.$overdueCount.')' : '' }}</option>@endforeach</select></form>

    <div class="panel"><div class="panel-head"><h2>To Call</h2><span class="muted">{{ $open->total() }}</span></div><div class="table-wrap"><table>
        <thead><tr><th>Call Back #</th><th>When</th><th>Customer</th><th>Reason</th><th>Taken By</th><th>Booked</th><th>Outcome</th></tr></thead>
        <tbody>@forelse ($open as $cb)
            @php $late = $cb->call_at->lt(now()); @endphp
            <tr @class(['row-late' => $late])><td class="nowrap"><b>#{{ $cb->id }}</b></td>
                <td class="nowrap"><b @class(['bad-text' => $late])>{{ $cb->whenLabel() }}</b>@if ($late)<div class="help bad-text">{{ $cb->call_at->diffForHumans(['parts' => 1]) }}</div>@endif</td>
                <td>@include('backend.partials.account-link', ['c' => $cb->customer]) {{ $cb->customer?->name ?? 'Not on an account' }}@if (($cb->customer?->language ?: 'English') !== 'English') @include('backend.partials.pill', ['text' => $cb->customer->language, 'tone' => 'info'])@endif<div class="help mono">{{ $cb->phone }}</div></td>
                <td class="wrap">{{ $cb->reason }}@if ($cb->details)<div class="help">“{{ $cb->details }}”</div>@endif</td>
                <td class="nowrap">@if ($cb->claimer){{ $cb->claimed_by === auth()->id() ? 'You' : $cb->claimer->name }}@else<span class="help">Nobody yet</span>@endif
                    @if (! $cb->claimed_by || $cb->claimed_by === auth()->id() || auth()->user()->isLead())
                    <form method="post" action="{{ route('corral.callbacks.claim', $cb) }}">@csrf<button class="btn sm ghost">{{ $cb->claimed_by === auth()->id() ? 'Let Go' : ($cb->claimed_by ? 'Take Over' : 'I\'ll Take It') }}</button></form>@endif</td>
                <td class="nowrap">{{ $cb->via === 'corral' ? 'Corral · '.($cb->user?->name ?? 'staff') : 'My Account' }}<div class="help">{{ $cb->created_at->format('n/j/Y g:i A') }}</div></td>
                <td><form method="post" action="{{ route('corral.callbacks.update', $cb) }}" class="cb-outcome">@csrf @method('put')
                    <select name="status" aria-label="Outcome for call back #{{ $cb->id }}">@foreach (\App\Models\Callback::OUTCOMES as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select>
                    <input name="outcome" maxlength="500" placeholder="Notes (optional)" aria-label="Notes for call back #{{ $cb->id }}">
                    <button class="btn sm">Save</button></form></td></tr>
        @empty <tr><td colspan="7" class="empty">No call backs waiting.</td></tr> @endforelse</tbody>
    </table></div>
    @include('backend.partials.pager', ['p' => $open])
    </div>

    <div class="panel"><div class="panel-head"><h2>Finished</h2><span class="muted">{{ $closed->total() }}</span></div><div class="table-wrap"><table>
        <thead><tr><th>Call Back #</th><th>Was For</th><th>Customer</th><th>Reason</th><th>Outcome</th><th>By</th></tr></thead>
        <tbody>@forelse ($closed as $cb)
            <tr><td class="nowrap"><b>#{{ $cb->id }}</b></td><td class="nowrap">{{ $cb->whenLabel() }}</td>
                <td>@include('backend.partials.account-link', ['c' => $cb->customer]) {{ $cb->customer?->name ?? 'Not on an account' }}</td><td>{{ $cb->reason }}</td>
                <td class="wrap"><b>{{ \App\Models\Callback::OUTCOMES[$cb->status] ?? ucfirst($cb->status) }}</b>@if ($cb->outcome)<div class="help">{{ $cb->outcome }}</div>@endif</td>
                <td class="nowrap">{{ $cb->doneBy?->name ?? ($cb->status === 'cancelled' ? 'Customer' : '—') }}<div class="help">{{ $cb->done_at?->format('n/j/Y g:i A') }}</div></td></tr>
        @empty <tr><td colspan="6" class="empty">None yet.</td></tr> @endforelse</tbody>
    </table></div>
    @include('backend.partials.pager', ['p' => $closed])
    </div>
@endsection

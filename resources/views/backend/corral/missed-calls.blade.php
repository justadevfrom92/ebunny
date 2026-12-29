@extends('backend.layouts.app')

@section('crumb', 'Missed Calls')

{{-- Callers who hung up before anyone answered; each becomes a call back --}}
@section('content')
    @include('backend.partials.page-head', ['title' => 'Missed Calls', 'sub' => 'Callers who hung up before anyone answered. Each one becomes a call back at the next open time (one per number per day), matched to an account by phone number.'])
    @unless ($hookSet)<div class="alert warn">The phone system isn't connected yet: set PHONE_HOOK_TOKEN in .env and have the phone system post missed calls to {{ route('hooks.phone.missed') }}.</div>@endunless

    <div class="grid-2 stat-row">
        <div class="stat"><span>Today</span><strong>{{ $today }}</strong></div>
        <div class="stat"><span>Last 7 Days</span><strong>{{ $week }}</strong></div>
    </div>

    <div class="panel"><div class="table-wrap"><table>
        <thead><tr><th>Call #</th><th>Called</th><th>Phone</th><th>Account #</th><th class="num">Waited</th><th>Call Back</th></tr></thead>
        <tbody>@forelse ($rows as $r)
            <tr><td class="nowrap"><b>#{{ $r->id }}</b></td>
                <td class="nowrap">{{ $r->started_at->timezone(\App\Models\Callback::tz())->format('n/j/Y g:i A') }}</td>
                <td class="nowrap">{{ $r->phone }}</td>
                <td>@if ($r->customer)@include('backend.partials.account-link', ['c' => $r->customer])<div class="help">{{ $r->customer->name }}</div>@else<span class="muted">No match</span>@endif</td>
                <td class="num">{{ \App\Support\WrapUp::label((int) $r->duration_sec) }}</td>
                <td>@if ($r->callback)<a href="{{ route('corral.callbacks', ['status' => $r->callback->status]) }}">#{{ $r->callback->id }}</a> · {{ \App\Models\Callback::OUTCOMES[$r->callback->status] ?? ucfirst($r->callback->status) }}<div class="help">{{ $r->callback->call_at?->timezone(\App\Models\Callback::tz())->format('n/j g:i A') }}</div>@else<span class="muted">—</span>@endif</td></tr>
        @empty<tr><td colspan="6" class="empty">No missed calls.</td></tr>@endforelse</tbody>
    </table></div>{{ $rows->links() }}</div>
@endsection

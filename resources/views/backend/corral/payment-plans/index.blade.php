@extends('backend.layouts.app')

@section('crumb', 'Payment Plans')

{{-- Payment arrangements and deferred payment plans set up from an account's Actions --}}
@section('content')
    @include('backend.partials.page-head', ['title' => 'Payment Plans', 'sub' => 'Payment arrangements and deferred payment plans. Payments on the account pay installments in order each morning; one still unpaid after its due date is missed.'])

    <div class="grid-4">
        <div class="stat"><span>All</span><strong>{{ number_format($counts->sum()) }}</strong></div>
        @foreach (\App\Models\PaymentPlan::STATUSES as $k => $l)
            <div @class(['stat', 'alert' => $k === 'missed' && ($counts[$k] ?? 0)])><span>{{ $l }}</span><strong>{{ number_format($counts[$k] ?? 0) }}</strong></div>
        @endforeach
    </div>

    <div class="panel"><div class="panel-head"><h2>Plans</h2>
        <form method="get"><select name="status" aria-label="Status" data-autosubmit><option value="">-- All Statuses --</option>
            @foreach (\App\Models\PaymentPlan::STATUSES as $k => $l)<option value="{{ $k }}" @selected(($f['status'] ?? '') === $k)>{{ $l }}</option>@endforeach</select></form></div>
        <div class="table-wrap"><table>
        <thead><tr><th>Plan #</th><th>Started</th><th>Customer</th><th>Kind</th><th>Paid</th><th>Next Due</th><th>Status</th></tr></thead>
        <tbody>@forelse ($plans as $p)
            @php $u = route('corral.payment-plans.show', $p); $next = $p->nextDue(); @endphp
            <tr class="click" data-href="{{ $u }}"><td class="nowrap"><a href="{{ $u }}"><b>#{{ $p->id }}</b></a></td><td class="nowrap">{{ $p->created_at->format('n/j/Y') }}</td>
                <td>{{ $p->customer->name }}<div class="help mono">{{ $p->customer->account }}</div></td><td>{{ $p->kind }}</td>
                <td class="nowrap">${{ number_format($p->paid(), 2) }} of ${{ number_format((float) $p->total, 2) }}<div class="help">{{ $p->installments->whereNotNull('paid_at')->count() }} of {{ $p->installments->count() }} installments</div></td>
                <td class="nowrap">@if ($next)${{ number_format((float) $next->amount, 2) }}<div @class(['help', 'bad-text' => $next->missed_at])>{{ $next->due_on->format('n/j/Y') }}@if ($next->missed_at) · missed @endif</div>@else — @endif</td>
                <td>@include('backend.partials.pill', ['text' => \App\Models\PaymentPlan::STATUSES[$p->status] ?? $p->status, 'tone' => $p->tone()])</td></tr>
        @empty <tr><td colspan="7" class="empty">No payment plans{{ ($f['status'] ?? null) ? ' with this status' : '' }}.</td></tr> @endforelse</tbody>
    </table></div>
    @include('backend.partials.pager', ['p' => $plans])
    </div>
@endsection

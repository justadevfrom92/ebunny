@extends('backend.layouts.app')

@section('crumb', 'Failed Payments')

{{-- Accounts whose latest payment failed in the last 30 days, with nothing going through since: call and get another payment method --}}
@section('content')
    @include('backend.partials.page-head', ['title' => 'Failed Payments', 'sub' => 'Accounts whose latest payment failed in the last 30 days, with no payment going through since. Mark each one once you\'ve reached out; a note goes on the account.'])
    <div class="panel"><div class="panel-head"><h2>{{ \App\Http\Controllers\Backend\Corral\BillingDeskController::SHOW[$show] }}</h2><span class="muted">{{ $payments->total() }}</span>
        <form method="get" class="filters"><label>Show <select name="show" data-autosubmit>@foreach (\App\Http\Controllers\Backend\Corral\BillingDeskController::SHOW as $k => $l)<option value="{{ $k }}" @selected($show === $k)>{{ $l }} ({{ $counts[$k] }})</option>@endforeach</select></label></form></div>
        <div class="table-wrap"><table>
            <thead><tr><th>Payment #</th><th>Date</th><th>Account #</th><th>Customer</th><th class="num">Amount</th><th>Paid With</th><th class="num">Failed in a Row</th><th>{{ $show === 'open' ? '' : 'Followed Up' }}</th></tr></thead>
            <tbody>@forelse ($payments as $p)
                <tr><td class="nowrap"><b>#{{ $p->id }}</b><div class="help">{{ $p->source }}</div></td><td class="nowrap">{{ $p->paid_on->format('n/j/Y') }}</td>
                    <td class="nowrap">@include('backend.partials.account-link', ['c' => $p->customer])</td>
                    <td>{{ $p->customer?->name }}<div class="help">{{ $p->customer?->phone }}</div></td>
                    <td class="num">${{ number_format((float) $p->amount, 2) }}</td>
                    <td class="nowrap">{{ $p->paymentMethod ? $p->paymentMethod->type.' •••• '.$p->paymentMethod->last4 : '—' }}@if ($p->paymentMethod?->expires)<div class="help">expires {{ $p->paymentMethod->expires }}</div>@endif</td>
                    <td class="num">{{ $inARow($p) }}</td>
                    <td>@if ($p->followed_up_at){{ $p->followed_up_at->format('n/j g:i A') }}<div class="help">{{ $p->followedUpBy?->name }}</div>
                        @else<form method="post" action="{{ route('corral.failed-payments.follow-up', $p) }}" class="form-row" style="gap:6px">@csrf<input name="note" maxlength="300" placeholder="Note (optional)" aria-label="Note for payment #{{ $p->id }}"><button class="btn sm">Followed Up</button></form>@endif</td></tr>
            @empty <tr><td colspan="8" class="empty">None.</td></tr> @endforelse</tbody>
        </table></div>
        @include('backend.partials.pager', ['p' => $payments])
    </div>
@endsection

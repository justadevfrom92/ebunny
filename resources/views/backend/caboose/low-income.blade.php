@extends('backend.layouts.app')

@section('crumb', 'Low-Income Program')

{{-- The low-income discount: who's on it, who has to re-certify soon, who dropped off --}}
@section('content')
    @include('backend.partials.page-head', ['title' => 'Low-Income Program', 'sub' => 'Customers on the low-income discount ('.\App\Support\LowIncome::label().' while certified, for '.config('billing.low_income.months').' months at a time). Add or end it from the account\'s Customer Service actions.'])
    <div class="grid-3 stat-row">
        <div class="stat"><span>On the Discount</span><strong>{{ number_format($counts['on']) }}</strong><small>certified now</small></div>
        <div class="stat"><span>Re-Certify Soon</span><strong>{{ number_format($counts['ending']) }}</strong><small>ends in {{ config('billing.low_income.remind_days') }} days or less</small></div>
        <div class="stat"><span>Ended</span><strong>{{ number_format($counts['ended']) }}</strong><small>in the last 90 days</small></div>
    </div>
    <div class="panel"><div class="panel-head"><h2>{{ ['on' => 'On the Discount', 'ending' => 'Re-Certify Soon', 'ended' => 'Ended'][$show] }}</h2><span class="muted">{{ number_format($rows->total()) }}</span>
        <form method="get"><select name="show" aria-label="Show" data-autosubmit>@foreach (['on' => 'On the discount', 'ending' => 'Re-certify soon', 'ended' => 'Ended (90 days)'] as $k => $l)<option value="{{ $k }}" @selected($show === $k)>{{ $l }}</option>@endforeach</select></form></div>
        <div class="table-wrap"><table>
            <thead><tr><th>Account</th><th>Customer</th><th>Certified</th><th>Ends</th><th>Reminder Sent</th></tr></thead>
            <tbody>@forelse ($rows as $c)
                @php $u = route('corral.customers.show', $c); @endphp
                <tr class="click" data-href="{{ $u }}"><td class="nowrap"><a href="{{ $u }}"><b>{{ $c->account }}</b></a></td><td>{{ $c->name }}</td>
                    <td class="nowrap">{{ $c->low_income_certified_on->format('n/j/Y') }}</td>
                    <td class="nowrap">@include('backend.partials.pill', ['text' => $c->low_income_expires_on->format('n/j/Y'), 'tone' => $c->low_income_expires_on->isPast() ? 'bad' : ($c->low_income_expires_on->lte(today()->addDays(config('billing.low_income.remind_days'))) ? 'warn' : 'ok')])</td>
                    <td class="nowrap">{{ $c->low_income_reminded_on?->format('n/j/Y') ?? '—' }}</td></tr>
            @empty <tr><td colspan="5" class="empty">Nobody here.</td></tr> @endforelse</tbody>
        </table></div>
        @include('backend.partials.pager', ['p' => $rows])
    </div>
@endsection

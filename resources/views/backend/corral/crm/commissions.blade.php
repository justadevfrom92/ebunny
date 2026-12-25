@extends('backend.layouts.app')

@section('crumb', 'Commissions')

{{-- What each partner or broker earned in a month, from the accounts their leads became --}}
@section('content')
    @include('backend.partials.page-head', ['title' => 'Commissions', 'sub' => 'What each partner earned for '.$month->format('F Y').', from the bills of the accounts their won leads became, at each partner\'s commission rate.'])
    <div class="grid-3 stat-row">
        <div class="stat"><span>Earned</span><strong>${{ number_format($rows->sum('amount'), 2) }}</strong><small>{{ $rows->count() }} {{ \Illuminate\Support\Str::plural('partner', $rows->count()) }}</small></div>
        <div class="stat"><span>Paid</span><strong>${{ number_format($rows->filter(fn ($r) => $r['paid'])->sum(fn ($r) => (float) $r['paid']->amount), 2) }}</strong><small>marked paid</small></div>
        <div class="stat"><span>To Pay</span><strong>${{ number_format($rows->filter(fn ($r) => ! $r['paid'])->sum('amount'), 2) }}</strong><small>not marked paid yet</small></div>
    </div>
    <div class="panel"><div class="panel-head"><h2>Partners</h2>
        <form method="get"><select name="month" aria-label="Month" data-autosubmit>@foreach ($months as $m)<option value="{{ $m->format('Y-m') }}" @selected($m->equalTo($month))>{{ $m->format('F Y') }}</option>@endforeach</select></form></div>
        <div class="table-wrap"><table>
            <thead><tr><th>Partner #</th><th>Partner</th><th>Rate</th><th class="num">Accounts</th><th class="num">kWh</th><th class="num">Revenue</th><th class="num">Commission</th><th>Paid</th></tr></thead>
            <tbody>@forelse ($rows as $r)
                @php $p = $r['partner']; $u = route('corral.crm.commissions', ['month' => $month->format('Y-m'), 'partner' => $p->id]).'#accounts'; @endphp
                <tr><td class="nowrap"><a href="{{ $u }}"><b>#{{ $p->id }}</b></a></td><td><a href="{{ $u }}">{{ $p->name }}</a></td><td class="nowrap">{{ $p->commissionLabel() }}</td>
                    <td class="num">{{ $r['accounts']->count() }}</td><td class="num">{{ number_format($r['kwh']) }}</td><td class="num">${{ number_format($r['revenue'], 2) }}</td><td class="num"><b>${{ number_format($r['amount'], 2) }}</b></td>
                    <td class="nowrap">@if ($r['paid'])@include('backend.partials.pill', ['text' => 'Paid $'.number_format($r['paid']->amount, 2), 'tone' => 'ok'])<div class="help">{{ $r['paid']->created_at->format('n/j/Y') }} · {{ $r['paid']->payer?->name }}@if ($r['paid']->reference) · {{ $r['paid']->reference }}@endif</div>
                        @elseif ($r['amount'] > 0 && Gate::allows('refunds'))<form method="post" action="{{ route('corral.crm.commissions.pay', $p) }}" class="form-row">@csrf<input type="hidden" name="month" value="{{ $month->format('Y-m') }}"><input name="reference" maxlength="60" placeholder="Check # / ref" aria-label="Payment reference for {{ $p->name }}" style="width:9rem"><button class="btn sm">Mark Paid</button></form>
                        @else<span class="muted">Not paid</span>@endif</td></tr>
            @empty <tr><td colspan="8" class="empty">No partner accounts were billed in {{ $month->format('F Y') }}.</td></tr> @endforelse</tbody>
        </table></div>
    </div>
    @if ($open)
        <div class="panel" id="accounts"><div class="panel-head"><h2>{{ $open['partner']->name }}: {{ $month->format('F Y') }}</h2><span class="muted">{{ $open['accounts']->count() }}</span></div>
            <div class="table-wrap"><table>
                <thead><tr><th>Account</th><th>Customer</th><th>Started</th><th class="num">Bills</th><th class="num">kWh</th><th class="num">First-Year Revenue</th><th class="num">Commission</th></tr></thead>
                <tbody>@foreach ($open['accounts'] as $a)
                    <tr><td class="nowrap">@include('backend.partials.account-link', ['c' => $a['customer']])</td><td>{{ $a['customer']->name }}</td><td class="nowrap">{{ $a['customer']->actual_start?->format('n/j/Y') ?? '—' }}</td>
                        <td class="num">{{ $a['bills'] }}</td><td class="num">{{ number_format($a['kwh']) }}</td><td class="num">${{ number_format($a['revenue'], 2) }}</td><td class="num">${{ number_format($a['amount'], 2) }}</td></tr>
                @endforeach</tbody>
            </table></div>
        </div>
    @endif
@endsection

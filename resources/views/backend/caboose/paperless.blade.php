@extends('backend.layouts.app')

@section('crumb', 'Paperless Sign-Ups')

@section('content')
    @php $credit = (float) config('billing.paperless_credit'); $tot = ['on' => $months->sum('on'), 'off' => $months->sum('off'), 'credits' => $months->sum('credits'), 'credit_total' => $months->sum('credit_total')]; @endphp
    @include('backend.partials.page-head', ['title' => 'Paperless Sign-Ups', 'sub' => ($credit > 0 ? 'The first time an account turns on Paperless Billing it gets a one-time $'.number_format($credit, 2).' credit (PAPERLESS_CREDIT). ' : 'No sign-up credit is set (PAPERLESS_CREDIT). ').'Turn-ons and turn-offs from My Account and Corral, by month.'])
    <div class="grid-4 stat-row">
        <div class="stat"><span>On Paperless</span><strong>{{ number_format($on) }}</strong><small>{{ $all ? round($on / $all * 100) : 0 }}% of accounts</small></div>
        <div class="stat"><span>Sign-Ups</span><strong>{{ number_format($tot['on']) }}</strong><small>last 12 months</small></div>
        <div class="stat"><span>Turned Off</span><strong>{{ number_format($tot['off']) }}</strong><small>last 12 months</small></div>
        <div class="stat"><span>Credits Given</span><strong>${{ number_format($tot['credit_total'], 2) }}</strong><small>{{ number_format($tot['credits']) }} {{ str('account')->plural($tot['credits']) }}</small></div>
    </div>
    <div class="panel"><div class="panel-head"><h2>Sign-Ups by Month</h2></div><div class="panel-body">
        @php $bars = $months->map(fn ($r, $m) => ['label' => \Illuminate\Support\Carbon::parse($m.'-01')->format('M'), 'value' => $r['on'], 'tip' => \Illuminate\Support\Carbon::parse($m.'-01')->format('F Y').' — '.$r['on'].' on, '.$r['off'].' off'])->values(); @endphp
        <x-bar-chart :bars="$bars" unit="sign-ups" />
    </div></div>
    <div class="panel"><div class="panel-head"><h2>Recent Changes</h2><span class="muted">{{ number_format($recent->total()) }}</span></div>
        <div class="table-wrap"><table>
            <thead><tr><th>Account</th><th>Customer</th><th>Date</th><th>Change</th><th class="num">Credit</th></tr></thead>
            <tbody>@forelse ($recent as $r)
                <tr><td class="nowrap">@include('backend.partials.account-link', ['c' => $r->customer])</td><td>{{ $r->customer->name }}</td><td class="nowrap">{{ \Illuminate\Support\Carbon::parse($r->created_at)->format('n/j/Y g:i A') }}</td>
                    <td>@include('backend.partials.pill', ['text' => $r->on ? 'Turned on' : 'Turned off', 'tone' => $r->on ? 'ok' : 'muted'])</td><td class="num">{{ $r->credit ? '$'.number_format($r->credit, 2) : '—' }}</td></tr>
            @empty <tr><td colspan="5" class="empty">No changes yet.</td></tr> @endforelse</tbody>
        </table></div>
        @include('backend.partials.pager', ['p' => $recent])
    </div>
@endsection

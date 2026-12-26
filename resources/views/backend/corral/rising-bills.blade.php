@extends('backend.layouts.app')

@section('crumb', 'Rising Bills')

{{-- Customers whose last 3 bills each went up, for a friendly call before it turns into a complaint or a missed payment --}}
@section('content')
    @include('backend.partials.page-head', ['title' => 'Rising Bills', 'sub' => 'Customers with service on whose last 3 bills each went up, with the newest at least the chosen % over the oldest of the 3. Biggest growth first.'])
    <div class="panel"><div class="panel-head"><h2>Growing Bills</h2><span class="muted">{{ $total }}</span>
        <form method="get" class="filters"><label>Grew at least <select name="min" data-autosubmit>@foreach ($choices as $ch)<option value="{{ $ch }}" @selected($min === $ch)>{{ $ch }}%</option>@endforeach</select></label></form></div>
        <div class="table-wrap"><table>
            <thead><tr><th>Account #</th><th>Customer</th><th>Plan</th><th class="num">3 Bills Ago</th><th class="num">2 Bills Ago</th><th class="num">Last Bill</th><th class="num">Growth</th><th>Mostly From</th></tr></thead>
            <tbody>@forelse ($rows as $r)
                @php $u = route('corral.customers.show', $r['c']); $b = $r['bills']; @endphp
                <tr class="click" data-href="{{ $u }}"><td class="nowrap"><a class="mono" href="{{ $u }}"><b>{{ $r['c']->account }}</b></a></td>
                    <td>{{ $r['c']->name }}<div class="help">{{ $r['c']->phone }}</div></td><td>{{ $r['c']->plan?->name ?? '—' }}</td>
                    @foreach ($b as $bill)<td class="num nowrap">${{ number_format((float) $bill->amount, 2) }}<div class="help">{{ $bill->billed_on->format('M Y') }} · {{ number_format($bill->kwh) }} kWh</div></td>@endforeach
                    <td class="num nowrap"><b>+{{ round($r['growth']) }}%</b><div class="help">+${{ number_format($r['added'], 2) }}</div></td>
                    <td class="wrap">{{ $r['kwh_growth'] >= $r['growth'] * 0.6 ? 'Using more (kWh +'.round($r['kwh_growth']).'%)' : 'Price or charges (kWh '.($r['kwh_growth'] >= 0 ? '+' : '').round($r['kwh_growth']).'%)' }}
                        <div><a href="{{ route('corral.customers.bill-why', [$r['c'], $b[2]]) }}">Why it changed</a></div></td></tr>
            @empty <tr><td colspan="8" class="empty">No customers with bills growing that much.</td></tr> @endforelse</tbody>
        </table></div>
        @include('backend.partials.pager', ['p' => $rows])
    </div>
@endsection

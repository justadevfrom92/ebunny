@extends('backend.layouts.app')

@section('crumb', 'Shop Sales')

{{-- Corral → Shop Sales: units and dollars per product, by month. Canceled orders don't count. --}}
@section('content')
    @include('backend.partials.page-head', ['title' => 'Shop Sales', 'sub' => 'What sold in the website Shop and by phone, per product. Canceled orders are left out. Sales are one-time prices before tax; protection plans show what they add to bills each month.'])

    <select class="pill-select" aria-label="Month" onchange="adminGoTo(this.value)">
        <option value="{{ route('corral.shop.sales') }}">Last 12 months</option>
        @foreach ($months as $m)<option value="{{ route('corral.shop.sales', ['month' => $m]) }}" @selected($month === $m)>{{ \Illuminate\Support\Carbon::parse($m.'-01')->format('F Y') }}</option>@endforeach
    </select>

    <div class="grid-3 stat-row">
        <div class="stat"><span>Orders</span><strong>{{ number_format($totals['orders']) }}</strong><small>{{ number_format($totals['units']) }} items</small></div>
        <div class="stat"><span>Sales</span><strong>${{ number_format($totals['sales'], 2) }}</strong><small>@if ($totals['discount'] > 0)less ${{ number_format($totals['discount'], 2) }} in bundle and promo savings @else before tax @endif</small></div>
        <div class="stat"><span>Protection Plans</span><strong>${{ number_format($totals['monthly'], 2) }}</strong><small>added to bills each month</small></div>
    </div>

    <div class="panel"><div class="panel-head"><h2>By Product</h2></div><div class="table-wrap"><table>
        <thead><tr><th>ID</th><th>SKU</th><th>Product</th><th class="num">Orders</th><th class="num">Items Sold</th><th class="num">Sales</th><th class="num">Monthly</th></tr></thead>
        <tbody>@forelse ($rows as $r)
            @php $u = $r['product'] ? route('corral.shop.show', $r['product']) : null; @endphp
            <tr @if ($u) class="click" data-href="{{ $u }}" @endif><td class="nowrap">@if ($u)<a href="{{ $u }}"><b>#{{ $r['product']->id }}</b></a>@else — @endif</td><td class="mono">{{ $r['sku'] }}</td><td>{{ $r['name'] }}</td>
                <td class="num">{{ number_format($r['orders']) }}</td><td class="num">{{ number_format($r['qty']) }}</td>
                <td class="num">{{ $r['sales'] > 0 ? '$'.number_format($r['sales'], 2) : '—' }}</td><td class="num">{{ $r['monthly'] > 0 ? '$'.number_format($r['monthly'], 2).'/mo' : '—' }}</td></tr>
        @empty <tr><td colspan="7" class="empty">No sales {{ $month ? 'in '.\Illuminate\Support\Carbon::parse($month.'-01')->format('F Y') : 'in the last 12 months' }}.</td></tr> @endforelse</tbody>
    </table></div>@include('backend.partials.pager', ['p' => $rows])</div>

@endsection

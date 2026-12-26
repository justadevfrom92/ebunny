@extends('backend.layouts.app')

@section('crumb', 'Daily Cash')

@section('content')
    @php $m = fn ($v) => '$'.number_format($v, 2); @endphp
    @include('backend.partials.page-head', ['title' => 'Daily Cash', 'sub' => 'One day\'s payments that went through, reversals, refunds paid out and the net, in Central time.',
        'actions' => '<form method="post" action="'.route('caboose.cash.subscribe').'" class="inline">'.csrf_field().'<button class="btn ghost">'.(auth()->user()->cash_report_email ? '✓ Emailed to me each morning' : 'Email it to me each morning').'</button></form>'])

    <form method="get" class="filters" style="margin-bottom:16px"><label>Day <input type="date" name="day" value="{{ $day->toDateString() }}" max="{{ today('America/Chicago')->toDateString() }}" data-autosubmit></label></form>

    <div class="grid-4 stat-row">
        <div class="stat"><span>Payments In</span><strong>{{ $m($r['paid']) }}</strong><small>{{ $r['paid_count'] }} {{ Str::plural('payment', $r['paid_count']) }}</small></div>
        <div class="stat"><span>Reversed</span><strong>{{ $m($r['reversed']) }}</strong><small>{{ $r['reversed_count'] }}</small></div>
        <div class="stat"><span>Refunds Paid</span><strong>{{ $m($r['refunds']) }}</strong><small>{{ $r['refund_count'] }}</small></div>
        <div class="stat"><span>Net</span><strong>{{ $m($r['net']) }}</strong><small>Failed, not collected: {{ $m($r['failed']) }} ({{ $r['failed_count'] }})</small></div>
    </div>

    <div class="grid-2" style="align-items:start">
        <div class="panel"><div class="panel-head"><h2>By Payment Type</h2></div><div class="table-wrap"><table data-page="0">
            <thead><tr><th>Type</th><th class="num">Payments</th><th class="num">Total</th></tr></thead>
            <tbody>@forelse ($r['by_method'] as $k => $v)<tr><td>{{ $k }}</td><td class="num">{{ $v['count'] }}</td><td class="num">{{ $m($v['total']) }}</td></tr>@empty<tr><td colspan="3" class="empty">No payments.</td></tr>@endforelse</tbody>
        </table></div></div>
        <div class="panel"><div class="panel-head"><h2>By Where It Was Made</h2></div><div class="table-wrap"><table data-page="0">
            <thead><tr><th>Made In</th><th class="num">Payments</th><th class="num">Total</th></tr></thead>
            <tbody>@forelse ($r['by_source'] as $k => $v)<tr><td>{{ $k }}</td><td class="num">{{ $v['count'] }}</td><td class="num">{{ $m($v['total']) }}</td></tr>@empty<tr><td colspan="3" class="empty">No payments.</td></tr>@endforelse</tbody>
        </table></div></div>
    </div>

    <div class="panel"><div class="panel-head"><h2>Last 14 Days</h2></div><div class="table-wrap"><table data-page="0">
        <thead><tr><th>Day</th><th class="num">Payments In</th><th class="num">Reversed</th><th class="num">Refunds Paid</th><th class="num">Net</th><th class="num">Failed</th></tr></thead>
        <tbody>@foreach ($days as $d)
            <tr class="click" data-href="{{ route('caboose.cash', ['day' => $d['day']->toDateString()]) }}"><td class="nowrap">{{ $d['day']->format('D n/j/Y') }}</td><td class="num">{{ $m($d['paid']) }}</td><td class="num">{{ $m($d['reversed']) }}</td>
                <td class="num">{{ $m($d['refunds']) }}</td><td class="num"><b>{{ $m($d['net']) }}</b></td><td class="num">{{ $m($d['failed']) }}</td></tr>
        @endforeach</tbody>
    </table></div></div>
@endsection

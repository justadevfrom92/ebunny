@extends('backend.layouts.app')

@section('crumb', 'Rate Change Notices')

{{-- Month-to-month rate changes coming up, and the notices customers got --}}
@section('content')
    @php $cfg = config('billing.rate_change'); @endphp
    @include('backend.partials.page-head', ['title' => 'Rate Change Notices', 'sub' => 'When a month-to-month plan\'s energy rate '.($cfg['increases_only'] ? 'goes up' : 'changes').' within '.$cfg['notice_days'].' days, each customer on it gets one text (or email). Sent every morning.'])

    <div class="panel"><div class="panel-head"><h2>Coming Up</h2><span class="muted">{{ $upcoming->count() }}</span></div><div class="table-wrap"><table>
        <thead><tr><th>Rate #</th><th>Starts</th><th>Plan</th><th>Utility Area</th><th class="num">Now</th><th class="num">New</th><th class="num">Customers</th><th class="num">Notified</th></tr></thead>
        <tbody>@forelse ($upcoming as $u)
            <tr><td class="nowrap"><b>#{{ $u['rate']->id }}</b></td><td class="nowrap">{{ $u['rate']->effective_on->format('n/j/Y') }}</td><td>{{ $u['rate']->plan->name }}</td><td>{{ $u['rate']->market->short }}</td>
                <td class="num">{{ $u['old'] !== null ? number_format($u['old'], 1).'¢' : '—' }}</td><td class="num">{{ number_format((float) $u['rate']->energy, 1) }}¢</td>
                <td class="num">{{ $u['customers']->count() }}</td><td class="num">{{ $u['sent'] }}</td></tr>
        @empty <tr><td colspan="8" class="empty">No month-to-month rate changes in the next {{ $cfg['notice_days'] }} days.</td></tr> @endforelse</tbody>
    </table></div></div>

    <div class="panel"><div class="panel-head"><h2>Notices Sent</h2><span class="muted">{{ $sent->total() }}</span></div><div class="table-wrap"><table>
        <thead><tr><th>Notice #</th><th>Sent</th><th>Account #</th><th>Customer</th><th>Plan</th><th class="num">Old → New</th><th>Starts</th><th>How</th></tr></thead>
        <tbody>@forelse ($sent as $n)
            <tr><td class="nowrap"><b>#{{ $n->id }}</b></td><td class="nowrap">{{ \Illuminate\Support\Carbon::parse($n->created_at)->format('n/j/Y') }}</td>
                <td class="nowrap"><a href="{{ route('corral.customers.show', $n->account) }}" class="mono">{{ $n->account }}</a></td><td>{{ $n->name }}</td><td>{{ $n->plan }}</td>
                <td class="num nowrap">{{ $n->old_energy !== null ? number_format((float) $n->old_energy, 1).'¢' : '—' }} → {{ number_format((float) $n->new_energy, 1) }}¢</td>
                <td class="nowrap">{{ \Illuminate\Support\Carbon::parse($n->effective_on)->format('n/j/Y') }}</td><td>{{ $n->channel ?? 'Couldn\'t send (no textable phone or email)' }}</td></tr>
        @empty <tr><td colspan="8" class="empty">None sent yet.</td></tr> @endforelse</tbody>
    </table></div>@include('backend.partials.pager', ['p' => $sent])</div>
@endsection

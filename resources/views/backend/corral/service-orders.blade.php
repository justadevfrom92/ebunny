@extends('backend.layouts.app')

@section('crumb', 'Service Orders')

{{-- Switches and move-ins still on their way, from the account's ERCOT transactions; stuck ones first --}}
@section('content')
    @include('backend.partials.page-head', ['title' => 'Service Orders', 'sub' => 'Switches and move-ins that haven\'t had their first meter read yet. Stuck: the utility hasn\'t answered in '.config('corral.service_orders.no_answer_days').' days, or the start date passed '.config('corral.service_orders.late_read_days').' days ago with no first meter read.'])
    <div class="grid-4 stat-row">
        <div class="stat"><span>In Progress</span><strong>{{ $counts['progress'] }}</strong><small>not rejected</small></div>
        <div class="stat"><span>Stuck</span><strong>{{ $counts['stuck'] }}</strong><small>need a look</small></div>
        <div class="stat"><span>Rejected</span><strong>{{ $counts['rejected'] }}</strong><small>by the utility</small></div>
    </div>
    <div class="panel"><div class="panel-head"><h2>{{ \App\Http\Controllers\Backend\Corral\OpsToolsController::SHOW[$show] }}</h2><span class="muted">{{ $orders->total() }}</span>
        <form method="get" class="filters"><label>Show <select name="show" data-autosubmit>@foreach (\App\Http\Controllers\Backend\Corral\OpsToolsController::SHOW as $k => $l)<option value="{{ $k }}" @selected($show === $k)>{{ $l }} ({{ $counts[$k] }})</option>@endforeach</select></label></form></div>
        <div class="table-wrap"><table>
            <thead><tr><th>Account #</th><th>Customer</th><th>Type</th><th>Sent</th><th>Start Date</th><th>Where It Is</th><th>Status</th></tr></thead>
            <tbody>@forelse ($orders as $r)
                @php $o = $r['o']; $u = route('corral.customers.show', $r['c']).'#service-order'; $now = collect($o['steps'])->firstWhere('key', $o['current']); @endphp
                <tr class="click" data-href="{{ $u }}"><td class="nowrap"><a class="mono" href="{{ $u }}"><b>{{ $r['c']->account }}</b></a></td>
                    <td>{{ $r['c']->name }}<div class="help">{{ $r['c']->status }}</div></td><td>{{ $o['kind'] ?? '—' }}</td>
                    <td class="nowrap">{{ $o['sent_on']?->format('n/j/Y') ?? 'Not yet' }}</td><td class="nowrap">{{ $o['start']?->format('n/j/Y') ?? '—' }}</td>
                    <td>{{ $now['label'] ?? '—' }}@if ($now && $now['note'])<div class="help">{{ $now['note'] }}</div>@endif</td>
                    <td class="wrap">@if ($o['rejected'])@include('backend.partials.pill', ['text' => 'Rejected', 'tone' => 'bad'])@php $rj = $r['c']->rejections()->latest('id')->first(); @endphp<div class="help">{{ $rj ? $rj->reason.' · '.strtolower(\App\Models\OrderRejection::STATUSES[$rj->status][0]) : 'No reason recorded yet' }}</div>@elseif ($o['stuck'])@include('backend.partials.pill', ['text' => 'Stuck', 'tone' => 'bad'])<div class="help">{{ $o['stuck'] }}</div>@elseif ($o['waiting'])@include('backend.partials.pill', ['text' => 'Waiting on customer', 'tone' => 'warn'])<div class="help">{{ $o['waiting'] }}</div>@else @include('backend.partials.pill', ['text' => 'On track', 'tone' => 'ok'])@endif</td></tr>
            @empty <tr><td colspan="7" class="empty">None.</td></tr> @endforelse</tbody>
        </table></div>
        @include('backend.partials.pager', ['p' => $orders])
    </div>
@endsection

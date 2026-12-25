@extends('backend.layouts.app')

@section('crumb', 'Plan Expiry')

{{-- Contracts ending soon: renewed or not, and which renewal reminders went out (et:renewal-reminders) --}}
@section('content')
    @include('backend.partials.page-head', ['title' => 'Plan Expiry', 'sub' => 'Contracts ending soon, who has renewed, and which renewal reminders went out ('.collect(config('corral.renewal_reminders'))->implode(', ').' days before).'])
    <div class="grid-3 stat-row">
        <div class="stat"><span>Ending</span><strong>{{ number_format($stats['ending']) }}</strong><small>{{ $windows[$days] }}</small></div>
        <div class="stat"><span>Renewed</span><strong>{{ number_format($stats['renewed']) }}</strong><small>{{ $stats['ending'] ? round(100 * $stats['renewed'] / $stats['ending']) : 0 }}% have a new plan lined up</small></div>
        <div class="stat"><span>Not Renewed</span><strong>{{ number_format($stats['not']) }}</strong><small>go month-to-month when the contract ends</small></div>
    </div>
    <div class="panel"><div class="panel-head"><h2>Ending by Month</h2></div><div class="panel-body expiry-months">
        @for ($i = 0; $i < 6; $i++)
            @php $m = today()->startOfMonth()->addMonths($i); $n = $months[$m->format('Y-m')] ?? 0; $max = max(1, $months->max() ?? 1); @endphp
            <div class="em"><span>{{ $m->format('M Y') }}</span><div class="em-bar"><i style="width:{{ round(100 * $n / $max) }}%"></i></div><b>{{ number_format($n) }}</b></div>
        @endfor
    </div></div>
    <div class="panel"><div class="panel-head"><h2>Contracts</h2><span class="muted">{{ number_format($terms->total()) }}</span>
        <form method="get" class="form-row"><select name="days" aria-label="When" data-autosubmit>@foreach ($windows as $k => $l)<option value="{{ $k }}" @selected($days === $k)>{{ $l }}</option>@endforeach</select>
            <select name="show" aria-label="Show" data-autosubmit>@foreach (['all' => 'Renewed or not', 'not-renewed' => 'Not renewed', 'renewed' => 'Renewed'] as $k => $l)<option value="{{ $k }}" @selected($show === $k)>{{ $l }}</option>@endforeach</select></form></div>
        <div class="table-wrap"><table>
        <thead><tr><th>Plan Term #</th><th>Ends</th><th>Account</th><th>Customer</th><th>Plan</th><th>Renewal</th><th>Reminders Sent</th></tr></thead>
        <tbody>@forelse ($terms as $t)
            @php $u = route('corral.customers.show', $t->customer).'#plans'; $r = $renewals[$t->id] ?? null; $sent = ($reminders[$t->id] ?? collect())->sortByDesc('days_before'); @endphp
            <tr class="click" data-href="{{ $u }}"><td class="nowrap"><a href="{{ $u }}"><b>#{{ $t->id }}</b></a></td>
                <td class="nowrap">{{ $t->contract_end->format('n/j/Y') }}<div class="help">{{ $t->contract_end->isPast() ? (int) $t->contract_end->diffInDays(today()).' days ago' : 'in '.(int) today()->diffInDays($t->contract_end).' days' }}</div></td>
                <td class="nowrap">@include('backend.partials.account-link', ['c' => $t->customer])</td><td>{{ $t->customer->name }}</td><td>{{ $t->plan?->name ?? '—' }}</td>
                <td>@if ($r)@include('backend.partials.pill', ['text' => 'Renewed', 'tone' => 'ok'])<div class="help">{{ $r->plan?->name }}</div>@else @include('backend.partials.pill', ['text' => 'Not renewed', 'tone' => 'warn'])@endif</td>
                <td class="nowrap">{{ $sent->isEmpty() ? 'None yet' : $sent->map(fn ($s) => $s->days_before.' days')->implode(', ') }}</td></tr>
        @empty <tr><td colspan="7" class="empty">No contracts end in this window.</td></tr> @endforelse</tbody>
    </table></div>
    @include('backend.partials.pager', ['p' => $terms])
    </div>
@endsection

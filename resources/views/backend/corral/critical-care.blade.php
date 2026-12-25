@extends('backend.layouts.app')

@section('crumb', 'Critical Care')

{{-- Customers flagged critical care (do not disconnect) and when each certification ends --}}
@section('content')
    @include('backend.partials.page-head', ['title' => 'Critical Care', 'sub' => 'Accounts flagged "'.config('corral.critical_care.flag').'" and when each certification ends. Customers are reminded '.config('corral.critical_care.remind_days').' days before; Leads are told when one ends. The flag stays on until someone renews or removes it.'])
    <div class="grid-4 stat-row">
        <div class="stat"><span>Flagged</span><strong>{{ number_format($counts['all']) }}</strong><small>critical care accounts</small></div>
        <div class="stat"><span>Ending Soon</span><strong>{{ number_format($counts['soon']) }}</strong><small>in the next {{ config('corral.critical_care.remind_days') }} days</small></div>
        <div class="stat"><span>Ended</span><strong>{{ number_format($counts['expired']) }}</strong><small>need a new certification</small></div>
        <div class="stat"><span>No End Date</span><strong>{{ number_format($counts['none']) }}</strong><small>flagged before dates were kept</small></div>
    </div>
    <div class="panel"><div class="panel-head"><h2>Accounts</h2><span class="muted">{{ number_format($flags->total()) }}</span></div>
        <div class="table-wrap"><table>
            <thead><tr><th>Account</th><th>Customer</th><th>Certified Until</th><th>Reminded</th><th>Renew</th></tr></thead>
            <tbody>@forelse ($flags as $f)
                <tr><td class="nowrap">@include('backend.partials.account-link', ['c' => $f->customer])</td><td>{{ $f->customer->name }}<div class="help">{{ $f->customer->phone }}</div></td>
                    <td class="nowrap">@if ($f->expires_on)@include('backend.partials.pill', ['text' => $f->expires_on->format('n/j/Y'), 'tone' => $f->expires_on->isPast() ? 'bad' : ($f->expires_on->lte(today()->addDays(config('corral.critical_care.remind_days'))) ? 'warn' : 'ok')])
                        <div class="help">{{ $f->expires_on->isPast() ? 'ended '.(int) $f->expires_on->diffInDays(today()).' days ago' : 'in '.(int) today()->diffInDays($f->expires_on).' days' }}</div>@else<span class="muted">Not set</span>@endif</td>
                    <td class="nowrap">{{ $f->reminded_on?->format('n/j/Y') ?? '—' }}</td>
                    <td><form method="post" action="{{ route('corral.critical-care.renew', $f) }}" class="form-row">@csrf<input type="date" name="expires_on" required aria-label="New end date for {{ $f->customer->account }}" min="{{ today()->addDay()->toDateString() }}"><button class="btn sm">Save</button></form></td></tr>
            @empty <tr><td colspan="5" class="empty">No critical care accounts.</td></tr> @endforelse</tbody>
        </table></div>
        @include('backend.partials.pager', ['p' => $flags])
    </div>
@endsection

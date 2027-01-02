@extends('backend.layouts.app')

@section('content')
    @include('backend.partials.page-head', ['title' => 'MSIDs & Promo Codes', 'sub' => 'Website links carry ?msid= and ?promo= (e.g. /checkout?msid=3001&promo=FALL25); orders keep them for reporting.'])
    {{-- Live promo codes ending soon, with how much each is used --}}
    @php
        $soonDays = (int) config('corral.promo_ending_days');
        $soon = $promos->filter(fn ($p) => $p->isLive() && $p->ends_on && $p->ends_on->lte(today()->addDays($soonDays)))->sortBy('ends_on');
        $recentUses = \App\Models\Customer::whereNotNull('promo_code')->where('created_at', '>=', now()->subDays(30))->selectRaw('upper(promo_code) as code, count(*) as n')->groupBy('code')->pluck('n', 'code');
    @endphp
    <div class="panel" id="ending-soon"><div class="panel-head"><h2>Promo Codes Ending Soon</h2><span class="muted">next {{ $soonDays }} days</span></div><div class="table-wrap"><table>
        <thead><tr><th>Code</th><th>Ends</th><th class="num">Days Left</th><th class="num">Used Last 30 Days</th><th class="num">Used in All</th><th>Of the Limit</th></tr></thead>
        <tbody>@forelse ($soon as $p)
            @php $used = (int) ($promoUses[$p->code] ?? 0); @endphp
            <tr class="click" data-href="{{ route('caboose.promos.edit', $p) }}"><td class="mono"><a href="{{ route('caboose.promos.edit', $p) }}"><b>{{ $p->code }}</b></a></td><td class="nowrap">{{ $p->ends_on->format('n/j/Y') }}</td>
                <td class="num">{{ (int) today()->diffInDays($p->ends_on) }}</td><td class="num">{{ number_format($recentUses[$p->code] ?? 0) }}</td><td class="num">{{ number_format($used) }}</td>
                <td>{{ $p->max_uses ? round($used / $p->max_uses * 100).'% of '.number_format($p->max_uses) : 'No limit' }}</td></tr>
        @empty <tr><td colspan="6" class="empty">No live promo code ends in the next {{ $soonDays }} days.</td></tr> @endforelse</tbody>
    </table></div></div>

    <div class="grid-2" style="align-items:start">
        <div class="panel"><div class="panel-head"><h2>MSIDs (Sales Channels)</h2><a class="btn sm cyan" href="{{ route('caboose.channels.create') }}">New MSID</a></div>
            <div class="table-wrap"><table><thead><tr><th>MSID</th><th>Channel</th><th>Type</th><th class="num">Orders</th><th>Last Order</th></tr></thead>
            <tbody>@foreach ($channels as $ch)<tr @class(['click', 'muted' => ! $ch->active]) data-href="{{ route('caboose.channels.edit', $ch) }}"><td class="mono"><a href="{{ route('caboose.channels.edit', $ch) }}">{{ $ch->msid }}</a></td><td>{{ $ch->name }}</td><td>{{ $ch->type }}</td><td class="num">{{ $orders[$ch->msid]->n ?? 0 }}</td><td>{{ isset($orders[$ch->msid]) ? \Illuminate\Support\Carbon::parse($orders[$ch->msid]->last_at)->format('n/j/Y') : '—' }}</td></tr>@endforeach</tbody></table></div>
        </div>
        <div class="panel"><div class="panel-head"><h2>Promo Codes</h2><a class="btn sm cyan" href="{{ route('caboose.promos.create') }}">New Promo Code</a></div>
            <div class="table-wrap"><table><thead><tr><th>Code</th><th>Description</th><th>Used On</th><th class="num">Amount</th><th>Dates</th><th class="num">Uses</th><th>Limits</th><th>Status</th></tr></thead>
            <tbody>@foreach ($promos as $p)<tr class="click" data-href="{{ route('caboose.promos.edit', $p) }}"><td class="mono"><a href="{{ route('caboose.promos.edit', $p) }}"><b>{{ $p->code }}</b></a></td><td>{{ $p->description }}</td><td>{{ $p->isShop() ? 'Shop checkout' : 'Sign-ups' }}</td><td class="num nowrap">{{ $p->isShop() ? $p->offLabel() : '$'.number_format($p->credit, 2).' credit' }}</td>
                <td class="help">{{ $p->starts_on?->format('n/j/y') ?? 'any' }} – {{ $p->ends_on?->format('n/j/y') ?? 'open' }}</td><td class="num">{{ number_format($promoUses[$p->code] ?? 0) }}@if ($p->max_uses !== null) <span class="help">of {{ number_format($p->max_uses) }}</span>@endif</td><td class="help">{{ $p->limitsLabel() }}</td>
                <td>@include('backend.partials.pill', ['text' => $p->isLive() ? 'Live' : ($p->usedUp() ? 'Used up' : 'Off'), 'tone' => $p->isLive() ? 'ok' : ''])</td></tr>@endforeach</tbody></table></div>
        </div>
        {{-- The same code used again with the same card or at the same address on another account --}}
        <div class="panel" id="promo-repeats"><div class="panel-head"><h2>Promo Codes Used Twice</h2><span class="muted">{{ $repeats->count() }}</span></div><div class="table-wrap"><table>
            <thead><tr><th>Code</th><th>Match</th><th>Accounts</th></tr></thead>
            <tbody>@forelse ($repeats as $r)
                <tr><td class="mono"><b>{{ $r['code'] }}</b></td><td class="nowrap">{{ $r['match'] }}<div class="help">{{ $r['what'] }}</div></td>
                    <td class="wrap">@foreach ($r['customers'] as $rc)@include('backend.partials.account-link', ['c' => $rc]) <span class="help">{{ $rc->name }} · {{ $rc->created_at->format('n/j/Y') }}</span>@if (! $loop->last)<br>@endif @endforeach</td></tr>
            @empty <tr><td colspan="3" class="empty">No promo code was used twice by the same card or address.</td></tr> @endforelse</tbody>
        </table></div></div>
    </div>
@endsection

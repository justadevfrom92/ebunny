@extends('backend.layouts.app')

@section('crumb', 'Referrals')

{{-- Refer a Friend: friends who signed up with a customer's code (My Account → Refer a Friend), and the stars it earned --}}
@section('content')
    @include('backend.partials.page-head', ['title' => 'Referrals', 'sub' => 'Friends who signed up with a customer\'s referral code.'.($rule ? ' The customer earns '.number_format($rule->stars).' stars once their friend\'s service is on.' : '').' Both get a $'.number_format(config('corral.referral_credit'), 2).' bill credit once the friend\'s service is on.'])

    <div class="grid-4 stat-row">
        <div class="stat"><span>Friends Referred</span><strong>{{ number_format($stats['friends']) }}</strong><small>all time</small></div>
        <div class="stat"><span>Service On</span><strong>{{ number_format($stats['active']) }}</strong><small>{{ $stats['friends'] ? round(100 * $stats['active'] / $stats['friends']) : 0 }}% of friends referred</small></div>
        <div class="stat"><span>Stars Given</span><strong>{{ number_format($stats['stars']) }}</strong><small>for referrals</small></div>
        <div class="stat"><span>Credits Given</span><strong>${{ number_format($stats['credits'], 2) }}</strong><small>to friends and referrers</small></div>
    </div>

    <div class="panel"><div class="panel-head"><h2>Top Referrers</h2><span class="muted">{{ $top->count() }}</span></div><div class="table-wrap"><table data-page="0">
        <thead><tr><th>Account</th><th>Customer</th><th>Code</th><th class="num">Friends</th><th class="num">Service On</th><th class="num">Credited</th><th>Tier</th><th>Next Tier</th></tr></thead>
        <tbody>@forelse ($top as $r)
            @php $tier = \App\Support\ReferralTiers::reached($r->credited); $nextTier = \App\Support\ReferralTiers::next($r->credited); @endphp
            <tr><td>@include('backend.partials.account-link', ['c' => $r])</td><td>{{ $r->name }}</td><td class="mono">{{ $r->referral_code }}</td>
                <td class="num">{{ $r->friends }}</td><td class="num">{{ $r->active_friends }}</td><td class="num">{{ $r->credited }}</td>
                <td>@if ($tier)@include('backend.partials.pill', ['text' => $tier['name'], 'tone' => 'ok'])@else — @endif</td>
                <td class="nowrap">{{ $nextTier ? $nextTier['name'].' in '.($nextTier['friends'] - $r->credited) : 'Top tier' }}</td></tr>
        @empty <tr><td colspan="8" class="empty">No referrals yet.</td></tr> @endforelse</tbody>
    </table></div></div>

    <div class="panel"><div class="panel-head"><h2>Referral Tiers</h2><span class="muted">bonus on top of the ${{ number_format(config('corral.referral_credit'), 0) }} per friend</span></div><div class="table-wrap"><table data-page="0">
        <thead><tr><th>Tier</th><th class="num">Friends With Service On</th><th class="num">One-Time Bonus Credit</th><th class="num">Customers There</th></tr></thead>
        <tbody>@php $counts = \App\Models\ReferralPayout::selectRaw('referrer_id, count(*) n')->groupBy('referrer_id')->pluck('n'); @endphp
            @foreach (\App\Support\ReferralTiers::all() as $i => $t)
            @php $nextAt = \App\Support\ReferralTiers::all()[$i + 1]['friends'] ?? PHP_INT_MAX; @endphp
            <tr><td><b>{{ $t['name'] }}</b></td><td class="num">{{ $t['friends'] }}+</td><td class="num">${{ number_format($t['bonus'], 2) }}</td><td class="num">{{ $counts->filter(fn ($n) => $n >= $t['friends'] && $n < $nextAt)->count() }}</td></tr>
        @endforeach</tbody>
    </table></div></div>

    <div class="panel"><div class="panel-head"><h2>Every Referral</h2><span class="muted">{{ number_format($items->total()) }}</span></div><div class="table-wrap"><table>
        <thead><tr><th>Friend's Account</th><th>Signed Up</th><th>Friend</th><th>Status</th><th>Referred By</th><th>Stars</th><th>Credit</th></tr></thead>
        <tbody>@forelse ($items as $f)
            @php $earned = $f->referrer && $rule ? \App\Models\StarEntry::where('customer_id', $f->referrer->id)->where('reason', $rule->label.' '.$f->account)->sum('stars') : 0; @endphp
            <tr><td class="nowrap">@include('backend.partials.account-link', ['c' => $f])</td><td class="nowrap">{{ $f->created_at->format('n/j/Y') }}</td><td>{{ $f->name }}</td>
                <td>@include('backend.partials.pill', ['text' => $f->status, 'tone' => $f->statusTone()])</td>
                <td>@if ($f->referrer)@include('backend.partials.account-link', ['c' => $f->referrer]) {{ $f->referrer->name }}@else<span class="mono">{{ $f->referred_by }}</span> <span class="help">(no customer has this code)</span>@endif</td>
                <td class="nowrap">{{ $earned ? number_format($earned).' given' : 'Not yet' }}</td>
                <td class="nowrap">@if ($payouts->has($f->id))Given {{ \Illuminate\Support\Carbon::parse($payouts[$f->id])->format('n/j/Y') }}@else Not yet @endif</td></tr>
        @empty <tr><td colspan="7" class="empty">No referrals yet.</td></tr> @endforelse</tbody>
    </table></div>
    @include('backend.partials.pager', ['p' => $items])
    </div>
@endsection

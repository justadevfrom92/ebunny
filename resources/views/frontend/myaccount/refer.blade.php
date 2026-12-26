@extends('frontend.layouts.main')
@section('title', 'Refer a Friend')
@section('heading', 'My Account')
@section('main')
<x-frontend.myaccount :c="$c" title="Refer a Friend">
  <div class="co-card">
    <p>Share your link. When a friend signs up with it, you both get a ${{ number_format(config('corral.referral_credit'), 0) }} bill credit once their service is on.</p>
    <div class="field"><label for="ref">Your referral link</label><input id="ref" readonly value="{{ url('checkout?ref='.$c->referral_code) }}" onfocus="this.select()"></div>
    <p class="muted-text">Code: <b>{{ $c->referral_code ?? '—' }}</b></p>
  </div>
  @php $credited = $paid->count(); $tier = \App\Support\ReferralTiers::reached($credited); $nextTier = \App\Support\ReferralTiers::next($credited); @endphp
  @if (\App\Support\ReferralTiers::all())
  <div class="co-card" style="margin-top:20px"><h3>Referral Rewards</h3>
    <p>{{ $tier ? 'You\'re '.$tier['name'].'.' : '' }} @if ($nextTier){{ $nextTier['friends'] - $credited }} more {{ Str::plural('friend', $nextTier['friends'] - $credited) }} with service on and you reach {{ $nextTier['name'] }}: a ${{ number_format($nextTier['bonus'], 0) }} bonus credit.@else You've reached the top tier. Thank you!@endif</p>
    <table class="price-table"><tbody>@foreach (\App\Support\ReferralTiers::all() as $t)<tr><td><b>{{ $t['name'] }}</b></td><td>{{ $t['friends'] }} friends</td><td>${{ number_format($t['bonus'], 0) }} bonus credit</td><td>{{ $credited >= $t['friends'] ? 'Reached' : '' }}</td></tr>@endforeach</tbody></table>
  </div>
  @endif
  <div class="co-card" style="margin-top:20px"><h3>Your Referrals</h3><table class="price-table"><tbody>
    @forelse ($referrals as $r)<tr><td>{{ $r->first_name }}</td><td>{{ $r->created_at->format('M j, Y') }}</td><td>{{ $r->status }}</td>
      <td>@if ($paid->has($r->id))${{ number_format($paid[$r->id], 2) }} credit given @else Credit when their service is on @endif</td></tr>
    @empty <tr><td>No referrals yet.</td></tr> @endforelse</tbody></table></div>
</x-frontend.myaccount>
@endsection

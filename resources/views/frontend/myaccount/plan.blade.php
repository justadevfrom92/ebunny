@extends('frontend.layouts.main')
@section('title', 'Current Plan & Renew')
@section('heading', 'My Account')
@section('main')
<x-frontend.myaccount :c="$c" title="Current Plan & Renew">
  <div class="co-card">
    <h3>{{ $c->plan?->name ?? 'No plan' }}</h3>
    <dl class="kv-site">
      <dt>Term</dt><dd>{{ $c->plan ? ($c->plan->term === 1 ? 'Month-to-month' : $c->plan->term.' months') : '—' }}</dd>
      <dt>Contract</dt><dd>{{ $term?->contract_start?->format('M j, Y') ?? '—' }} – {{ $term?->contract_end?->format('M j, Y') ?? '—' }}</dd>
      <dt>Early termination fee</dt><dd>{{ $c->plan?->etf ?? '—' }}</dd>
    </dl>
    @if ($pending)<p class="site-alert ok">Renewal scheduled: {{ $pending->plan?->name }} starting {{ $pending->contract_start?->format('M j, Y') }}.</p>@endif
    @if ($signed)<p class="muted-text">Contract signed {{ $signed->signed_at->setTimezone('America/Chicago')->format('M j, Y') }} by {{ $signed->signed_name }}.@if ($signedFile) <a href="{{ route('myaccount.documents.file', $signedFile) }}">Download the signed contract</a>@endif</p>@endif
  </div>
  @if ($toSign)
  <form method="post" action="{{ route('myaccount.contract.sign', $toSign->id) }}" class="co-card sign-card" style="margin-top:20px">@csrf
    <h3>Sign your contract</h3>
    <dl class="kv-site">
      <dt>Plan</dt><dd>{{ $toSign->plan?->name ?? '—' }}</dd>
      <dt>Contract</dt><dd>{{ $toSign->contract_start?->format('M j, Y') ?? 'Starts when your service starts' }} – {{ $toSign->contract_end?->format('M j, Y') ?? ($toSign->plan?->term === 1 ? 'month-to-month' : 'end of term') }}</dd>
      @if ($toSign->rate_2000)<dt>Average price</dt><dd>{{ number_format($toSign->rate_2000, 1) }}¢/kWh at 2,000 kWh</dd>@endif
      <dt>Early termination fee</dt><dd>{{ $toSign->plan?->etf ?: 'None' }}</dd>
    </dl>
    <div class="field"><label for="signed_name">Type your full name to sign</label><input id="signed_name" name="signed_name" required maxlength="120" autocomplete="name" value="{{ old('signed_name') }}"></div>
    <label class="check"><input type="checkbox" name="agree" value="1" required> I agree to this plan's Electricity Facts Label, Terms of Service and Your Rights as a Customer, and that typing my name is my signature</label>
    <button class="btn" style="margin-top:12px">Sign Contract</button>
  </form>
  @endif
  <div class="co-card" style="margin-top:20px"><h3>Renew or change your plan</h3>
    <form method="post" action="{{ route('myaccount.renew') }}">@csrf
      <div class="plan-pick">
        @forelse ($offers as $r)
          <label class="plan-option"><input type="radio" name="plan_id" value="{{ $r['plan']->id }}" required>
            <span><b>{{ $r['plan']->name }}</b><br><small>{{ $r['plan']->term }}-month fixed rate · ETF {{ $r['plan']->etf }}</small></span>
            <strong>{{ number_format($r['price'], 1) }}¢<small>/kWh</small></strong></label>
        @empty <p>No renewal offers right now. Call {{ config('brand.phone') }}.</p> @endforelse
      </div>
      @if ($offers->count())
        <label class="check" style="margin-top:16px"><input type="checkbox" name="agree" value="1" required> I agree to the new plan's Electricity Facts Label and Terms of Service</label>
        <button class="btn" style="margin-top:12px">Renew</button>
      @endif
    </form>
    <p class="muted-text">Prices are averages at 1,000 kWh a month, including delivery charges. Your new plan starts when your current contract ends.</p>
  </div>
</x-frontend.myaccount>
@endsection

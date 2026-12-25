@extends('frontend.layouts.main')
@section('title', 'Power Outages')
@section('heading', 'Power Outages')
@section('main')
{{-- ZIP outage lookup: known outages come from Lando → Outage Banner (its affected ZIPs) --}}
<div class="co-card outage-card">
  <h2>Is the power out?</h2>
  <p class="muted">Enter your ZIP code to see if there's a known outage in your area.</p>
  <form method="get" action="{{ route('outages') }}" class="outage-form">
    <div class="field"><label for="ozip">ZIP Code</label><input id="ozip" name="zip" inputmode="numeric" maxlength="5" required value="{{ $zip }}" autocomplete="postal-code"></div>
    <button class="btn">Check</button>
  </form>

  @if ($asked && ! $zip)
    <p class="err">Enter a 5-digit ZIP code.</p>
  @elseif ($outage)
    <div class="outage-result outage-yes" role="status">
      <h3>⚡ Yes, there's a known outage in {{ $zip }}</h3>
      <p><b>{{ $outage->title }}</b> {{ $outage->message }}</p>
      @if ($outage->link_url)<p><a href="{{ $outage->link_url }}">{{ $outage->link_label ?: 'Learn more' }}</a></p>@endif
      <p class="muted">Posted {{ $outage->created_at->setTimezone(config('corral.text_hours.timezone'))->format('g:i A \o\n M j') }}. You don't need to report it again.</p>
    </div>
  @elseif ($zip)
    <div class="outage-result outage-no" role="status">
      <h3>No known outage in {{ $zip }}</h3>
      @if ($market)
        <p>If your power is out, report it to your utility, <b>{{ $market->description }}</b>: they repair the lines and poles.@if ($market->phone) Call <a href="tel:{{ preg_replace('/\D/', '', $market->phone) }}">{{ $market->phone }}</a>.@endif</p>
      @else
        <p>We don't serve that ZIP code. If your power is out, contact your local utility.</p>
      @endif
    </div>
  @endif
  @if ($zip && $recent->isNotEmpty())
    <div class="outage-recent"><h3>Recent outages in {{ $zip }}</h3>
      <ul>@foreach ($recent as $r)
        <li><b>{{ $r->created_at->setTimezone(config('corral.text_hours.timezone'))->format('M j, g:i A') }}</b> to {{ $r->endedAt()->setTimezone(config('corral.text_hours.timezone'))->format($r->endedAt()->isSameDay($r->created_at) ? 'g:i A' : 'M j, g:i A') }} ({{ $r->lengthLabel() }}): {{ $r->title }}</li>
      @endforeach</ul>
      <p class="muted">Outages we posted in the last 90 days.</p></div>
  @elseif ($zip)
    <p class="muted" style="margin-top:16px">No outages posted for {{ $zip }} in the last 90 days.</p>
  @endif
</div>
@endsection

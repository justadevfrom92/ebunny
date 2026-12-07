@extends('frontend.layouts.main')
@section('title', 'Planned Maintenance')
@section('heading', 'Back soon')
@section('main')
{{-- Lando → Maintenance Mode: My Account and sign-up are paused for planned work --}}
<div class="co-card maintenance-card">
  <h2>We're doing some planned maintenance</h2>
  <p>{{ $m->message }}</p>
  @if ($m->ends_at)<p class="muted">We expect to be back by <b>{{ $m->ends_at->setTimezone(config('corral.text_hours.timezone'))->format('g:i A \o\n l, F j') }}</b> (Central time).</p>@endif
  <p class="muted">Your service isn't affected: your lights stay on. Need to report an outage? Call <a href="tel:{{ preg_replace('/\D/', '', config('brand.phone', '')) }}">{{ config('brand.phone') }}</a>.</p>
  <a class="btn" href="/">Back to the Website</a>
</div>
@endsection

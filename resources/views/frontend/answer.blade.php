@extends('frontend.layouts.main')
@section('title', $title)
@section('heading', $title)
@section('show-title', '1')
@section('main')
{{-- One-click answer from an email or text ("Did your order arrive?", "Was this fixed?") --}}
<section class="section"><div class="wrap narrow">
  <div class="co-card">
    @if ($ok)
      <div class="site-alert ok" role="status">{{ $message }}</div>
    @else
      <div class="site-alert error" role="alert">This link doesn't work anymore. Call us at {{ config('brand.phone') }} and we'll help.</div>
    @endif
    <p><a class="btn" href="{{ route('myaccount.dashboard') }}">Go to My Account</a></p>
  </div>
</div></section>
@endsection

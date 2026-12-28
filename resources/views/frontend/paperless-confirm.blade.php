@extends('frontend.layouts.main')
@section('title', 'Paperless Billing')
@section('heading', 'Paperless Billing')
@section('show-title', '1')
@section('main')
<section class="section"><div class="wrap narrow">
  <div class="co-card">
    @if ($ok)
      <div class="site-alert ok" role="status"><b>Paperless Billing is on.</b> Your bills will come to {{ $email }}.</div>
    @elseif ($already)
      <div class="site-alert ok" role="status">Paperless Billing is already on. Your bills come to {{ $email }}.</div>
    @else
      <div class="site-alert error" role="alert">This link doesn't work anymore. The email on the account may have changed. Sign in to My Account and turn on Paperless Billing again to get a new link.</div>
    @endif
    <p><a class="btn" href="{{ route('myaccount.products') }}">Go to My Account</a></p>
  </div>
</div></section>
@endsection

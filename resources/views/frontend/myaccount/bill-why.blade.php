@extends('frontend.layouts.main')
@section('title', 'Why My Bill Changed')
@section('heading', 'My Account')
@section('main')
<x-frontend.myaccount :c="$c" :title="$x['direction'] === 'higher' ? 'Why is my bill higher?' : ($x['direction'] === 'lower' ? 'Why is my bill lower?' : 'My bill')">
  <div class="co-card">
    <div class="bw-nav">
      @if ($x['prev'])<a href="{{ route('myaccount.bill.why', $x['prev']) }}">← {{ $x['prev']->billed_on->format('M j, Y') }} bill</a>@endif
      <a href="{{ route('myaccount.bill.pdf', $x['bill']) }}" target="_blank" rel="noopener">View this bill's PDF</a>
      @if ($next)<a href="{{ route('myaccount.bill.why', $next) }}">{{ $next->billed_on->format('M j, Y') }} bill →</a>@endif
    </div>
    @include('partials.bill-why', ['x' => $x])
    <p class="muted" style="margin-top:16px">Questions about this bill? <a href="{{ route('myaccount.support') }}">Contact us</a> or call {{ config('brand.phone') }}.</p>
  </div>
  <p><a href="{{ route('myaccount.bills') }}">← All bills</a></p>
</x-frontend.myaccount>
@endsection

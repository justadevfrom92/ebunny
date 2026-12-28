@extends('frontend.layouts.main')
@section('title', 'Payment Methods')
@section('heading', 'My Account')
@section('main')
<x-frontend.myaccount :c="$c" title="Payment Methods">
  <div class="co-card">
    @forelse ($methods as $m)
      <div class="ma-line"><span><b>{{ $m->label() }}</b>@if ($m->expires) <small>exp {{ $m->expires }}</small>@endif @if ($m->autopay) <span class="pill-on">AutoPay</span>@endif</span>
        <span class="ma-actions">
          @unless ($m->autopay)<form method="post" action="{{ route('myaccount.methods.default', $m) }}">@csrf<button class="link">Use for AutoPay</button></form>@endunless
          <form method="post" action="{{ route('myaccount.methods.remove', $m) }}">@csrf @method('delete')<button class="link">Remove</button></form>
        </span></div>
    @empty <p>No saved payment methods.</p> @endforelse
    <p class="site-alert" style="margin-top:16px">{{ $cards ? 'Adding cards online is being connected to our card processor.' : 'Adding a new card or bank account online isn\'t available yet.' }} Call {{ config('brand.phone') }} to add one.</p>
  </div>
  @if ($methods->contains('autopay', true))
  @php $daysBefore = (int) $c->autopay_days_before; $due = \App\Support\BillingChoices::nextDue($c); @endphp
  <div class="co-card" id="autopay-day" style="margin-top:20px"><h3>When AutoPay Runs</h3>
    <form method="post" action="{{ route('myaccount.autopay-days') }}">@csrf @method('put')
      <div class="field"><label for="ap-days">Pay my bill</label><select id="ap-days" name="autopay_days_before">
        @foreach (config('billing.autopay_days_before') as $d)<option value="{{ $d }}" @selected($daysBefore === $d)>{{ $d === 0 ? 'On the due date' : $d.' '.Str::plural('day', $d).' before the due date' }}</option>@endforeach
      </select></div>
      @if ($due)<p class="muted-text">Your next bill is due {{ $due->format('l, F j') }}{{ $daysBefore ? ', so AutoPay runs '.$due->copy()->subDays($daysBefore)->format('l, F j') : '' }}.</p>@endif
      <button class="btn">Save</button>
    </form>
    @if ($due && \App\Support\Feature::on('skip_autopay'))
      <div class="ap-skip" id="skip-autopay">
        @if (\App\Support\BillingChoices::autopaySkipped($c, $due))
          <p class="site-alert"><b>AutoPay is skipped for the bill due {{ $due->format('F j') }}.</b> Please pay that bill another way. AutoPay picks up again with your next bill.</p>
          <form method="post" action="{{ route('myaccount.autopay-unskip') }}">@csrf @method('delete')<button class="btn btn-outline">Undo the Skip</button></form>
        @else
          <p class="muted-text">Need to pay the bill due {{ $due->format('F j') }} a different way? You can skip AutoPay for that one bill.</p>
          <form method="post" action="{{ route('myaccount.autopay-skip') }}">@csrf<button class="btn btn-outline">Skip AutoPay for This Bill</button></form>
        @endif
      </div>
    @endif
  </div>
  @endif
</x-frontend.myaccount>
@endsection

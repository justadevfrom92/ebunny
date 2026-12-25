@extends('frontend.layouts.main')
@section('title', 'Payment Arrangement')
@section('heading', 'My Account')
@section('main')
<x-frontend.myaccount :c="$c" title="Payment Arrangement">
  @if ($plan)
    <div class="co-card"><h3>Your payment arrangement</h3>
      <p>${{ number_format((float) $plan->total, 2) }} in {{ $plan->installments->count() }} payments. While it's on track, we won't send past-due notices for this balance.</p>
      <table class="price-table"><thead><tr><th>Payment</th><th>Due</th><th>Amount</th><th>Status</th></tr></thead><tbody>
        @foreach ($plan->installments as $i)<tr><td>{{ $i->number }}</td><td>{{ $i->due_on->format('M j, Y') }}</td><td>${{ number_format((float) $i->amount, 2) }}</td><td>{{ $i->paid_at ? 'Paid' : ($i->due_on->isPast() ? 'Past due' : 'Upcoming') }}</td></tr>@endforeach
      </tbody></table>
      <div class="ma-actions" style="margin-top:12px"><a class="btn" href="{{ route('myaccount.pay') }}">Make a Payment</a></div>
    </div>
  @elseif ($why)
    <div class="co-card"><h3>Payment arrangement</h3><p>{{ $why }}</p></div>
  @else
    <form method="post" action="{{ route('myaccount.arrangement.store') }}" class="co-card">@csrf
      <h3>Split your balance into payments</h3>
      <p>Your balance is <b>${{ number_format((float) $c->balance, 2) }}</b>. Pick how many payments. The first is due {{ $first->format('M j, Y') }}, then one a month. Keep paying your new bills as they come too.</p>
      <div class="plan-pick">
        @foreach ($options as $n => $each)
          <label class="plan-option"><input type="radio" name="installments" value="{{ $n }}" required @checked(old('installments') == $n)>
            <span><b>{{ $n }} payments</b><br><small>{{ $first->format('M j') }} to {{ $first->copy()->addMonthsNoOverflow($n - 1)->format('M j, Y') }}</small></span>
            <strong>${{ number_format($each, 2) }}<small>/payment</small></strong></label>
        @endforeach
      </div>
      <label class="check" style="margin-top:16px"><input type="checkbox" name="agree" value="1" required> I agree to make these payments on time. If I miss one, the full balance is due.</label>
      <button class="btn" style="margin-top:12px">Set Up Arrangement</button>
    </form>
  @endif
</x-frontend.myaccount>
@endsection

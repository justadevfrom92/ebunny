@extends('frontend.layouts.main')
@section('title', 'View Bills')
@section('heading', 'My Account')
@section('main')
<x-frontend.myaccount :c="$c" title="View Bills">
  {{-- Pick your due date: the day of the month bills are due --}}
  @php $next = \App\Support\BillingChoices::nextDue($c); $moved = \App\Support\BillingChoices::movedNote($c); @endphp
  <form method="post" action="{{ route('myaccount.due-day') }}" class="co-card" style="margin-bottom:20px" id="due-date">@csrf @method('put')
    <h3>Bill Due Date</h3>
    <p class="muted" style="margin:0 0 12px">@if ($next)Your next bill is due <b>{{ $next->format('l, F j') }}</b>.@if ($moved) {{ $moved }}.@endif @endif Pick the day of the month that works best for you.</p>
    <div class="form-3">
      <div class="field"><label for="bill_due_day">Due on</label><select id="bill_due_day" name="day">
        @foreach (range(1, 28) as $d)<option value="{{ $d }}" @selected((int) old('day', $c->bill_due_day ?? $c->due_date?->day) === $d)>{{ \App\Support\BillingChoices::dayLabel($d) }} of each month</option>@endforeach
      </select></div>
    </div>
    @error('day')<p class="err">{{ $message }}</p>@enderror
    <button class="btn" style="margin-top:16px">Save Due Date</button>
    <p class="muted" style="margin:12px 0 0">A due date on a weekend or holiday moves to the next business day.</p>
  </form>
  {{-- Due date reminder: a text (or email) N days before the bill is due; not needed on AutoPay --}}
  @unless ($c->autopay)
  <form method="post" action="{{ route('myaccount.due-reminder') }}" class="co-card" style="margin-bottom:20px" id="due-reminder">@csrf @method('put')
    <h3>Due Date Reminder</h3>
    <div class="form-3">
      <div class="field"><label for="due_days">Remind me</label><select id="due_days" name="days">
        <option value="">No reminder</option>
        @foreach (config('billing.due_reminder_choices') as $d)<option value="{{ $d }}" @selected((int) old('days', $c->due_reminder_days) === $d)>{{ $d }} {{ str('day')->plural($d) }} before it's due</option>@endforeach
      </select></div>
    </div>
    @error('days')<p class="err">{{ $message }}</p>@enderror
    <button class="btn" style="margin-top:16px">Save Reminder</button>
  </form>
  @endunless
  {{-- More time to pay: one bill's due date pushed back once a year --}}
  @php $ext = \App\Support\PaymentExtensions::bill($c); $whyNot = \App\Support\PaymentExtensions::whyNot($c); @endphp
  @if ($ext && (float) $c->balance > 0)
  <div class="co-card" style="margin-bottom:20px" id="more-time">
    <h3>Need More Time to Pay?</h3>
    @if ($whyNot)
      <p class="muted" style="margin:0">{{ $whyNot }}</p>
    @else
      <p style="margin:0 0 12px">Move your bill of <b>${{ number_format((float) $c->balance, 2) }}</b> from {{ $ext->due_on->format('l, F j') }} to <b>{{ \App\Support\PaymentExtensions::newDue($c)->format('l, F j') }}</b>, once in {{ config('billing.extension.once_per_days') }} days. No fee.</p>
      <form method="post" action="{{ route('myaccount.more-time') }}" data-confirm="Move your due date to {{ \App\Support\PaymentExtensions::newDue($c)->format('F j') }}?">@csrf <button class="btn">Move My Due Date</button></form>
    @endif
    @error('more_time')<p class="err">{{ $message }}</p>@enderror
  </div>
  @endif
  <div class="co-card"><h3>Bills</h3><div class="ma-table"><table class="price-table">
    <thead><tr><th>Bill Date</th><th>Period</th><th>Usage</th><th>Amount</th><th>Due</th><th>Status</th><th class="num">Bill</th></tr></thead>
    <tbody>@forelse ($bills as $i => $b)
      @php $before = $bills[$i + 1] ?? null; $diff = $before ? round($b->amount - $before->amount, 2) : 0; @endphp
      <tr><td>{{ $b->billed_on->format('M j, Y') }}</td><td>{{ $b->period_start?->format('n/j') }}–{{ $b->period_end?->format('n/j') }}</td><td>{{ number_format($b->kwh) }} kWh</td>
        <td>${{ number_format($b->amount, 2) }}@if ($before && abs($diff) >= 0.01)<br><a class="why-link" href="{{ route('myaccount.bill.why', $b) }}">Why is it ${{ number_format(abs($diff), 2) }} {{ $diff > 0 ? 'higher' : 'lower' }}?</a>@endif</td><td>{{ $b->due_on?->format('M j') }}</td><td>{{ $b->paid_on ? 'Paid '.$b->paid_on->format('n/j') : 'Open' }}</td>
        <td class="num"><a class="pdf-link" href="{{ route('myaccount.bill.pdf', $b) }}" target="_blank" rel="noopener" aria-label="View PDF of the {{ $b->billed_on->format('F j, Y') }} bill (opens in a new tab)">@include('frontend.myaccount._pdf-icon') View PDF</a></td></tr>
    @empty <tr><td colspan="7">No bills yet.</td></tr> @endforelse</tbody></table></div></div>
  <div class="co-card" style="margin-top:20px"><h3>Payments</h3><div style="overflow-x:auto"><table class="price-table">
    <thead><tr><th>Date</th><th>Amount</th><th>Method</th><th>Status</th><th>Confirmation</th></tr></thead>
    <tbody>@forelse ($payments as $p)
      <tr><td>{{ $p->paid_on?->format('M j, Y') }}</td><td>${{ number_format($p->amount, 2) }}</td><td>{{ $p->method }}</td><td>{{ $p->status }}</td><td>{{ $p->confirmation ?? $p->reference }}</td></tr>
    @empty <tr><td colspan="5">No payments yet.</td></tr> @endforelse</tbody></table></div></div>
</x-frontend.myaccount>
@endsection

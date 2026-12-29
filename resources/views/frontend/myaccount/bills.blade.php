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
    @php $dueLeft = \App\Support\DueDayLimit::left($c); @endphp
    <p class="muted" style="margin:12px 0 0">Due date changes left this year: <b>{{ $dueLeft }}</b></p>
    @if ($dueLeft > 0)<button class="btn" style="margin-top:16px">Save Due Date</button>@endif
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
  {{-- Deposit: how many on-time bills in a row so far, and about when it comes back if that keeps up --}}
  @if ((float) $c->deposit_held > 0)
    @php $dOn = \App\Support\DepositRefunds::onTime($c); $dNeed = \App\Support\DepositRefunds::needed(); $dOpen = \App\Support\DepositRefunds::open($c); $dNext = \App\Support\BillingChoices::nextDue($c) ?? $c->due_date; @endphp
    <div class="co-card" style="margin-bottom:20px" id="deposit">
      <h3>Your Deposit</h3>
      <p style="margin:0 0 12px">We're holding a <b>${{ number_format((float) $c->deposit_held, 2) }}</b> deposit. It comes back after {{ $dNeed }} bills in a row paid by the due date.</p>
      <div class="dep-meter" role="img" aria-label="{{ min($dOn, $dNeed) }} of {{ $dNeed }} on-time bills">@for ($i = 1; $i <= $dNeed; $i++)<span @class(['on' => $i <= $dOn])></span>@endfor</div>
      <p class="muted" style="margin:8px 0 0">
        @if ($dOpen)Your deposit refund is {{ $dOpen->status === 'approved' ? 'approved and on its way' : 'being reviewed' }}.
        @elseif ($dOn >= $dNeed)You've paid {{ $dOn }} bills on time in a row, so your deposit qualifies to come back.
        @else{{ $dOn }} of {{ $dNeed }} so far.@if ($dNext) Keep paying by the due date and it comes back after your bill due around <b>{{ $dNext->copy()->addMonthsNoOverflow($dNeed - $dOn - 1)->format('F Y') }}</b>.@endif
        @endif</p>
    </div>
  @endif
  {{-- A credit balance: ask for it back (unless a balance refund is already open) --}}
  @php $creditOpen = \App\Models\Refund::where('customer_id', $c->id)->where('kind', 'balance')->whereIn('status', ['requested', 'approved'])->exists(); @endphp
  @if ((float) $c->balance < 0 && ! $creditOpen)
    <div class="co-card" style="margin-bottom:20px" id="credit-refund"><h3>Your Credit</h3>
      <p>Your account has a <b>${{ number_format(abs((float) $c->balance), 2) }}</b> credit. It pays your next bills, or you can have it sent back to you.</p>
      <form method="post" action="{{ route('myaccount.credit-refund') }}" class="form-2">@csrf
        <div class="field"><label for="cr-method">Send it by</label><select id="cr-method" name="method"><option value="Check">Check to {{ $c->billing_street ?: $c->address }}</option><option value="Card">Back to my card</option></select></div>
        <div class="field" style="align-self:end"><button class="btn">Refund My Credit</button></div>
      </form>
      @error('method')<p class="err">{{ $message }}</p>@enderror
    </div>
  @endif
  {{-- Refunds: where each one is (requested, approved, sent) --}}
  @php $refunds = \App\Models\Refund::where('customer_id', $c->id)->latest('id')->limit(5)->get(); @endphp
  @if ($refunds->isNotEmpty())
    <div class="co-card" style="margin-bottom:20px" id="refunds"><h3>Refunds</h3>
      @foreach ($refunds as $r)
        @php $steps = [['Requested', $r->created_at], ['Approved', $r->status === 'rejected' ? null : $r->decided_at], ['Sent', $r->paid_at]]; @endphp
        <div class="refund-row">
          <p style="margin:0 0 6px"><b>${{ number_format($r->amount, 2) }}</b> {{ $r->kind === 'deposit' ? 'deposit refund' : 'credit balance refund' }} by {{ strtolower($r->method) }}</p>
          @if ($r->status === 'rejected')
            <p class="muted" style="margin:0">Not approved{{ $r->decided_at ? ' on '.$r->decided_at->format('M j, Y') : '' }}. Questions? Call {{ config('brand.phone') }}.</p>
          @else
            <ol class="refund-steps">@foreach ($steps as [$sLabel, $sAt])<li @class(['done' => (bool) $sAt])><span>{{ $sLabel }}</span>{{ $sAt ? $sAt->format('M j, Y') : '' }}</li>@endforeach</ol>
          @endif
        </div>
      @endforeach
    </div>
  @endif
  <div class="co-card"><h3>Bills</h3><div class="ma-table"><table class="price-table">
    <thead><tr><th>Bill Date</th><th>Period</th><th>Usage</th><th>Amount</th><th>Due</th><th>Status</th><th class="num">Bill</th></tr></thead>
    <tbody>@forelse ($bills as $i => $b)
      @php $before = $bills[$i + 1] ?? null; $diff = $before ? round($b->amount - $before->amount, 2) : 0; @endphp
      <tr><td>{{ $b->billed_on->format('M j, Y') }}</td><td>{{ $b->period_start?->format('n/j') }}–{{ $b->period_end?->format('n/j') }}</td><td>{{ number_format($b->kwh) }} kWh</td>
        <td>${{ number_format($b->amount, 2) }}@if ($before && abs($diff) >= 0.01)<br><a class="why-link" href="{{ route('myaccount.bill.why', $b) }}">Why is it ${{ number_format(abs($diff), 2) }} {{ $diff > 0 ? 'higher' : 'lower' }}?</a>@endif</td><td>{{ $b->due_on?->format('M j') }}</td><td>{{ $b->paid_on ? 'Paid '.$b->paid_on->format('n/j') : 'Open' }}</td>
        <td class="num"><a class="pdf-link" href="{{ route('myaccount.bill.pdf', $b) }}" target="_blank" rel="noopener" aria-label="View PDF of the {{ $b->billed_on->format('F j, Y') }} bill (opens in a new tab)">@include('frontend.myaccount._pdf-icon') View PDF</a></td></tr>
      @if ($bm = \App\Models\BillMessage::forBill($b))<tr class="bill-msg-row"><td colspan="7"><span class="bill-msg">{{ $bm->body }}</span></td></tr>@endif
    @empty <tr><td colspan="7">No bills yet.</td></tr> @endforelse</tbody></table></div></div>
  <div class="co-card" style="margin-top:20px"><div class="card-head-row"><h3>Payments</h3>
    <span class="ma-actions"><a class="pdf-link" href="{{ route('myaccount.payment-history') }}" target="_blank" rel="noopener">@include('frontend.myaccount._pdf-icon') Payment History (12 months)</a>
      <a class="pdf-link" href="{{ route('myaccount.payment-history', ['months' => 24]) }}" target="_blank" rel="noopener">24 months</a></span></div>
    <p class="muted" style="margin:0 0 12px">A PDF of your bills and payments, showing which were paid on time, for a landlord or lender.</p><div style="overflow-x:auto"><table class="price-table">
    <thead><tr><th>Date</th><th>Amount</th><th>Method</th><th>Status</th><th>Confirmation</th></tr></thead>
    <tbody>@forelse ($payments as $p)
      <tr><td>{{ $p->paid_on?->format('M j, Y') }}</td><td>${{ number_format($p->amount, 2) }}</td><td>{{ $p->method }}</td><td>{{ $p->status }}</td><td>{{ $p->confirmation ?? $p->reference }}</td></tr>
    @empty <tr><td colspan="5">No payments yet.</td></tr> @endforelse</tbody></table></div></div>
</x-frontend.myaccount>
@endsection

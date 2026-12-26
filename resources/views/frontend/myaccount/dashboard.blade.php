@extends('frontend.layouts.main')
@section('title', 'Dashboard')
@section('heading', 'My Account')
@section('main')
<x-frontend.myaccount :c="$c" title="Dashboard">
  <div class="ma-cards">
    <div class="ma-stat"><span>Current Balance</span><strong>${{ number_format($c->balance, 2) }}</strong><small>{{ $c->due_date ? 'Due '.$c->due_date->format('M j, Y') : 'Nothing due' }}</small>
      <a class="btn btn-block" href="{{ route('myaccount.pay') }}">Pay Bill</a></div>
    <div class="ma-stat"><span>Plan</span><strong class="sm">{{ $c->plan?->name ?? '—' }}</strong>
      <small>@if ($term?->contract_end)Contract ends {{ $term->contract_end->format('M j, Y') }}@else{{ $c->status }}@endif</small>
      <a class="btn btn-outline btn-block" href="{{ route('myaccount.plan') }}">Plan & Renewal</a></div>
    <div class="ma-stat"><span>Rewards</span><strong>{{ number_format($c->stars) }} ★</strong><small>stars to spend</small>
      <a class="btn btn-outline btn-block" href="{{ route('myaccount.rewards') }}">Redeem</a></div>
  </div>
  @if ($pastDue = \App\Support\PastDue::bill($c))
    @php $pdSteps = \App\Support\PastDue::timeline($pastDue); $offOn = $pdSteps->firstWhere('kind', 'disconnect')['date']; @endphp
    <div class="co-card pd-card" style="margin-bottom:20px">
      <h3>Your account is past due</h3>
      <p>Your bill due {{ $pastDue->due_on->format('M j, Y') }} hasn't been paid. Your balance is <b>${{ number_format((float) $c->balance, 2) }}</b>.
        Pay before <b>{{ $offOn->format('M j, Y') }}</b> to keep your service on.</p>
      <ol class="pd-steps">@foreach ($pdSteps->where('kind', '!=', 'queue') as $st)
        <li @class(['done' => $st['done'] && $st['kind'] !== 'disconnect', 'off' => $st['kind'] === 'disconnect'])><span>{{ $st['date']->format('M j') }}</span> {{ $st['kind'] === 'disconnect' ? 'Service may be disconnected on or after this date' : $st['label'] }}</li>
      @endforeach</ol>
      <div class="ma-actions" style="margin-top:12px"><a class="btn" href="{{ route('myaccount.pay') }}">Pay Now</a> <a class="btn btn-outline" href="{{ route('myaccount.arrangement') }}">Set up a payment arrangement</a></div>
    </div>
  @endif
  {{-- Getting service started: where the switch or move-in is (App\Support\ServiceOrder) --}}
  @php $order = \App\Support\ServiceOrder::for($c); @endphp
  @if (\App\Support\ServiceOrder::showCustomer($order))
    <div class="co-card" style="margin-bottom:20px" id="service-order"><h3>{{ $order['kind'] === 'Move-in' ? 'Your Move-in' : 'Your Switch to '.config('brand.name') }}</h3>
      <p style="margin:0 0 12px">@if ($order['current'] === 'bill')Your service is on. Your first bill comes about 30 days after it started.
        @elseif ($order['current'] === 'credit'){{ $c->status === 'Pending - Deposit Due' ? 'We need your deposit before your utility can start your service.' : 'We\'re finishing your credit check. Then we ask your utility to start your service.' }}
        @elseif ($order['start'] && $order['start']->gte(today()))We've asked your utility to start your service on <b>{{ $order['start']->format('l, F j') }}</b>.{{ $order['kind'] === 'Switch' ? ' Your lights stay on the whole time.' : '' }}
        @else We're getting your service ready.{{ $order['kind'] === 'Switch' ? ' Your lights stay on the whole time.' : '' }}@endif</p>
      <ol class="order-track">@foreach ($order['steps'] as $st)
        <li @class(['done' => $st['done'], 'now' => $order['current'] === $st['key']])><b>{{ $st['key'] === 'sent' ? 'Sent to your utility' : ($st['key'] === 'confirmed' ? 'Utility confirmed' : $st['label']) }}</b>
          <span>@if ($st['key'] === 'credit' && ! $st['done']){{ $c->status === 'Pending - Deposit Due' ? 'Deposit needed' : 'Checking' }}@elseif ($st['date'] && ($st['done'] || $st['date']->gte(today()))){{ ($st['done'] ? '' : 'About ').$st['date']->format('M j') }}@endif</span></li>
      @endforeach</ol>
      @if (\App\Support\MoveDate::changeable($c, $order))
        @php $md = config('billing.move_date'); @endphp
        <form method="post" action="{{ route('myaccount.move-date') }}" class="move-date" id="move-date">@csrf @method('put')
          <p style="margin:12px 0 6px">{{ $c->requested_start ? 'Your '.($order['kind'] === 'Move-in' ? 'move-in' : 'start').' date: '.$c->requested_start->format('l, F j').'.' : 'Pick the date you want service to start.' }} It can still be changed until we send your order to your utility.</p>
          <div class="field"><label for="md-date">{{ $order['kind'] === 'Move-in' ? 'Move-in date' : 'Start date' }}</label>
            <input id="md-date" name="requested_start" type="date" required min="{{ today()->addDays($md['min_days'])->toDateString() }}" max="{{ today()->addDays($md['max_days'])->toDateString() }}" value="{{ old('requested_start', $c->requested_start?->toDateString()) }}"></div>
          @error('requested_start')<p class="site-alert" role="alert">{{ $message }}</p>@enderror
          <button class="btn">Change Date</button>
        </form>
      @endif
    </div>
  @endif
  @php $properties = auth('customer')->user()->properties(); @endphp
  @if ($properties->count() > 1)
    <div class="co-card" style="margin-bottom:20px"><h3>Your {{ auth('customer')->user()->type === 'Residential' ? 'Accounts' : 'Properties' }}</h3>
      <div class="ma-table"><table class="price-table">
        <thead><tr><th>Property</th><th>Account</th><th>Plan</th><th class="num">Balance</th><th>Due</th><th></th></tr></thead>
        <tbody>@foreach ($properties as $p)
          <tr @class(['on' => $p->is($c)])><td>{{ $p->propertyLabel() }}</td><td>{{ $p->account }}</td><td>{{ $p->plan?->name ?? '—' }}</td><td class="num">${{ number_format($p->balance, 2) }}</td><td>{{ $p->due_date?->format('M j') ?? '—' }}</td>
            <td class="ma-actions">@unless ($p->is($c))<form method="post" action="{{ route('myaccount.property', $p->account) }}">@csrf<button class="link">View</button></form>@endunless
              <form method="post" action="{{ route('myaccount.property', $p->account) }}">@csrf<input type="hidden" name="to" value="pay"><button class="link">Pay</button></form></td></tr>
        @endforeach</tbody>
        <tfoot><tr><td colspan="3"><b>Total</b></td><td class="num"><b>${{ number_format($properties->sum('balance'), 2) }}</b></td><td colspan="2"></td></tr></tfoot>
      </table></div>
      <p style="margin:12px 0 0"><a class="pdf-link" href="{{ route('myaccount.statement') }}" target="_blank" rel="noopener">@include('frontend.myaccount._pdf-icon') Combined Statement (all {{ $properties->count() }})</a></p>
    </div>
  @endif
  <div class="ma-row">
    <div class="co-card"><h3>Last Bill</h3>
      @if ($lastBill)<p>{{ $lastBill->billed_on->format('M j, Y') }} · {{ number_format($lastBill->kwh) }} kWh · <b>${{ number_format($lastBill->amount, 2) }}</b></p>@php $lbPrev = $lastBill->previous(); $lbDiff = $lbPrev ? round($lastBill->amount - $lbPrev->amount, 2) : 0; @endphp
        @if ($lbPrev && abs($lbDiff) >= 0.01)<a href="{{ route('myaccount.bill.why', $lastBill) }}">Why is it ${{ number_format(abs($lbDiff), 2) }} {{ $lbDiff > 0 ? 'higher' : 'lower' }} than last month?</a><br>@endif
        <a href="{{ route('myaccount.bills') }}">View all bills</a>
      @else<p>Your first bill will show here.</p>@endif
    </div>
    <div class="co-card"><h3>Services</h3>
      <ul class="ma-services">
        @foreach (['AutoPay' => 'autopay', 'Paperless Billing' => 'paperless-billing', 'Peak Perks' => 'peak-perks'] as $label => $slug)
          <li><a href="{{ route('myaccount.products') }}#{{ $slug }}">{{ $label }}</a> <span @class(['pill-on' => $c->hasProduct($label), 'pill-off' => ! $c->hasProduct($label)])>{{ $c->hasProduct($label) ? 'On' : 'Off' }}</span></li>
        @endforeach
      </ul>
      <a href="{{ route('myaccount.products') }}">All products</a>
    </div>
  </div>
  {{-- AutoPay suggestion: paying on time by hand with a saved card (config billing.autopay_nudge) --}}
  @if (\App\Support\AutoPayNudge::fits($c))
    <div class="co-card" style="margin-top:20px" id="try-autopay"><h3>Thanks for Paying on Time</h3>
      <p style="margin:0 0 12px">You've paid your last {{ \App\Support\DepositRefunds::onTime($c) }} bills by the due date. With AutoPay, your saved card pays each bill on its due date, so there's nothing to remember.</p>
      <a class="btn btn-outline" href="{{ route('myaccount.products') }}#autopay">Turn On AutoPay</a>
    </div>
  @endif
  {{-- Prepaid: funds left and about how many days they last at recent use --}}
  @if ($c->prepaid)
    @php $pp = \App\Support\Prepaid::status($c); @endphp
    <div class="co-card est-card" style="margin-top:20px" id="prepaid"><h3>Prepaid Balance</h3>
      <div class="est-row"><strong>${{ number_format($pp['funds'], 2) }}</strong>
        <p>@if ($pp['days'] !== null)About <b>{{ $pp['days'] }} {{ str('day')->plural($pp['days']) }}</b> of electricity at your recent use (${{ number_format($pp['per_day'], 2) }} a day).@else We'll show how long it lasts once we have a few days of meter reads.@endif
</p></div>
      <a class="btn" href="{{ route('myaccount.pay') }}" style="margin-top:12px">Add Funds</a>
      <form method="post" action="{{ route('myaccount.prepaid-alert') }}" class="form-3" style="margin-top:12px">@csrf @method('put')
        <div class="field"><label for="pp_days">Tell me when this many days are left</label><select id="pp_days" name="days">
          @foreach ([1, 2, 3, 5, 7, 10, 14] as $d)<option value="{{ $d }}" @selected(\App\Support\Prepaid::alertDays($c) === $d)>{{ $d }} {{ str('day')->plural($d) }}</option>@endforeach
        </select></div>
        <div class="field"><button class="btn">Save</button></div>
      </form>
    </div>
  @endif
  {{-- Next bill estimate: usage since the last bill, at this pace for a full period, run through the bill's own charges at today's rates --}}
  @if ($est = \App\Support\BillShock::project($c))
    <div class="co-card est-card" style="margin-top:20px"><h3>Next Bill Estimate</h3>
      <div class="est-row"><strong>${{ number_format($est['projected'], 2) }}</strong>
        <p>You've used <b>{{ number_format($est['used']) }} kWh</b> in {{ $est['days'] }} days since {{ $est['since']->format('M j') }} ({{ number_format($est['per_day'], 1) }} kWh a day).
          At this pace that's about <b>{{ number_format($est['kwh']) }} kWh</b> for a {{ $est['cycle'] }}-day bill, at your plan's current price with delivery charges and taxes.
          @if ($est['usual'] > 0)Your last {{ min(3, $c->bills()->count()) }} bills averaged ${{ number_format($est['usual'], 2) }}.@endif
          @if ($c->budget_amount)<br>{!! $est['projected'] > $c->budget_amount ? 'That\'s <b>over</b> your $'.number_format($c->budget_amount).' budget.' : 'That\'s within your $'.number_format($c->budget_amount).' budget.' !!} <a href="{{ route('myaccount.profile') }}#budget">Change budget</a>@else<br><a href="{{ route('myaccount.profile') }}#budget">Set a monthly budget</a>@endif</p></div>
      <p class="muted-text">An estimate: your bill depends on the usage your utility reports.</p>
    </div>
  @endif
  @if ($usage->count())
    <div class="co-card" style="margin-top:20px"><h3>Usage (kWh)</h3>
      @php $max = max(1, $usage->max('kwh')); @endphp
      <x-bar-chart :bars="$usage->map(fn ($b) => ['label' => $b->billed_on->format('M'), 'value' => $b->kwh, 'tip' => $b->billed_on->format('F Y')])" unit="kWh" />
      <a href="{{ route('myaccount.insights') }}">Energy insights</a>
    </div>
  @endif
</x-frontend.myaccount>
@endsection

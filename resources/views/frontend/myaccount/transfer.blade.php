@extends('frontend.layouts.main')
@section('title', 'Transfer Service')
@section('heading', 'My Account')
@section('main')
{{-- Moving or stopping service: 1 what's changing, 2 stop date, 3 new address and start date (moves only), 4 review --}}
@php
  $isMove = ($move['kind'] ?? 'move') === 'move';
  $labels = $isMove || empty($move['kind']) ? [1 => 'What\'s changing', 2 => 'Stop date', 3 => 'New home', 4 => 'Review'] : [1 => 'What\'s changing', 2 => 'Stop date', 4 => 'Review'];
  $fmt = fn ($d) => $d ? \Illuminate\Support\Carbon::parse($d)->format('l, F j, Y') : '—';
@endphp
<x-frontend.myaccount :c="$c" title="Transfer Service">
  <ol class="steps move-steps">
    @foreach ($labels as $n => $label)
      <li @class(['active' => $n === $step, 'done' => $n < $step])><span class="dot">{{ $loop->iteration }}</span>{{ $label }}</li>
    @endforeach
  </ol>

  <form method="post" action="{{ route('myaccount.transfer.store') }}" class="co-card">@csrf
    <input type="hidden" name="step" value="{{ $step }}">

    @if ($step === 1)
      <h3>What's changing?</h3>
      <label class="move-choice"><input type="radio" name="kind" value="move" @checked(($move['kind'] ?? old('kind')) === 'move')>
        <span><b>I'm moving to a new home in Texas</b><small>Stop service at {{ $c->address }} and start it at your new address, on the days you choose.</small></span></label>
      <label class="move-choice"><input type="radio" name="kind" value="stop" @checked(($move['kind'] ?? old('kind')) === 'stop')>
        <span><b>Stop my service</b><small>Moving out of our area, or you don't need service at {{ $c->address }} any more.</small></span></label>
      @error('kind')<p class="err">{{ $message }}</p>@enderror

    @elseif ($step === 2)
      <h3>When should service stop at {{ $c->address }}?</h3>
      <p class="muted">Usually the day you hand over the keys. We read the meter that day; you're billed through it.</p>
      <div class="field"><label for="stop_date">Stop Date</label><input id="stop_date" name="stop_date" type="date" required min="{{ today()->addDay()->toDateString() }}" max="{{ today()->addDays(89)->toDateString() }}" value="{{ old('stop_date', $move['stop_date'] ?? '') }}"></div>
      @error('stop_date')<p class="err">{{ $message }}</p>@enderror
      @if (($move['kind'] ?? null) === 'stop')
        <div class="field" style="margin-top:16px"><label for="leave_reason">Why are you leaving? (optional)</label><select id="leave_reason" name="leave_reason">
          <option value="">Choose one</option>@foreach (config('corral.leave_reasons') as $k => $l)@continue($k === 'none')<option value="{{ $k }}" @selected(old('leave_reason', $move['leave_reason'] ?? '') === $k)>{{ $l }}</option>@endforeach
        </select></div>
        <div class="field" style="margin-top:12px"><label for="leave_comment">Anything else you'd like to tell us? (optional)</label><textarea id="leave_comment" name="leave_comment" maxlength="500" rows="3">{{ old('leave_comment', $move['leave_comment'] ?? '') }}</textarea></div>
      @endif

    @elseif ($step === 3)
      <h3>Your new home</h3>
      <p class="muted">Service stops at your current home {{ $fmt($move['stop_date'] ?? null) }}. Start the new one the same day, a day or two before so you're never without power, or later.</p>
      <div class="field"><label for="street">Street Address</label><input id="street" name="street" required maxlength="200" value="{{ old('street', $move['street'] ?? '') }}" autocomplete="address-line1"></div>
      <div class="form-3" style="margin-top:16px">
        <div class="field"><label for="unit">Apt / Unit (optional)</label><input id="unit" name="unit" maxlength="20" value="{{ old('unit', $move['unit'] ?? '') }}" autocomplete="address-line2"></div>
        <div class="field"><label for="city">City</label><input id="city" name="city" required maxlength="100" value="{{ old('city', $move['city'] ?? '') }}" autocomplete="address-level2"></div>
        <div class="field"><label for="zip">ZIP</label><input id="zip" name="zip" required maxlength="5" inputmode="numeric" value="{{ old('zip', $move['zip'] ?? '') }}" autocomplete="postal-code"></div>
      </div>
      @error('street')<p class="err">{{ $message }}</p>@enderror @error('city')<p class="err">{{ $message }}</p>@enderror @error('zip')<p class="err">{{ $message }}</p>@enderror
      <div class="form-3" style="margin-top:16px">
        <div class="field"><label for="start_date">Start Date</label><input id="start_date" name="start_date" type="date" required min="{{ today()->addDay()->toDateString() }}" value="{{ old('start_date', $move['start_date'] ?? ($move['stop_date'] ?? '')) }}"></div>
        <div class="field" style="grid-column:span 2"><label for="esiid">ESIID (optional)</label><input id="esiid" name="esiid" inputmode="numeric" maxlength="22" value="{{ old('esiid', $move['esiid'] ?? '') }}" placeholder="On a bill for that address; we'll find it if you leave it blank"></div>
      </div>
      @error('start_date')<p class="err">{{ $message }}</p>@enderror @error('esiid')<p class="err">{{ $message }}</p>@enderror

    @else
      <h3>Review</h3>
      <dl class="move-review">
        <dt>Stop service at</dt><dd>{{ $c->address }}, {{ $c->city }} {{ $c->zip }}<br><b>{{ $fmt($move['stop_date'] ?? null) }}</b></dd>
        @if ($isMove)
          <dt>Start service at</dt><dd>{{ $move['street'] ?? '' }}{{ ! empty($move['unit']) ? ' #'.$move['unit'] : '' }}, {{ $move['city'] ?? '' }} {{ $move['zip'] ?? '' }}<br><b>{{ $fmt($move['start_date'] ?? null) }}</b>
            @if ($utility)<br><span class="muted">Delivered by {{ $utility->description }}. Your plan and rate stay the same.</span>@endif</dd>
          @if (! empty($move['esiid']))<dt>ESIID</dt><dd>{{ $move['esiid'] }}</dd>@endif
        @else
          <dt>After that</dt><dd>Your final bill comes after the stop date, to {{ $c->email }}.</dd>
        @endif
      </dl>
      {{-- Final bill estimate: the days after the last bill up to the stop date, at recent daily use and today's price; plus what's owed, less a deposit held --}}
      @if (! $isMove && ! empty($move['stop_date']) && ($fb = \App\Support\FinalBill::estimate($c, \Illuminate\Support\Carbon::parse($move['stop_date']))))
        <div class="final-bill" id="final-bill">
          <h4>Estimated Final Bill</h4>
          <table class="price-table"><tbody>
            <tr><td>Electricity {{ $fb['from']->format('M j') }}–{{ $fb['to']->format('M j') }} ({{ $fb['days'] }} {{ str('day')->plural($fb['days']) }}, about {{ number_format($fb['kwh']) }} kWh at {{ number_format($fb['per_day'], 1) }} kWh a day)</td><td class="num">${{ number_format($fb['charges'], 2) }}</td></tr>
            @if (abs($fb['balance']) >= 0.01)<tr><td>{{ $fb['balance'] > 0 ? 'Balance owed now' : 'Credit on your account' }}</td><td class="num">{{ $fb['balance'] < 0 ? '−' : '' }}${{ number_format(abs($fb['balance']), 2) }}</td></tr>@endif
            @if ($fb['deposit'] > 0)<tr><td>Your deposit, applied to the final bill</td><td class="num">−${{ number_format($fb['deposit'], 2) }}</td></tr>@endif
            <tr class="total"><td><b>{{ $fb['total'] >= 0 ? 'About what you\'d owe' : 'About what we\'d refund you' }}</b></td><td class="num"><b>${{ number_format(abs($fb['total']), 2) }}</b></td></tr>
          </tbody></table>
          <p class="muted">An estimate at your plan's current price with delivery charges and taxes. Your final bill uses the meter read your utility reports for the stop date.</p>
        </div>
      @endif
      <label class="check"><input type="checkbox" name="agree" value="1"> {{ $isMove ? 'Stop and start my service on these days.' : 'Stop my service on this day.' }}</label>
      @error('agree')<p class="err">{{ $message }}</p>@enderror
    @endif

    <div class="move-buttons">
      @if ($step > 1)<a class="btn btn-outline" href="{{ route('myaccount.transfer', ['step' => $step === 4 && ! $isMove ? 2 : $step - 1]) }}">Back</a>@endif
      <button class="btn">{{ $step === 4 ? ($isMove ? 'Confirm My Move' : 'Stop My Service') : 'Next' }}</button>
    </div>
  </form>
</x-frontend.myaccount>
@endsection

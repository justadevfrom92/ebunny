@extends('frontend.layouts.main')
@section('title', 'Pay Bill')
@section('heading', 'My Account')
@section('main')
<x-frontend.myaccount :c="$c" title="Pay Bill">
  @if ($properties->count() > 1)
    {{-- A business with several locations: pick which property to pay --}}
    <div class="co-card" style="margin-bottom:20px"><h3>Which property?</h3>
      <div class="ma-table"><table class="price-table">
        <thead><tr><th>Property</th><th>Account</th><th class="num">Balance</th><th>Due</th><th></th></tr></thead>
        <tbody>@foreach ($properties as $p)
          <tr @class(['on' => $p->is($c)])><td>{{ $p->propertyLabel() }}</td><td>{{ $p->account }}</td><td class="num">${{ number_format($p->balance, 2) }}</td><td>{{ $p->due_date?->format('M j') ?? '—' }}</td>
            <td>@if ($p->is($c))<b>Paying this one</b>@else<form method="post" action="{{ route('myaccount.property', $p->account) }}">@csrf<input type="hidden" name="to" value="pay"><button class="link">Pay this one</button></form>@endif</td></tr>
        @endforeach</tbody>
      </table></div>
    </div>
  @endif

  <div class="co-card">
    @if ($methods->isEmpty())
      <p class="site-alert">You don't have a saved payment method. Adding a new card online isn't available yet; please call {{ config('brand.phone') }} to pay.</p>
    @else
      <form method="post" action="{{ route('myaccount.pay.store') }}" class="pay-form">@csrf
        <fieldset class="field"><legend class="pay-legend">How much?</legend>
          <div class="pay-choices">
            @foreach ($amounts as $k => [$label, $amt, $note])
              <label @class(['pay-choice', 'other' => $k === 'other'])>
                <input type="radio" name="choice" value="{{ $k }}" @checked(old('choice', array_key_first($amounts)) === $k)>
                <span class="pc-label">{{ $label }}</span>
                @if ($amt !== null)<strong>${{ number_format($amt, 2) }}</strong>@else
                  <span class="pc-other">$ <input name="amount" type="number" step="0.01" min="1" max="10000" inputmode="decimal" aria-label="Other amount" value="{{ old('amount') }}" placeholder="0.00"></span>@endif
                @if ($note)<small>{{ $note }}</small>@endif
              </label>
            @endforeach
          </div>
        </fieldset>

        <fieldset class="field"><legend class="pay-legend">Pay with</legend>
          <div class="ma-table"><table class="price-table"><tbody>@foreach ($methods as $m)
            <tr><td style="width:36px"><input type="radio" id="m{{ $m->id }}" name="method" value="{{ $m->id }}" @checked((int) old('method', $methods->first()->id) === $m->id)></td><td><label for="m{{ $m->id }}">{{ $m->label() }}</label></td><td>{{ $m->autopay ? 'Default' : '' }}</td></tr>
          @endforeach</tbody></table></div>
          @if ($methods->count() > 1)
            {{-- Split between two payment methods --}}
            <label class="check" style="margin-top:12px"><input type="checkbox" name="split" value="1" @checked(old('split')) data-split> Split this payment between two payment methods</label>
            <div class="form-2 pay-split" @if (! old('split')) hidden @endif style="margin-top:12px">
              <div class="field"><label for="split_amount">Amount on the one picked above</label><input id="split_amount" name="split_amount" type="number" step="0.01" min="1" inputmode="decimal" value="{{ old('split_amount') }}" placeholder="0.00"></div>
              <div class="field"><label for="method_2">The rest on</label><select id="method_2" name="method_2">@foreach ($methods as $m)<option value="{{ $m->id }}" @selected((int) old('method_2', $methods->get(1)?->id) === $m->id)>{{ $m->label() }}</option>@endforeach</select></div>
            </div>
            @error('split_amount')<p class="err">{{ $message }}</p>@enderror
            @error('method_2')<p class="err">{{ $message }}</p>@enderror
          @endif
        </fieldset>

        <fieldset class="field"><legend class="pay-legend">When?</legend>
          <label class="radio"><input type="radio" name="when" value="now" @checked(old('when', 'now') === 'now')> Pay now</label>
          <label class="radio"><input type="radio" name="when" value="later" @checked(old('when') === 'later')> Pay at a date and time I pick</label>
          <div class="form-2 pay-later" @if (old('when') !== 'later') hidden @endif>
            <div class="field"><label for="pay_date">Date</label><input id="pay_date" name="pay_date" type="date" min="{{ today()->toDateString() }}" max="{{ today()->addDays(60)->toDateString() }}" value="{{ old('pay_date', ($c->due_date && $c->due_date->isFuture() ? $c->due_date : today()->addDay())->toDateString()) }}"></div>
            <div class="field"><label for="pay_time">Time</label><input id="pay_time" name="pay_time" type="time" value="{{ old('pay_time', '09:00') }}"></div>
          </div>
        </fieldset>
        @error('confirm_duplicate')
          <div class="co-card" style="margin-top:16px;border-color:#e0a800" id="dup-pay"><p class="err" style="margin:0 0 8px">{{ $message }}</p>
            <label class="check"><input type="checkbox" name="confirm_duplicate" value="1"> Yes, make another payment</label></div>
        @enderror
        <button class="btn" style="margin-top:20px" id="pay-btn">Pay Now</button>
      </form>
    @endif
  </div>

  @if ($scheduled->isNotEmpty() || $recent->isNotEmpty())
    <div class="co-card" style="margin-top:20px"><h3>Scheduled Payments</h3>
      <div class="ma-table"><table class="price-table">
        <thead><tr><th>Pays On</th><th class="num">Amount</th><th>With</th><th>Status</th><th></th></tr></thead>
        <tbody>@foreach ($scheduled->concat($recent) as $s)
          <tr><td>{{ $s->pay_at->format('D, M j, Y g:i A') }}</td><td class="num">${{ number_format($s->amount, 2) }}</td><td>{{ $s->method?->label() }}</td>
            <td><span @class(['pill-on' => $s->status === 'paid', 'pill-off' => $s->status !== 'paid'])>{{ ucfirst($s->status) }}</span></td>
            <td>@if ($s->status === 'scheduled')<form method="post" action="{{ route('myaccount.scheduled.cancel', $s) }}">@csrf @method('delete')<button class="link">Cancel</button></form>@endif</td></tr>
        @endforeach</tbody>
      </table></div>
    </div>
  @endif
</x-frontend.myaccount>
<script>
(function () {
  var f = document.querySelector('.pay-form'); if (!f) return;
  var later = f.querySelector('.pay-later'), btn = document.getElementById('pay-btn'), other = f.querySelector('input[name=amount]');
  function sync() {
    var isLater = f.querySelector('input[name=when]:checked').value === 'later';
    later.hidden = !isLater; btn.textContent = isLater ? 'Schedule Payment' : 'Pay Now';
    var isOther = f.querySelector('input[name=choice]:checked').value === 'other';
    if (other) other.required = isOther;
    var sp = f.querySelector('[data-split]'), box = f.querySelector('.pay-split');
    if (sp && box) { box.hidden = !sp.checked; f.querySelector('#split_amount').required = sp.checked; }
  }
  f.addEventListener('change', sync);
  if (other) other.addEventListener('focus', function () { f.querySelector('input[name=choice][value=other]').checked = true; sync(); });
  sync();
})();
</script>
@endsection

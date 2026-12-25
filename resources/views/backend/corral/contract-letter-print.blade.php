<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8"><title>Contract End Letters ({{ $terms->count() }})</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<style>
  body { font: 15px/1.55 Georgia, 'Times New Roman', serif; color: #111; margin: 0; background: #eee; }
  .bar { font: 14px system-ui, sans-serif; padding: 12px 20px; background: #1d3557; color: #fff; display: flex; gap: 12px; align-items: center; flex-wrap: wrap; }
  .bar button { font: inherit; padding: 6px 14px; border-radius: 6px; border: 0; cursor: pointer; }
  .letter { background: #fff; width: 8.5in; max-width: 100%; box-sizing: border-box; min-height: 11in; margin: 20px auto; padding: .9in .9in; }
  .from { font-weight: 700; font-size: 1.1rem; } .addr { margin: 36px 0 28px; white-space: pre-line; } .muted { color: #555; }
  h1 { font-size: 1.2rem; margin: 24px 0 12px; } .box { border: 1px solid #999; padding: 12px 14px; margin: 16px 0; }
  @media print { body { background: #fff; } .bar { display: none; } .letter { margin: 0; box-shadow: none; page-break-after: always; min-height: auto; } }
  @media (max-width: 700px) { .letter { padding: 24px; min-height: auto; } }
</style>
</head>
<body>
<div class="bar"><b>{{ $terms->count() }} {{ \Illuminate\Support\Str::plural('letter', $terms->count()) }}</b><span>They're now under "Printed, not mailed". Mark them mailed once they go out.</span><button onclick="window.print()">Print</button></div>
@foreach ($terms as $t)
  @php $c = $t->customer; $o = $offers[$t->id] ?? null; @endphp
  <div class="letter">
    <div class="from">{{ config('brand.name') }}</div>
    <div class="muted">{{ config('brand.phone') }} · {{ url('/') }}</div>
    <div class="addr">{{ $c->name }}
{{ $c->billing_street ?: $c->address }}{{ ($c->billing_street ? $c->billing_unit : $c->unit) ? ' '.($c->billing_street ? $c->billing_unit : $c->unit) : '' }}
{{ $c->billing_street ? $c->billing_city.', '.$c->billing_state.' '.$c->billing_zip : $c->city.', TX '.$c->zip }}</div>
    <div>{{ today()->format('F j, Y') }}</div>
    <div class="muted">Account {{ $c->account }}</div>
    <h1>Your electricity contract ends {{ $t->contract_end->format('F j, Y') }}</h1>
    <p>Dear {{ $c->first_name ?: $c->name }},</p>
    <p>Your <b>{{ $t->plan?->name ?? 'current' }}</b> contract for service at {{ $c->address }}{{ $c->unit ? ' '.$c->unit : '' }} ends on <b>{{ $t->contract_end->format('F j, Y') }}</b>.</p>
    <p>If you don't choose a new plan by then, your service continues on a month-to-month plan, whose price can change each month.</p>
    @if ($o)
      <div class="box">Our renewal offer for you: <b>{{ $o['plan']->name }}</b> at about <b>{{ number_format($o['price'], 1) }}¢ per kWh</b> (average at 1,000 kWh a month).</div>
    @endif
    <p>To renew, sign in to My Account at {{ url('/myaccount') }} and open Plan &amp; Renewal, or call us at {{ config('brand.phone') }}.</p>
    <p>Thank you for being our customer.</p>
    <p>{{ config('brand.name') }} Customer Care</p>
  </div>
@endforeach
</body>
</html>

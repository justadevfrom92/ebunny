@extends('frontend.layouts.main')
@section('title', 'Current Plan & Renew')
@section('heading', 'My Account')
@section('main')
<x-frontend.myaccount :c="$c" title="Current Plan & Renew">
  <div class="co-card">
    <h3>{{ $c->plan?->name ?? 'No plan' }}</h3>
    <dl class="kv-site">
      <dt>Term</dt><dd>{{ $c->plan ? ($c->plan->term === 1 ? 'Month-to-month' : $c->plan->term.' months') : '—' }}</dd>
      <dt>Contract</dt><dd>{{ $term?->contract_start?->format('M j, Y') ?? '—' }} – {{ $term?->contract_end?->format('M j, Y') ?? '—' }}</dd>
      <dt>Early termination fee</dt><dd>{{ $c->plan?->etf ?? '—' }}</dd>
    </dl>
    @if ($pending)<p class="site-alert ok">Renewal scheduled: {{ $pending->plan?->name }} starting {{ $pending->contract_start?->format('M j, Y') }}.</p>@endif
    @if ($signed)<p class="muted-text">Contract signed {{ $signed->signed_at->setTimezone('America/Chicago')->format('M j, Y') }} by {{ $signed->signed_name }}.@if ($signedFile) <a href="{{ route('myaccount.documents.file', $signedFile) }}">Download the signed contract</a>@endif</p>@endif
  </div>
  @if ($toSign)
  <form method="post" action="{{ route('myaccount.contract.sign', $toSign->id) }}" class="co-card sign-card" style="margin-top:20px">@csrf
    <h3>Sign your contract</h3>
    <dl class="kv-site">
      <dt>Plan</dt><dd>{{ $toSign->plan?->name ?? '—' }}</dd>
      <dt>Contract</dt><dd>{{ $toSign->contract_start?->format('M j, Y') ?? 'Starts when your service starts' }} – {{ $toSign->contract_end?->format('M j, Y') ?? ($toSign->plan?->term === 1 ? 'month-to-month' : 'end of term') }}</dd>
      @if ($toSign->rate_2000)<dt>Average price</dt><dd>{{ number_format($toSign->rate_2000, 1) }}¢/kWh at 2,000 kWh</dd>@endif
      <dt>Early termination fee</dt><dd>{{ $toSign->plan?->etf ?: 'None' }}</dd>
    </dl>
    <div class="field"><label for="signed_name">Type your full name to sign</label><input id="signed_name" name="signed_name" required maxlength="120" autocomplete="name" value="{{ old('signed_name') }}"></div>
    <label class="check"><input type="checkbox" name="agree" value="1" required> I agree to this plan's Electricity Facts Label, Terms of Service and Your Rights as a Customer, and that typing my name is my signature</label>
    <button class="btn" style="margin-top:12px">Sign Contract</button>
  </form>
  @endif
  {{-- Plan recommendation: the offers priced on this customer's own last 12 months of usage --}}
  @if ($rec = \App\Support\Renewals::recommend($c))
    @php $best = $rec['offers']->first(); @endphp
    <div class="co-card est-card" style="margin-top:20px" id="best-plan"><h3>Best Plan for Your Usage</h3>
      <div class="est-row"><strong>{{ $best['plan']->name }}</strong>
        <p>For the {{ number_format($rec['kwh']) }} kWh you used over your last {{ $rec['months'] }} bills, @php $save = $rec['current'] !== null ? $rec['current'] - $best['cost'] : null; @endphp it would have cost about <b>${{ number_format($best['cost'], 2) }}</b>{!! $save !== null && $save >= 1 ? ', <b>$'.number_format($save, 2).' less</b> than '.e($c->plan->name).' at today\'s price' : ($save !== null ? ', about the same as '.e($c->plan->name) : '') !!}.</p></div>
      @if ($rec['offers']->count() > 1)
        <div class="ma-table" style="margin-top:12px"><table class="price-table"><thead><tr><th>Plan</th><th>Your Last {{ $rec['months'] }} Bills Would Cost</th></tr></thead><tbody>
          @foreach ($rec['offers'] as $o)<tr><td>{{ $o['plan']->name }}</td><td>${{ number_format($o['cost'], 2) }}</td></tr>@endforeach
          @if ($rec['current'] !== null)<tr><td>{{ $c->plan->name }} (yours)</td><td>${{ number_format($rec['current'], 2) }}</td></tr>@endif
        </tbody></table></div>
      @endif
      <p class="muted-text">Today's prices with delivery charges, before taxes. Your actual cost depends on your future usage.</p>
    </div>
  @endif
  <div class="co-card" style="margin-top:20px"><h3>Renew or change your plan</h3>
    <form method="post" action="{{ route('myaccount.renew') }}">@csrf
      <div class="plan-pick">
        @forelse ($offers as $r)
          <label class="plan-option"><input type="radio" name="plan_id" value="{{ $r['plan']->id }}" required>
            <span><b>{{ $r['plan']->name }}</b><br><small>{{ $r['plan']->term }}-month fixed rate · ETF {{ $r['plan']->etf }}</small></span>
            <strong>{{ number_format($r['price'], 1) }}¢<small>/kWh</small></strong></label>
        @empty <p>No renewal offers right now. Call {{ config('brand.phone') }}.</p> @endforelse
      </div>
      @if ($offers->count())
        <label class="check" style="margin-top:16px"><input type="checkbox" name="agree" value="1" required> I agree to the new plan's Electricity Facts Label and Terms of Service</label>
        <button class="btn" style="margin-top:12px">Renew</button>
      @endif
    </form>
    <p class="muted-text">Prices are averages at 1,000 kWh a month, including delivery charges. Your new plan starts when your current contract ends.</p>
  </div>
  {{-- Plan history: every plan on this account, newest first, with its energy rate --}}
  @php $history = $c->planTerms()->with('plan')->orderByDesc('ordered_at')->get(); @endphp
  @if ($history->isNotEmpty())
    <div class="co-card" style="margin-top:20px" id="plan-history"><h3>Your Plan History</h3>
      <div class="ma-table"><table class="price-table">
        <thead><tr><th>Plan</th><th>Ordered</th><th>Start</th><th>End</th><th class="num">Energy Rate</th><th>Status</th></tr></thead>
        <tbody>@foreach ($history as $t)
          <tr><td>{{ $t->plan?->name ?? '—' }}</td><td>{{ $t->ordered_at?->format('M j, Y') }}</td><td>{{ $t->contract_start?->format('M j, Y') ?? '—' }}</td><td>{{ $t->contract_end?->format('M j, Y') ?? 'Month to month' }}</td>
            <td class="num">{{ (float) $t->energy_charge > 0 ? number_format($t->energy_charge * 100, 2).'¢/kWh' : '—' }}</td>
            <td>{{ ['current' => 'Current', 'pending' => 'Starts soon', 'ended' => 'Ended', 'not started' => 'Not started'][$t->status] ?? ucfirst($t->status) }}</td></tr>
        @endforeach</tbody>
      </table></div>
      <p class="muted-text">The energy rate is the per-kWh energy charge, before delivery charges and taxes.</p>
    </div>
  @endif
</x-frontend.myaccount>
@endsection

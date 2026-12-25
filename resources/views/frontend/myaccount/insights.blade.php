@extends('frontend.layouts.main')
@section('title', 'Energy Insights')
@section('heading', 'My Account')
@section('main')
<x-frontend.myaccount :c="$c" title="Energy Insights">
  <div class="ma-cards">
    <div class="ma-stat"><span>Average Use</span><strong>{{ number_format($avg ?? 0) }}</strong><small>kWh per month</small></div>
    <div class="ma-stat"><span>Highest Month</span><strong>{{ number_format($bills->max('kwh') ?? 0) }}</strong><small>kWh</small></div>
    <div class="ma-stat"><span>Last Month</span><strong>{{ number_format($bills->last()?->kwh ?? 0) }}</strong><small>kWh</small></div>
  </div>
  <div class="co-card" style="margin-top:20px"><h3>Monthly Usage</h3>
    <x-bar-chart :bars="$bills->map(fn ($b) => ['label' => $b->billed_on->format('M y'), 'value' => $b->kwh, 'tip' => $b->billed_on->format('F Y')])" unit="kWh" />
    <table class="price-table" style="margin-top:20px"><thead><tr><th>Bill</th><th>kWh</th><th>Amount</th><th>¢/kWh</th></tr></thead><tbody>
      @foreach ($bills->reverse() as $b)<tr><td>{{ $b->billed_on->format('M Y') }}</td><td>{{ number_format($b->kwh) }}</td><td>${{ number_format($b->amount, 2) }}</td><td>{{ $b->kwh ? number_format($b->amount / $b->kwh * 100, 1) : '—' }}</td></tr>@endforeach
    </tbody></table>
  </div>
  {{-- Meter photo: the customer sends a photo of their meter and the reading they see; staff compare it with our reads --}}
  <form method="post" action="{{ route('myaccount.meter-photo') }}" class="co-card" style="margin-top:20px" enctype="multipart/form-data" id="meter-photo">@csrf
    <h3>Send a Meter Photo</h3>
    <p class="muted-text">Think a reading is wrong? Send a clear photo of your meter's display and the number on it. We'll compare it with the reads from your utility.</p>
    <div class="form-3">
      <div class="field"><label for="mp-reading">Reading on the meter (kWh)</label><input id="mp-reading" name="reading" type="number" inputmode="numeric" min="0" max="9999999" required value="{{ old('reading') }}">@error('reading')<p class="err">{{ $message }}</p>@enderror</div>
      <div class="field"><label for="mp-date">Date taken</label><input id="mp-date" name="taken_on" type="date" required max="{{ today()->toDateString() }}" value="{{ old('taken_on', today()->toDateString()) }}">@error('taken_on')<p class="err">{{ $message }}</p>@enderror</div>
      <div class="field"><label for="mp-file">Photo</label><input id="mp-file" name="photo" type="file" required accept=".jpg,.jpeg,.png,image/*" capture="environment">@error('photo')<p class="err">{{ $message }}</p>@enderror</div>
    </div>
    <div class="field"><label for="mp-note">Note (optional)</label><textarea id="mp-note" name="note" rows="2" maxlength="500">{{ old('note') }}</textarea></div>
    <button class="btn" style="margin-top:12px">Send Photo</button>
    @php $sent = \App\Models\MeterPhoto::where('customer_id', $c->id)->latest()->limit(3)->get(); @endphp
    @if ($sent->isNotEmpty())
      <div class="ma-table" style="margin-top:16px"><table class="price-table"><thead><tr><th>Sent</th><th>Reading</th><th>Status</th></tr></thead><tbody>
        @foreach ($sent as $p)<tr><td>{{ $p->created_at->format('M j, Y') }}</td><td>{{ number_format($p->reading) }} kWh</td><td>{{ $p->status === 'new' ? 'We\'re looking at it' : ['matches' => 'Checked: matches our reads', 're-read' => 'We asked your utility to re-read the meter', 'unreadable' => 'We couldn\'t read the photo; please send another'][$p->status] }}</td></tr>@endforeach
      </tbody></table></div>
    @endif
  </form>
</x-frontend.myaccount>
@endsection

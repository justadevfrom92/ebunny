@extends('frontend.layouts.main')
@section('title', 'Support Tickets')
@section('heading', 'My Account')
@section('main')
<x-frontend.myaccount :c="$c" title="Support Tickets">
  <div class="co-card">
    <div class="sp-head"><p>Questions about your bill, your plan or your service? Open a ticket and our team will reply here.</p><a class="btn" href="{{ route('myaccount.support.create') }}">New Ticket</a></div>
    <div class="ma-table"><table class="price-table msg-list">
      <thead><tr><th>Ticket</th><th>Subject</th><th>Status</th><th>Last Update</th><th><span class="sr-only">Open</span></th></tr></thead>
      <tbody>@forelse ($tickets as $t)
        <tr><td class="nowrap"><a href="{{ route('myaccount.support.show', $t->id) }}">{{ $t->number() }}</a></td>
          <td><a class="msg-link" href="{{ route('myaccount.support.show', $t->id) }}"><b>{{ $t->subject }}</b></a><br><small>{{ \App\Models\SupportTicket::TOPICS[$t->topic] ?? '' }}</small></td>
          <td><span class="sp-status sp-{{ $t->status }}">{{ $t->status === 'waiting' ? 'Waiting on you' : ($t->status === 'new' ? 'Received' : ucfirst($t->status)) }}</span>@if ($t->isDone() && ! $t->rating)<br><small>Tell us how we did</small>@endif</td>
          <td class="nowrap"><small>{{ ($t->last_activity_at ?? $t->created_at)->format('M j, Y') }}</small></td>
          <td class="num"><a href="{{ route('myaccount.support.show', $t->id) }}" aria-label="Open {{ $t->number() }}">Open ›</a></td></tr>
      @empty <tr><td colspan="5">No tickets yet.</td></tr> @endforelse</tbody>
    </table></div>
  </div>

  {{-- Request a call back: a time inside customer service hours (Corral → Call Backs) --}}
  <div class="co-card" style="margin-top:20px" id="call-back">
    <h3>Request a Call Back</h3>
    @if ($callback)
      <p>We'll call you <b>{{ $callback->whenLabel() }}</b> at <b>{{ $callback->phone }}</b> about {{ strtolower($callback->reason) }}.</p>
      <form method="post" action="{{ route('myaccount.callback.cancel', $callback) }}">@csrf @method('delete')<button class="btn btn-outline">Cancel Call Back</button></form>
    @else
      <p class="muted" style="margin:0 0 12px">Pick a day and a time window and we'll call you during it. We call {{ config('brand.hours') }}.</p>
      <form method="post" action="{{ route('myaccount.callback') }}">@csrf
        <div class="form-3">
          <div class="field"><label for="cb-day">Day</label><select id="cb-day" name="day" required>@foreach (\App\Models\Callback::days() as $d => $l)<option value="{{ $d }}" @selected(old('day') === $d)>{{ $l }}</option>@endforeach</select></div>
          <div class="field"><label for="cb-window">Time Window (Central)</label><select id="cb-window" name="window" required>@foreach (\App\Models\Callback::windows() as $t => $l)<option value="{{ $t }}" @selected(old('window') === $t)>{{ $l }}</option>@endforeach</select></div>
          <div class="field"><label for="cb-reason">About</label><select id="cb-reason" name="reason" required>@foreach (config('corral.callbacks.reasons') as $r)<option @selected(old('reason') === $r)>{{ $r }}</option>@endforeach</select></div>
          <div class="field"><label for="cb-phone">Phone</label><input id="cb-phone" name="phone" type="tel" maxlength="30" required value="{{ old('phone', $c->phone) }}"></div>
        </div>
        <div class="field" style="margin-top:12px"><label for="cb-details">Anything we should know? (optional)</label><textarea id="cb-details" name="details" maxlength="500" rows="3">{{ old('details') }}</textarea></div>
        @foreach (['day', 'window', 'reason', 'phone', 'details'] as $f)@error($f)<p class="err">{{ $message }}</p>@enderror @endforeach
        <button class="btn" style="margin-top:16px">Request Call Back</button>
      </form>
    @endif
  </div>
</x-frontend.myaccount>
@endsection

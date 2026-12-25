@extends('backend.layouts.app')

@section('crumb', 'Meter Photo #'.$p->id)

@section('content')
    @include('backend.partials.page-head', ['title' => 'Meter Photo #'.$p->id, 'sub' => $p->customer->name.' · '.$p->customer->account])
    <div class="grid-2" style="align-items:start">
        <div class="panel"><div class="panel-head"><h2>Photo</h2></div><div class="panel-body">
            @if ($p->file)<a href="{{ route('corral.meter-photos.image', $p) }}" target="_blank" rel="noopener"><img class="meter-img" src="{{ route('corral.meter-photos.image', $p) }}" alt="Meter photo sent by {{ $p->customer->name }}"></a>@else<p class="muted">The photo file is missing.</p>@endif
        </div></div>
        <div>
            <div class="panel"><div class="panel-head"><h2>What They Sent</h2></div><div class="panel-body"><dl class="kv">
                <dt>Account</dt><dd>@include('backend.partials.account-link', ['c' => $p->customer]) {{ $p->customer->name }}</dd>
                <dt>Meter</dt><dd class="mono">{{ $p->customer->meter_number ?? '—' }}</dd>
                <dt>Reading</dt><dd><b>{{ number_format($p->reading) }} kWh</b></dd>
                <dt>Taken</dt><dd>{{ $p->taken_on->format('l, n/j/Y') }}</dd>
                <dt>Sent</dt><dd>{{ $p->created_at->format('n/j/Y g:i A') }}</dd>
                @if ($p->note)<dt>Their Note</dt><dd>{{ $p->note }}</dd>@endif
                @if ($p->reviewed_at)<dt>Reviewed</dt><dd>{{ \App\Models\MeterPhoto::OUTCOMES[$p->status] }} · {{ $p->reviewer?->name }} · {{ $p->reviewed_at->format('n/j/Y') }}@if ($p->review_note)<div class="help">{{ $p->review_note }}</div>@endif</dd>@endif
            </dl></div></div>
            <div class="panel"><div class="panel-head"><h2>Our Reads Around Then</h2></div>
                @if ($bill)<div class="panel-body"><p style="margin:0">{{ $bill->period_start && $bill->period_end && $p->taken_on->between($bill->period_start, $bill->period_end) ? 'Bill covering that day' : 'Latest bill' }} {{ $bill->reference }}: {{ $bill->period_start?->format('n/j') }}–{{ $bill->period_end?->format('n/j/Y') }}, {{ number_format($bill->kwh) }} kWh</p></div>@endif
                <div class="table-wrap"><table>
                <thead><tr><th>Day</th><th class="num">kWh Used</th></tr></thead>
                <tbody>@forelse ($reads as $r)<tr @class(['hl' => $r->read_on->isSameDay($p->taken_on)])><td class="nowrap">{{ $r->read_on->format('D n/j') }}</td><td class="num">{{ number_format($r->kwh, 1) }}</td></tr>
                @empty <tr><td colspan="2" class="empty">No daily reads around {{ $p->taken_on->format('n/j') }}.</td></tr> @endforelse</tbody>
            </table></div></div>
            <form method="post" action="{{ route('corral.meter-photos.review', $p) }}" class="panel simple-form">@csrf
                <div class="panel-head"><h2>{{ $p->reviewed_at ? 'Change Review' : 'Review' }}</h2></div>
                <div class="panel-body form-grid">
                    <label for="mp-out">Outcome</label><select id="mp-out" name="status" required style="max-width:320px"><option value="">-- Outcome --</option>@foreach (\App\Models\MeterPhoto::OUTCOMES as $k => $l)<option value="{{ $k }}" @selected(old('status', $p->status) === $k)>{{ $l }}</option>@endforeach</select>
                    <label for="mp-rn">Note</label><textarea id="mp-rn" name="review_note" maxlength="500" style="min-height:0;height:90px">{{ old('review_note', $p->review_note) }}</textarea>
                </div>
                <div class="panel-body actions"><button class="btn cyan">Save</button></div>
            </form>
        </div>
    </div>
@endsection

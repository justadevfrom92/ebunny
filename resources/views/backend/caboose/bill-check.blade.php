@extends('backend.layouts.app')

@section('crumb', 'Bill Check')

{{-- Look over a sample of a bill run before customers see it; release or hold the run --}}
@section('content')
    @include('backend.partials.page-head', ['title' => 'Bill Check', 'sub' => 'Before a bill run goes out, look over '.config('billing.bill_check_sample').' bills picked at random. Mark each OK or a problem, then release the run, or hold it: held bills don\'t show in My Account and can\'t be resent until the run is released.'])
    @if ($errors->any())<div class="alert bad" role="alert">{{ $errors->first() }}</div>@endif

    <div class="panel"><div class="panel-head"><h2>Bill Runs</h2><span class="help">last 10</span></div><div class="table-wrap"><table data-page="0">
        <thead><tr><th>Check #</th><th>Bill Run</th><th class="num">Bills</th><th class="num">Total</th><th>Check</th><th></th></tr></thead>
        <tbody>@forelse ($runs as $r)
            @php $ck = $checks[$r->day] ?? null; @endphp
            <tr><td class="nowrap">@if ($ck)<a href="{{ route('caboose.bill-check', ['day' => $r->day]) }}"><b>#{{ $ck->id }}</b></a>@else — @endif</td><td class="nowrap">{{ \Illuminate\Support\Carbon::parse($r->day)->format('n/j/Y') }}</td><td class="num">{{ number_format($r->n) }}</td><td class="num">${{ number_format((float) $r->total, 2) }}</td>
                <td>@if ($ck)@include('backend.partials.pill', ['text' => \App\Models\BillCheck::STATUSES[$ck->status][0], 'tone' => \App\Models\BillCheck::STATUSES[$ck->status][1]])
                    @php [$looked, $bad] = $ck->tally(); @endphp<div class="help">{{ $looked }} of {{ count($ck->sample) }} looked at{{ $bad ? ' · '.$bad.' with a problem' : '' }}</div>@else <span class="help">Not checked</span>@endif</td>
                <td>@if ($ck)<a class="btn sm ghost" href="{{ route('caboose.bill-check', ['day' => $r->day]) }}">Open</a>@else
                    <form method="post" action="{{ route('caboose.bill-check.start') }}">@csrf<input type="hidden" name="day" value="{{ $r->day }}"><button class="btn sm">Start Check</button></form>@endif</td></tr>
        @empty <tr><td colspan="6" class="empty">No bills yet.</td></tr> @endforelse</tbody>
    </table></div></div>

    @if ($open)
    @php [$looked, $bad] = $open->tally(); $marks = $open->marks ?? []; @endphp
    <div class="panel" id="check"><div class="panel-head"><h2>Check #{{ $open->id }}: {{ $open->billed_on->format('n/j/Y') }} Run</h2>@include('backend.partials.pill', ['text' => \App\Models\BillCheck::STATUSES[$open->status][0], 'tone' => \App\Models\BillCheck::STATUSES[$open->status][1]])</div>
        @if ($open->decided_at)<div class="panel-body help" style="padding-bottom:0">{{ ucfirst($open->status) }} by {{ $open->decider?->name }} on {{ $open->decided_at->format('n/j/Y g:i A') }}{{ $open->note ? ': '.$open->note : '' }}</div>@endif
        <div class="table-wrap"><table data-page="0">
        <thead><tr><th>Bill #</th><th>Account #</th><th>Period</th><th class="num">kWh</th><th class="num">Amount</th><th>Looked Over</th></tr></thead>
        <tbody>@foreach ($bills as $b)
            @php $m = $marks[$b->id] ?? null; @endphp
            <tr><td class="nowrap"><b>{{ $b->invoice ?: $b->reference }}</b></td><td class="nowrap">@include('backend.partials.account-link', ['c' => $b->customer])<div class="help">{{ $b->customer?->name }}</div></td>
                <td class="nowrap">{{ $b->period_start?->format('n/j') }}{{ $b->period_end ? '–'.$b->period_end->format('n/j/Y') : '' }}</td><td class="num">{{ number_format($b->kwh) }}</td><td class="num">${{ number_format($b->amount, 2) }}</td>
                <td>@if ($m)@include('backend.partials.pill', ['text' => $m['ok'] ? 'OK' : 'Problem', 'tone' => $m['ok'] ? 'ok' : 'bad'])<div class="help">{{ $m['by'] }}{{ $m['note'] ? ' · '.$m['note'] : '' }}</div>@endif
                    @if ($open->status !== 'released')
                    <form method="post" action="{{ route('caboose.bill-check.mark', [$open, $b]) }}" class="review-form">@csrf
                        <select name="ok" aria-label="Bill {{ $b->invoice ?: $b->reference }} looks"><option value="1">OK</option><option value="0" @selected($m && ! $m['ok'])>Problem</option></select>
                        <button class="btn sm">{{ $m ? 'Change' : 'Save' }}</button>
                        <input name="note" maxlength="300" placeholder="What's wrong (for a problem)" aria-label="What's wrong" value="{{ $m['note'] ?? '' }}" style="grid-column:1/-1"></form>
                    @endif</td></tr>
        @endforeach</tbody>
    </table></div>
        <div class="panel-body">
            <form method="post" action="{{ route('caboose.bill-check.decide', $open) }}" class="filters">@csrf
                <label for="bc-do">This run</label><select id="bc-do" name="do">@if ($open->status !== 'released')<option value="released">Release it</option>@endif @if ($open->status !== 'held')<option value="held">Hold it</option>@endif</select>
                <input name="note" maxlength="500" placeholder="Why (needed to hold)" aria-label="Why">
                <button class="btn sm">Save</button>
                <span class="help">{{ $looked }} of {{ count($open->sample) }} looked at{{ $bad ? ', '.$bad.' with a problem' : '' }}.</span>
            </form>
        </div>
    </div>
    @endif
@endsection

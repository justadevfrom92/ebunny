@extends('backend.layouts.app')

@section('crumb', 'Bill Dispute #'.$d->id)

@section('content')
    @include('backend.partials.page-head', ['title' => 'Bill Dispute #'.$d->id, 'sub' => $d->customer->name.' · '.$d->customer->account])
    <div class="panel"><div class="panel-body"><dl class="kv">
        <dt>Account</dt><dd>@include('backend.partials.account-link', ['c' => $d->customer]) {{ $d->customer->name }}</dd>
        <dt>Bill</dt><dd>{{ $d->bill ? $d->bill->reference.' · '.$d->bill->billed_on->format('n/j/Y').' · $'.number_format($d->bill->amount, 2) : '—' }}</dd>
        <dt>Amount in Question</dt><dd>${{ number_format($d->amount, 2) }}</dd>
        <dt>What They Say</dt><dd>{{ $d->reason }}</dd>
        <dt>Opened</dt><dd>{{ $d->created_at->format('n/j/Y g:i A') }} by {{ $d->opener?->name ?? '—' }}</dd>
        <dt>Deadline</dt><dd>{{ $d->due_by->format('n/j/Y') }}</dd>
        <dt>Status</dt><dd>@include('backend.partials.pill', ['text' => ucfirst($d->status), 'tone' => $d->status === 'open' ? 'warn' : ($d->status === 'credited' ? 'ok' : 'muted')])</dd>
        @if ($d->status !== 'open')
            <dt>Settled</dt><dd>{{ $d->resolved_at?->format('n/j/Y g:i A') }} by {{ $d->resolver?->name ?? '—' }}</dd>
            @if ($d->credit_amount)<dt>Credit</dt><dd>${{ number_format($d->credit_amount, 2) }} (approved in Caboose → Credits & Debits)</dd>@endif
            <dt>Outcome</dt><dd>{{ $d->resolution }}</dd>
        @endif
    </dl></div></div>
    @if ($d->status === 'open')
        <form method="post" action="{{ route('corral.disputes.resolve', $d) }}" class="panel simple-form">@csrf
            <div class="panel-head"><h2>Settle It</h2></div>
            <div class="panel-body form-grid">
                <label for="d-out">Outcome</label><select id="d-out" name="outcome" data-show-for style="max-width:320px">
                    <option value="credited" @selected(old('outcome') === 'credited')>Credit the customer</option><option value="denied" @selected(old('outcome') === 'denied')>Bill was right (deny)</option></select>
                <label for="d-amt" data-for="credited">Credit ($)</label><div data-for="credited"><input id="d-amt" name="credit_amount" type="number" step="0.01" min="0.01" max="{{ $d->amount }}" value="{{ old('credit_amount', $d->amount) }}" style="max-width:160px">
                    @error('credit_amount')<div class="err">{{ $message }}</div>@enderror</div>
                <label for="d-res">What You Found</label><div><textarea id="d-res" name="resolution" required maxlength="2000">{{ old('resolution') }}</textarea>@error('resolution')<div class="err">{{ $message }}</div>@enderror</div>
            </div>
            <div class="panel-body actions"><button class="btn cyan">Save</button><a class="btn ghost" href="{{ route('corral.disputes') }}">Cancel</a></div>
        </form>
    @endif
@endsection

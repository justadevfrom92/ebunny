@extends('backend.layouts.app')

@section('crumb', 'Unmatched Payments')

{{-- Money received without an account: put it on one, or send it back --}}
@section('content')
    @include('backend.partials.page-head', ['title' => 'Unmatched Payments', 'sub' => 'Payments that came in without an account number we could match. Put each on the right account, or mark it sent back. Oldest first.'])
    @if ($errors->any())<div class="alert bad" role="alert">{{ $errors->first() }}</div>@endif

    <div class="grid-3 stat-row">
        @foreach (\App\Models\UnmatchedPayment::STATUSES as $k => [$l])
            <div class="stat"><span>{{ $l }}</span><strong>{{ (int) ($counts[$k]->n ?? 0) }}</strong><small>${{ number_format((float) ($counts[$k]->total ?? 0), 2) }}</small></div>
        @endforeach
    </div>

    <form method="post" action="{{ route('caboose.unmatched.store') }}" class="panel">@csrf
        <div class="panel-head"><h2>Add a Payment</h2></div>
        <div class="panel-body unmatched-form">
            <div class="field"><label for="u-date">Received</label><input id="u-date" type="date" name="received_on" required value="{{ old('received_on', today()->toDateString()) }}" max="{{ today()->toDateString() }}"></div>
            <div class="field"><label for="u-amt">Amount ($)</label><input id="u-amt" type="number" name="amount" step="0.01" min="0.01" max="100000" required value="{{ old('amount') }}"></div>
            <div class="field"><label for="u-method">How</label><select id="u-method" name="method">@foreach (\App\Models\UnmatchedPayment::METHODS as $m)<option @selected(old('method') === $m)>{{ $m }}</option>@endforeach</select></div>
            <div class="field"><label for="u-ref">Check or Reference #</label><input id="u-ref" name="reference" maxlength="80" value="{{ old('reference') }}"></div>
            <div class="field"><label for="u-payer">Payer Name</label><input id="u-payer" name="payer" maxlength="120" value="{{ old('payer') }}"></div>
            <div class="field"><label for="u-note">Note</label><input id="u-note" name="note" maxlength="300" value="{{ old('note') }}"></div>
            <div><button class="btn cyan">Add Payment</button></div>
        </div>
    </form>

    <form method="get" class="filters">
        <label>Show <select name="status" data-autosubmit>@foreach (\App\Models\UnmatchedPayment::STATUSES as $k => [$l])<option value="{{ $k }}" @selected($status === $k)>{{ $l }} ({{ (int) ($counts[$k]->n ?? 0) }})</option>@endforeach</select></label>
    </form>

    <div class="panel"><div class="table-wrap"><table>
        <thead><tr><th>Payment #</th><th>Received</th><th class="num">Amount</th><th>How</th><th>Payer</th><th>{{ $status === 'open' ? 'Might Be' : 'Account #' }}</th><th>{{ $status === 'open' ? 'Do' : 'Done' }}</th></tr></thead>
        <tbody>@forelse ($rows as $r)
            <tr><td class="nowrap"><b>#{{ $r->id }}</b></td><td class="nowrap">{{ $r->received_on->format('n/j/Y') }}<div class="help">{{ $r->received_on->diffForHumans(null, true) }} ago</div></td>
                <td class="num">${{ number_format($r->amount, 2) }}</td><td>{{ $r->method }}@if ($r->reference)<div class="help">#{{ $r->reference }}</div>@endif</td>
                <td class="wrap">{{ $r->payer ?? '—' }}@if ($r->note)<div class="help">{{ $r->note }}</div>@endif</td>
                @if ($r->status === 'open')
                    <td class="wrap">@forelse ($r->suggestions() as $s)<div>@include('backend.partials.account-link', ['c' => $s]) <span class="help">{{ $s->name }} · owes ${{ number_format((float) $s->balance, 2) }}</span></div>@empty <span class="help">No likely match</span>@endforelse</td>
                    <td><form method="post" action="{{ route('caboose.unmatched.resolve', $r) }}" class="review-form">@csrf
                        <select name="do" aria-label="What to do with payment #{{ $r->id }}"><option value="apply">Put on account</option><option value="return">Sent back</option></select>
                        <input name="account" inputmode="numeric" maxlength="20" placeholder="Account #" aria-label="Account number" value="{{ $r->suggestions()->first()?->account }}"><button class="btn sm">Save</button>
                        <input name="note" maxlength="300" placeholder="How it was sent back" aria-label="How it was sent back" style="grid-column:1/-1"></form></td>
                @else
                    <td class="nowrap">@include('backend.partials.account-link', ['c' => $r->customer])</td><td>@include('backend.partials.pill', ['text' => \App\Models\UnmatchedPayment::STATUSES[$r->status][0], 'tone' => \App\Models\UnmatchedPayment::STATUSES[$r->status][1]])<div class="help">{{ $r->resolver?->name }} · {{ $r->resolved_at?->format('n/j/Y') }}</div></td>
                @endif</tr>
        @empty <tr><td colspan="7" class="empty">Nothing here.</td></tr> @endforelse</tbody>
    </table></div>@include('backend.partials.pager', ['p' => $rows])</div>
@endsection

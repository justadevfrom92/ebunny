@extends('backend.layouts.app')

@section('crumb', 'Save Offers')

{{-- Offers staff can make before a move-out or cancel (shown on those Actions), and how often each one keeps the customer --}}
@section('content')
    @include('backend.partials.page-head', ['title' => 'Save Offers', 'sub' => 'What staff can offer a customer who wants to leave. The offers that fit show on the account\'s Move Out and Cancel Order actions, and staff record whether the customer stayed. Last 90 days.'])

    <div class="panel"><div class="panel-head"><h2>Offers</h2><span class="muted">{{ $offers->count() }}</span></div><div class="table-wrap"><table>
        <thead><tr><th>Offer #</th><th>Offer</th><th>Fits</th><th class="num">Credit</th><th class="num">Offered</th><th class="num">Stayed</th><th class="num">Save Rate</th><th>Status</th></tr></thead>
        <tbody>@forelse ($offers as $o)
            @php $st = $stats->get($o->id); $n = (int) ($st->n ?? 0); $saved = (int) ($st->saved ?? 0); @endphp
            <tr><td class="nowrap"><a href="{{ route('corral.save-offers', ['edit' => $o->id]) }}#offer-form"><b>#{{ $o->id }}</b></a></td><td class="wrap"><b>{{ $o->name }}</b><div class="help">{{ Str::limit($o->script, 90) }}</div></td>
                <td class="wrap">{{ collect($o->reasons)->map(fn ($r) => config('corral.leave_reasons.'.$r))->filter()->implode(', ') }}</td>
                <td class="num">{{ $o->credit ? '$'.number_format($o->credit, 2) : '—' }}</td><td class="num">{{ $n }}</td><td class="num">{{ $saved }}</td><td class="num">{{ $n ? round($saved / $n * 100).'%' : '—' }}</td>
                <td>@include('backend.partials.pill', ['text' => $o->active ? 'On' : 'Off', 'tone' => $o->active ? 'ok' : ''])</td></tr>
        @empty <tr><td colspan="8" class="empty">No offers yet.</td></tr> @endforelse</tbody>
    </table></div></div>

    <div class="panel"><div class="panel-head"><h2>By Reason for Leaving</h2></div><div class="table-wrap"><table>
        <thead><tr><th>Reason</th><th class="num">Offers Made</th><th class="num">Stayed</th><th class="num">Save Rate</th></tr></thead>
        <tbody>@forelse ($byReason as $r)
            <tr><td>{{ config('corral.leave_reasons.'.($r->reason ?? 'none')) ?? 'Didn\'t say' }}</td><td class="num">{{ $r->n }}</td><td class="num">{{ $r->saved }}</td><td class="num">{{ $r->n ? round($r->saved / $r->n * 100).'%' : '—' }}</td></tr>
        @empty <tr><td colspan="4" class="empty">No offers made yet.</td></tr> @endforelse</tbody>
    </table></div></div>

    <form method="post" action="{{ $edit ? route('corral.save-offers.update', $edit) : route('corral.save-offers.store') }}" class="panel" id="offer-form">@csrf @if ($edit) @method('put') @endif
        <div class="panel-head"><h2>{{ $edit ? 'Edit Offer #'.$edit->id : 'Add an Offer' }}</h2></div>
        <div class="panel-body form-stack">
            <div class="field"><label for="so-name">Name</label><input id="so-name" name="name" maxlength="100" required value="{{ old('name', $edit?->name) }}" placeholder="e.g. Lower renewal rate"></div>
            <div class="field"><label>Fits These Reasons</label><div class="check-list">@foreach (collect(config('corral.leave_reasons'))->except('none') as $k => $l)<label class="check"><input type="checkbox" name="reasons[]" value="{{ $k }}" @checked(in_array($k, old('reasons', $edit?->reasons ?? []), true))> {{ $l }}</label>@endforeach</div>
                @error('reasons')<div class="help" style="color:var(--red)">{{ $message }}</div>@enderror</div>
            <div class="field"><label for="so-script">What to Say</label><textarea id="so-script" name="script" rows="3" maxlength="2000" required>{{ old('script', $edit?->script) }}</textarea></div>
            <div class="field"><label for="so-credit">Bill Credit ($)</label><input id="so-credit" name="credit" type="number" step="0.01" min="0" max="500" value="{{ old('credit', $edit?->credit) }}" placeholder="None"><div class="help">Added as a pending bill credit when the customer stays.</div></div>
            <input type="hidden" name="active" value="0"><label class="check"><input type="checkbox" name="active" value="1" @checked(old('active', $edit?->active ?? true))> On (staff see it)</label>
            <div class="actions"><button class="btn cyan">{{ $edit ? 'Save Offer' : 'Add Offer' }}</button>@if ($edit)<a class="btn ghost" href="{{ route('corral.save-offers') }}">Cancel</a>@endif</div>
        </div>
    </form>

    <div class="panel"><div class="panel-head"><h2>Recent Offers Made</h2><span class="muted">{{ $recent->total() }}</span></div><div class="table-wrap"><table>
        <thead><tr><th>Account #</th><th>Date</th><th>Offer</th><th>Reason</th><th>Before</th><th>Result</th><th>By</th></tr></thead>
        <tbody>@forelse ($recent as $a)
            <tr><td class="nowrap">@include('backend.partials.account-link', ['c' => $a->customer])</td><td class="nowrap">{{ $a->created_at->setTimezone('America/Chicago')->format('n/j/Y g:i A') }}</td><td>{{ $a->offer?->name ?? '—' }}</td>
                <td>{{ config('corral.leave_reasons.'.($a->reason ?? 'none')) ?? '—' }}</td><td>{{ $a->action === 'move-out' ? 'Move out' : 'Cancel order' }}</td>
                <td>@include('backend.partials.pill', ['text' => $a->outcome === 'saved' ? 'Stayed' : 'Said no', 'tone' => $a->outcome === 'saved' ? 'ok' : ''])</td><td class="nowrap">{{ $a->user?->name ?? '—' }}</td></tr>
        @empty <tr><td colspan="7" class="empty">None yet.</td></tr> @endforelse</tbody>
    </table></div>
    @include('backend.partials.pager', ['p' => $recent])
    </div>
@endsection

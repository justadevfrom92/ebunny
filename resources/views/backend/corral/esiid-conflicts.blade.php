@extends('backend.layouts.app')

@section('crumb', 'ESIID Conflicts')

{{-- Pending enrollments that will run into trouble at the utility: a switch hold, or the ESIID is already on another of our accounts --}}
@section('content')
    @include('backend.partials.page-head', ['title' => 'ESIID Conflicts', 'sub' => 'Pending move-ins and switches whose ESIID has a switch hold, or is on another of our accounts that\'s on flow or pending. Checked every day; new ones go to the ESIID Conflicts work queue.'])
    <div class="grid-4 stat-row">
        <div class="stat"><span>Switch Holds</span><strong>{{ $counts['hold'] }}</strong><small>pending enrollments on a held ESIID</small></div>
        <div class="stat"><span>Shared ESIIDs</span><strong>{{ $counts['shared'] }}</strong><small>also on another account</small></div>
        <div class="stat"><span>Holds on File</span><strong>{{ $holds->total() }}</strong><small>not released</small></div>
    </div>
    <div class="panel"><div class="panel-head"><h2>Conflicts</h2><span class="muted">{{ number_format($rows->total()) }}</span></div><div class="table-wrap"><table>
        <thead><tr><th>Account</th><th>Customer</th><th>ESIID</th><th>Status</th><th>Conflict</th></tr></thead>
        <tbody>@forelse ($rows as $r)
            <tr><td class="nowrap">@include('backend.partials.account-link', ['c' => $r['customer']])</td><td>{{ $r['customer']->name }}<div class="help">{{ $r['customer']->address }}</div></td>
                <td class="nowrap mono">{{ $r['customer']->esiid }}</td><td class="nowrap">{{ $r['customer']->status }}</td>
                <td>@include('backend.partials.pill', ['text' => $r['kind'] === 'hold' ? 'Switch hold' : 'Two accounts', 'tone' => $r['kind'] === 'hold' ? 'bad' : 'warn'])
                    <div class="help">@if ($r['other'])Also on account @include('backend.partials.account-link', ['c' => $r['other']]) ({{ $r['other']->name }}, {{ $r['other']->status }})@else{{ $r['detail'] }}@endif</div></td></tr>
        @empty <tr><td colspan="5" class="empty">No ESIID conflicts.</td></tr> @endforelse</tbody>
    </table></div>
    @include('backend.partials.pager', ['p' => $rows])
    </div>
    <div class="panel"><div class="panel-head"><h2>Switch Holds</h2><span class="help">from the utility; release when they lift it</span></div><div class="table-wrap"><table>
        <thead><tr><th>Hold #</th><th>ESIID</th><th>Since</th><th>Reason</th><th>Added By</th><th></th></tr></thead>
        <tbody>@forelse ($holds as $h)
            <tr><td class="nowrap"><b>#{{ $h->id }}</b></td><td class="nowrap mono">{{ $h->esiid }}</td><td class="nowrap">{{ $h->placed_on->format('n/j/Y') }}</td><td class="wrap">{{ $h->reason }}</td><td>{{ $h->creator?->name ?? '—' }}</td>
                <td><form method="post" action="{{ route('corral.esiid-holds.release', $h) }}" data-confirm="Release the switch hold on {{ $h->esiid }}?">@csrf<button class="btn sm ghost">Release</button></form></td></tr>
        @empty <tr><td colspan="6" class="empty">No switch holds on file.</td></tr> @endforelse</tbody>
    </table></div>
    @include('backend.partials.pager', ['p' => $holds])
    </div>
    <form method="post" action="{{ route('corral.esiid-holds.store') }}" class="panel simple-form">@csrf
        <div class="panel-head"><h2>Add a Switch Hold</h2></div>
        <div class="panel-body form-grid">
            <label for="eh-esiid">ESIID</label><div><input id="eh-esiid" name="esiid" required maxlength="40" value="{{ old('esiid') }}" class="mono" style="max-width:320px">@error('esiid')<div class="err">{{ $message }}</div>@enderror</div>
            <label for="eh-reason">Reason</label><div><input id="eh-reason" name="reason" required maxlength="200" value="{{ old('reason') }}" placeholder="e.g. Meter tampering hold from the utility">@error('reason')<div class="err">{{ $message }}</div>@enderror</div>
            <label for="eh-on">Since</label><div><input id="eh-on" name="placed_on" type="date" required value="{{ old('placed_on', today()->toDateString()) }}" max="{{ today()->toDateString() }}" style="max-width:200px">@error('placed_on')<div class="err">{{ $message }}</div>@enderror</div>
        </div>
        <div class="panel-body actions"><button class="btn cyan">Add Hold</button></div>
    </form>
@endsection

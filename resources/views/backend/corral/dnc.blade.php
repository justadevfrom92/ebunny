@extends('backend.layouts.app')

@section('crumb', 'Do Not Call')

{{-- Numbers staff don't call. The call button is hidden for them in Corral. Texts and emails aren't affected. --}}
@section('content')
    @include('backend.partials.page-head', ['title' => 'Do Not Call', 'sub' => 'Numbers that asked not to be called. Corral hides the call button for them and won\'t book call backs to them. Texts and emails aren\'t affected.'])
    <div class="grid-2">
        <form method="post" action="{{ route('corral.dnc.store') }}" class="panel">@csrf
            <div class="panel-head"><h2>Add a Number</h2></div><div class="panel-body form-stack">
                <div class="field"><label for="d-phone">Phone</label><input id="d-phone" name="phone" required inputmode="tel" value="{{ old('phone') }}" placeholder="(512) 555-0142"></div>
                <div class="field"><label for="d-reason">Reason</label><input id="d-reason" name="reason" maxlength="200" value="{{ old('reason') }}" placeholder="e.g. Asked on a call 12/2"></div>
                <button class="btn cyan">Add to Do Not Call</button>
            </div></form>
        <form method="get" class="panel"><div class="panel-head"><h2>Find a Number</h2></div><div class="panel-body form-stack">
            <div class="field"><label for="d-q">Phone</label><input id="d-q" name="q" value="{{ $q }}" inputmode="tel"></div>
            <div class="actions"><button class="btn">Find</button>@if ($q)<a class="btn ghost" href="{{ route('corral.dnc') }}">Clear</a>@endif</div>
        </div></form>
    </div>
    <div class="panel"><div class="panel-head"><h2>Numbers</h2><span class="muted">{{ number_format($items->total()) }}</span></div><div class="table-wrap"><table>
        <thead><tr><th>Entry #</th><th>Added</th><th>Phone</th><th>Account</th><th>Reason</th><th>Added By</th><th></th></tr></thead>
        <tbody>@forelse ($items as $d)
            <tr><td class="nowrap"><b>#{{ $d->id }}</b></td><td class="nowrap">{{ $d->created_at->format('n/j/Y') }}</td><td class="mono nowrap">{{ \App\Models\DoNotCall::display($d->phone) }}</td>
                <td>@if ($d->customer)<a class="mono" href="{{ route('corral.customers.show', $d->customer) }}">{{ $d->customer->account }}</a><div class="help">{{ $d->customer->name }}</div>@else — @endif</td>
                <td class="wrap">{{ $d->reason ?: '—' }}</td><td>{{ $d->user?->name ?? 'System' }}</td>
                <td><form method="post" action="{{ route('corral.dnc.destroy', $d) }}" class="inline" data-confirm="Take {{ \App\Models\DoNotCall::display($d->phone) }} off Do Not Call?|Staff will see the call button for this number again.|Take Off">@csrf @method('delete')<button class="btn sm ghost">Take Off</button></form></td></tr>
        @empty <tr><td colspan="7" class="empty">{{ $q ? 'That number isn\'t on the list.' : 'No numbers on the list.' }}</td></tr> @endforelse</tbody>
    </table></div>
    @include('backend.partials.pager', ['p' => $items])
    </div>
@endsection

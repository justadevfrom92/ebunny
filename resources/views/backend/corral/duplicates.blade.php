@extends('backend.layouts.app')

@section('crumb', 'Duplicate Accounts')

{{-- Accounts that look like the same customer; merge from the account to keep --}}
@section('content')
    @include('backend.partials.page-head', ['title' => 'Duplicate Accounts', 'sub' => 'Accounts that share an email, phone, ESIID, or name and ZIP. Open the account to keep and merge the other into it.'])
    <div class="panel"><div class="panel-head"><h2>Possible Duplicates</h2><span class="muted">{{ number_format($groups->total()) }} {{ Str::plural('group', $groups->total()) }}</span>
        <form method="get"><select name="match" aria-label="Match" data-autosubmit><option value="">-- Any Match --</option>
            @foreach (\App\Support\Duplicates::MATCHES as $k => $l)<option value="{{ $k }}" @selected($match === $k)>{{ $l }}</option>@endforeach</select></form></div>
        @forelse ($groups as $g)
            <div class="dup-group">
                <h3>{{ \App\Support\Duplicates::MATCHES[$g['match']] }}: <span class="mono">{{ $g['value'] }}</span> <span class="muted">· {{ $g['customers']->count() }} accounts</span></h3>
                <div class="table-wrap"><table>
                    <thead><tr><th>Account</th><th>Created</th><th>Customer</th><th>Status</th><th>Balance</th><th>Merge</th></tr></thead>
                    <tbody>@foreach ($g['customers'] as $c)
                        @php $others = $g['customers']->where('id', '!=', $c->id); @endphp
                        <tr><td class="mono"><a href="{{ route('corral.customers.show', $c) }}"><b>{{ $c->account }}</b></a></td><td class="nowrap">{{ $c->created_at->format('n/j/Y') }}</td>
                            <td>{{ $c->name }}<div class="help">{{ $c->email }} · {{ $c->phone }}</div><div class="help">{{ $c->address }}, {{ $c->city }} {{ $c->zip }}</div></td>
                            <td>@include('backend.partials.pill', ['text' => $c->status, 'tone' => $c->statusTone()])</td>
                            <td class="nowrap">${{ number_format((float) $c->balance, 2) }}</td>
                            <td>@foreach ($others as $o)<a class="btn sm ghost" href="{{ route('corral.customers.action', [$c, 'merge-account']).'?account='.$o->account }}">Keep this, merge {{ $o->account }}</a> @endforeach</td></tr>
                    @endforeach</tbody>
                </table></div>
            </div>
        @empty <div class="panel-body empty">No duplicate accounts found.</div> @endforelse
        @include('backend.partials.pager', ['p' => $groups])
    </div>
@endsection

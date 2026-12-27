@extends('backend.layouts.app')

@section('crumb', 'Wrong Utility Area')

{{-- Open accounts whose service ZIP is in a different utility area (market) than the account is set to --}}
@section('content')
    @include('backend.partials.page-head', ['title' => 'Wrong Utility Area', 'sub' => 'Open accounts whose service address ZIP belongs to a different utility area than the account is set to. The plan, rates and utility may be wrong.'])

    <div class="panel"><div class="panel-head"><h2>Accounts</h2><span class="muted">{{ number_format($rows->total()) }}</span></div><div class="table-wrap"><table>
        <thead><tr><th>Customer #</th><th>Account</th><th>Name</th><th>Status</th><th>ZIP</th><th>Account's Area</th><th>ZIP's Area</th></tr></thead>
        <tbody>@forelse ($rows as [$c, $m])
            <tr><td class="nowrap"><a href="{{ route('corral.customers.show', $c) }}"><b>#{{ $c->id }}</b></a></td><td>@include('backend.partials.account-link', ['c' => $c])</td><td>{{ $c->name }}</td><td>{{ $c->status }}</td>
                <td class="mono">{{ $c->zip }}</td><td>{{ $c->market?->name ?? '—' }}</td><td><b>{{ $m->name }}</b></td></tr>
        @empty <tr><td colspan="7" class="empty">Every open account's ZIP matches its utility area.</td></tr> @endforelse</tbody>
    </table></div>
    @include('backend.partials.pager', ['p' => $rows])
    </div>
@endsection

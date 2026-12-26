@extends('backend.layouts.app')

@section('crumb', 'Coworker Accounts')

{{-- Leads: every time someone opened a coworker's own customer account --}}
@section('content')
    @include('backend.partials.page-head', ['title' => 'Coworker Accounts', 'sub' => 'Each time someone opened a coworker\'s own customer account. A staff member\'s account is the one on their staff record in Sheriff, or a customer with the same email.'])
    <div class="panel"><div class="panel-head"><h2>Visits</h2><span class="muted">{{ $views->total() }}</span></div><div class="table-wrap"><table>
        <thead><tr><th>Visit #</th><th>When</th><th>Opened By</th><th>Account #</th><th>Whose Account</th></tr></thead>
        <tbody>@forelse ($views as $v)
            <tr><td class="nowrap"><b>#{{ $v->id }}</b></td><td class="nowrap">{{ $v->created_at->setTimezone('America/Chicago')->format('n/j/Y g:i A') }}</td><td>{{ $v->user?->name ?? '—' }}</td>
                <td class="nowrap">@include('backend.partials.account-link', ['c' => $v->customer])</td>
                <td>{{ $v->coworker?->name }} @if ($v->coworker_id === $v->user_id)@include('backend.partials.pill', ['text' => 'Their own', 'tone' => 'warn'])@endif</td></tr>
        @empty <tr><td colspan="5" class="empty">No visits.</td></tr> @endforelse</tbody>
    </table></div>@include('backend.partials.pager', ['p' => $views])</div>

    <div class="panel"><div class="panel-head"><h2>Staff With a Customer Account</h2><span class="muted">{{ $linked->count() }}</span></div><div class="table-wrap"><table data-page="10">
        <thead><tr><th>Staff</th><th>Account #</th></tr></thead>
        <tbody>@forelse ($linked as $u)<tr><td>{{ $u->name }}</td><td class="mono">{{ $u->customer_account }}</td></tr>@empty <tr><td colspan="2" class="empty">None set in Sheriff.</td></tr>@endforelse</tbody>
    </table></div></div>
@endsection

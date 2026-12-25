@extends('backend.layouts.app')

@section('crumb', 'Unused Accounts')

{{-- Active staff accounts with no sign-in for N days (STAFF_UNUSED_DAYS) --}}
@section('content')
    @include('backend.partials.page-head', ['title' => 'Unused Accounts', 'sub' => 'Staff accounts that are on but nobody has signed in to for '.$days.' days or more (or ever, if added more than '.$days.' days ago). Sheriff gets a weekly notification.'])
    <form method="post" action="{{ route('sheriff.unused-staff.off') }}" class="panel" data-confirm="Turn off the picked accounts?|They can't sign in until someone turns them back on in the Staff Directory.|Turn Off">@csrf
        <div class="panel-head"><h2>Accounts</h2><span class="muted">{{ $users->count() }}</span>@if ($users->isNotEmpty())<button class="btn sm red">Turn Off Picked</button>@endif</div>
        <div class="table-wrap"><table>
        <thead><tr><th class="check-col"><input type="checkbox" aria-label="Pick all" data-check-all="ids[]"></th><th>Staff #</th><th>Last Sign-in</th><th>Name</th><th>Role</th><th>Added</th></tr></thead>
        <tbody>@forelse ($users as $u)
            @php $url = route('sheriff.users.show', $u); @endphp
            <tr class="click" data-href="{{ $url }}"><td class="check-col">@unless ($u->is(auth()->user()))<input type="checkbox" name="ids[]" value="{{ $u->id }}" aria-label="Pick {{ $u->name }}">@endunless</td>
                <td class="nowrap"><a href="{{ $url }}"><b>#{{ $u->id }}</b></a></td>
                <td class="nowrap">{{ $u->last_login_at ? $u->last_login_at->format('n/j/Y') : 'Never' }}@if ($u->last_login_at)<div class="help">{{ $u->last_login_at->diffForHumans() }}</div>@endif</td>
                <td><b>{{ $u->name }}</b><div class="help">{{ $u->email }}</div></td><td>{{ $u->role?->name ?? '—' }}</td><td class="nowrap">{{ $u->created_at->format('n/j/Y') }}</td></tr>
        @empty <tr><td colspan="6" class="empty">Every staff account has been used in the last {{ $days }} days.</td></tr> @endforelse</tbody>
    </table></div></form>
@endsection

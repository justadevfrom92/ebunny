@extends('backend.layouts.app')

@section('crumb', 'Shared Sign-ins')

{{-- Staff accounts active from two IP addresses at once (Log in as left out) --}}
@section('content')
    @include('backend.partials.page-head', ['title' => 'Shared Sign-ins', 'sub' => 'Staff accounts active from more than one IP address within '.config('admin.shared_login_minutes').' minutes. Log in as isn\'t counted. The person and Sheriff are told, once a day per person.'])
    <div class="panel"><div class="panel-head"><h2>Right Now</h2><span class="muted">{{ $now->count() }}</span></div><div class="table-wrap"><table>
        <thead><tr><th>Staff</th><th>Places</th></tr></thead>
        <tbody>@forelse ($now as $uid => $places)
            <tr><td><a href="{{ route('sheriff.users.show', $uid) }}"><b>{{ $users[$uid]->name ?? 'User #'.$uid }}</b></a></td>
                <td class="wrap">@foreach ($places as $p)<div><span class="mono">{{ $p['ip'] }}</span> · {{ \Illuminate\Support\Str::limit($p['user_agent'], 70) }} <span class="help">active {{ \Illuminate\Support\Carbon::parse($p['last_active'])->diffForHumans() }}</span></div>@endforeach</td></tr>
        @empty <tr><td colspan="2" class="empty">No account is signed in from two places right now.</td></tr> @endforelse</tbody>
    </table></div></div>
    <div class="panel"><div class="panel-head"><h2>Alerts</h2><span class="muted">{{ $alerts->total() }}</span></div><div class="table-wrap"><table>
        <thead><tr><th>Alert #</th><th>Date</th><th>Staff</th><th>Places</th></tr></thead>
        <tbody>@forelse ($alerts as $a)
            @php $u = $a->user ? route('sheriff.users.show', $a->user) : null; @endphp
            <tr @if ($u) class="click" data-href="{{ $u }}" @endif><td class="nowrap">@if ($u)<a href="{{ $u }}"><b>#{{ $a->id }}</b></a>@else<b>#{{ $a->id }}</b>@endif</td><td class="nowrap">{{ $a->created_at->format('n/j/Y g:i A') }}</td>
                <td>{{ $a->user?->name ?? '—' }}</td><td class="wrap">{{ collect($a->places)->pluck('ip')->implode(', ') }}</td></tr>
        @empty <tr><td colspan="4" class="empty">No alerts yet.</td></tr> @endforelse</tbody>
    </table></div>
    @include('backend.partials.pager', ['p' => $alerts])
    </div>
@endsection

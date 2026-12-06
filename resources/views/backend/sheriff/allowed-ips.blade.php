@extends('backend.layouts.app')

@section('crumb', 'Allowed IPs')

{{-- While this list has any entries, staff sign in to the admin only from these addresses (office, VPN), except people allowed anywhere --}}
@section('content')
    @include('backend.partials.page-head', ['title' => 'Allowed IPs', 'sub' => $items->total() ? 'On: staff can sign in only from these addresses.' : 'Off: staff can sign in from anywhere. Add an address to turn it on.'])
    @error('range')<div class="alert bad" role="alert">{{ $message }}</div>@enderror

    <div class="banner-note">You're on <span class="mono">{{ $myIp }}</span>{{ $items->total() ? ($myIpListed ? ', which is on the list.' : ', which is not on the list'.(auth()->user()->ip_anywhere ? ' (you may sign in from anywhere).' : '.')) : '.' }}</div>

    <div class="panel"><div class="panel-head"><h2>Addresses</h2><span class="muted">{{ $items->total() }}</span></div><div class="table-wrap"><table>
        <thead><tr><th>Entry #</th><th>Added</th><th>Address or Range</th><th>Label</th><th><span class="sr-only">Remove</span></th></tr></thead>
        <tbody>@forelse ($items as $i)
            <tr><td class="nowrap"><b>#{{ $i->id }}</b></td><td class="nowrap">{{ $i->created_at->format('n/j/Y') }}<div class="help">{{ $i->creator?->name }}</div></td>
                <td class="mono">{{ $i->range }}</td><td>{{ $i->label }}</td>
                <td class="actions"><form method="post" action="{{ route('sheriff.allowed-ips.destroy', $i) }}" data-confirm="Remove {{ $i->range }}?|Staff on that address won't be able to sign in.|Remove">@csrf @method('delete')<button class="btn sm ghost">Remove</button></form></td></tr>
        @empty <tr><td colspan="5" class="empty">No addresses: staff can sign in from anywhere.</td></tr> @endforelse</tbody>
    </table></div>
    @include('backend.partials.pager', ['p' => $items])
    <form method="post" action="{{ route('sheriff.allowed-ips.store') }}" class="panel-body form-stack" style="border-top:1px solid var(--line)">@csrf
        <h3 style="margin:0">Add an Address</h3>
        <div class="field"><label for="ip-range">Address or Range</label><input id="ip-range" name="range" maxlength="50" required value="{{ old('range', $items->total() ? '' : $myIp) }}" placeholder="203.0.113.10 or 203.0.113.0/24"></div>
        <div class="field"><label for="ip-label">Label</label><input id="ip-label" name="label" maxlength="100" required value="{{ old('label') }}" placeholder="e.g. Austin HQ, VPN"></div>
        <button class="btn cyan">Add Address</button>
    </form>
    </div>

    <div class="panel"><div class="panel-head"><h2>May Sign In From Anywhere</h2><span class="muted">{{ $anywhere->count() }}</span></div><div class="table-wrap"><table data-page="0">
        <thead><tr><th>Name</th><th>Why</th></tr></thead>
        <tbody>@forelse ($anywhere as $u)
            <tr class="click" data-href="{{ route('sheriff.users.show', $u) }}"><td><a href="{{ route('sheriff.users.show', $u) }}"><b>{{ $u->name }}</b></a></td><td>{{ $u->ip_anywhere_reason }}</td></tr>
        @empty <tr><td colspan="2" class="empty">No one. Allow someone on their page in the Staff Directory.</td></tr> @endforelse</tbody>
    </table></div></div>
@endsection

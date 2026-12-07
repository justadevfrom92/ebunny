@extends('backend.layouts.app')

@section('crumb', 'Maintenance Mode')

{{-- Planned work: My Account and sign-up show a "back soon" page, the website a banner; the admin keeps working --}}
@section('content')
    @include('backend.partials.page-head', ['title' => 'Maintenance Mode', 'sub' => $current ? 'On: My Account and sign-up are paused; the website shows a notice.' : 'Off. Turn it on for planned work: My Account and sign-up pause and show your message; the rest of the website shows a banner. The admin keeps working.'])

    @if ($current)
        <div class="panel secure-panel"><div class="secure-head"><h2>Maintenance Mode Is On</h2></div>
            <div class="panel-body form-stack">
                <div class="site-notice-preview site-notice-preview-maintenance"><b>Planned maintenance</b> {{ $current->message }}</div>
                <p class="help">Turned on {{ $current->created_at->format('n/j/Y g:i A') }} by {{ $current->creator?->name ?? 'System' }}{{ $current->ends_at ? ' · turns itself off '.$current->ends_at->format('n/j/Y g:i A') : ' · stays on until turned off' }}</p>
                <form method="post" action="{{ route('lando.maintenance.off', $current) }}" data-confirm="Turn off maintenance mode?|My Account and sign-up open again right away.|Turn Off">@csrf<button class="btn danger">Turn Off</button></form>
            </div>
        </div>
    @else
        <form method="post" action="{{ route('lando.maintenance.on') }}" class="panel">@csrf
            <div class="panel-head"><h2>Turn On</h2></div>
            <div class="panel-body form-stack">
                <div class="field"><label for="m-msg">Message for Customers</label><input id="m-msg" name="message" maxlength="500" required value="{{ old('message', 'My Account and sign-up are down for planned maintenance. Your service isn\'t affected.') }}">
                    @error('message')<div class="help" style="color:var(--red)">{{ $message }}</div>@enderror</div>
                <div class="field"><label for="m-end">Turn Off Automatically (optional)</label><input id="m-end" name="ends_at" type="datetime-local" value="{{ old('ends_at') }}">
                    @error('ends_at')<div class="help" style="color:var(--red)">{{ $message }}</div>@enderror</div>
                <button class="btn cyan">Turn On Maintenance Mode</button>
            </div>
        </form>
    @endif

    <div class="panel"><div class="panel-head"><h2>History</h2><span class="muted">{{ $past->total() }}</span></div><div class="table-wrap"><table>
        <thead><tr><th>Window #</th><th>Turned On</th><th>Message</th><th>Status</th></tr></thead>
        <tbody>@forelse ($past as $w)
            <tr><td class="nowrap"><b>#{{ $w->id }}</b></td><td class="nowrap">{{ $w->created_at->format('n/j/Y g:i A') }}<div class="help">{{ $w->creator?->name }}</div></td>
                <td class="wrap">{{ $w->message }}</td>
                <td class="nowrap">@if ($w->isOn())@include('backend.partials.pill', ['text' => 'On', 'tone' => 'warn'])@else Off {{ ($w->ended_at ?? $w->ends_at)?->format('n/j g:i A') }}@if ($w->ender)<div class="help">{{ $w->ender->name }}</div>@endif @endif</td></tr>
        @empty <tr><td colspan="4" class="empty">Never used yet.</td></tr> @endforelse</tbody>
    </table></div>
    @include('backend.partials.pager', ['p' => $past])
    </div>
@endsection

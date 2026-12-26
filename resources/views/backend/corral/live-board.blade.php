@extends('backend.layouts.app')

@section('crumb', 'Live Board')

{{-- Leads: who's on a call, available, away or signed out right now, with today's shift and numbers. Refreshes every 30 seconds. --}}
@section('content')
    @include('backend.partials.page-head', ['title' => 'Live Board', 'sub' => 'Who\'s on a call, available, away or signed out right now. Updates every 30 seconds. Times are Central.'])

    <div class="grid-4 stat-row">
        <div class="stat"><span>On a Call</span><strong>{{ $counts['call'] ?? 0 }}</strong><small>right now</small></div>
        <div class="stat"><span>Available</span><strong>{{ ($counts['online'] ?? 0) + ($counts['busy'] ?? 0) }}</strong><small>signed in, not on a call{{ ($counts['busy'] ?? 0) ? ' ('.$counts['busy'].' busy)' : '' }}</small></div>
        <div class="stat"><span>Away or Out</span><strong>{{ ($counts['away'] ?? 0) + ($counts['out'] ?? 0) }}</strong><small>{{ $counts['away'] ?? 0 }} away · {{ $counts['out'] ?? 0 }} out of office</small></div>
        <div class="stat"><span>Waiting</span><strong>{{ $overdue + $unassigned }}</strong><small><a href="{{ route('corral.callbacks', ['show' => 'overdue']) }}">{{ $overdue }} overdue call {{ Str::plural('back', $overdue) }}</a> · {{ $unassigned }} unassigned {{ Str::plural('ticket', $unassigned) }}</small></div>
    </div>

    <div class="panel"><div class="panel-head"><h2>Staff</h2><span class="muted">{{ $people->count() }}</span></div><div class="table-wrap"><table>
        <thead><tr><th>Staff</th><th>Status</th><th>Shift Today</th><th class="num">Calls Today</th><th class="num">Open Tickets</th><th class="num">Call Backs Taken</th><th>Last Active</th></tr></thead>
        <tbody>@forelse ($people as $p)
            @php [$sLabel, $tone] = \App\Http\Controllers\Backend\Corral\FloorToolsController::BOARD[$p['status']]; @endphp
            <tr><td class="nowrap"><b>{{ $p['user']->name }}</b><div class="help">{{ $p['user']->role?->name }}</div></td>
                <td class="nowrap">@include('backend.partials.pill', ['text' => $sLabel, 'tone' => $tone === 'cyan' ? 'ok' : $tone])
                    @if ($p['call'])<div class="help">{{ $p['call']->direction === 'outbound' ? 'Calling' : 'With' }} {{ $p['call']->phone }} · {{ $p['call']->started_at->diffForHumans(['parts' => 1, 'syntax' => \Carbon\CarbonInterface::DIFF_ABSOLUTE]) }}</div>
                    @elseif ($p['status'] === 'out' && $p['user']->out_until)<div class="help">back {{ $p['user']->out_until->format('n/j') }}</div>@endif</td>
                <td class="nowrap">{{ $p['shift']?->hours() ?? '—' }}</td>
                <td class="num">{{ $p['calls'] }}</td><td class="num">{{ $p['tickets'] }}</td><td class="num">{{ $p['callbacks'] }}</td>
                <td class="nowrap">{{ $p['last'] ? $p['last']->setTimezone('America/Chicago')->format('n/j g:i A') : 'Never' }}</td></tr>
        @empty <tr><td colspan="7" class="empty">No staff.</td></tr> @endforelse</tbody>
    </table></div></div>
    <script>setTimeout(function tick() { if (document.hidden) { setTimeout(tick, 5000); return; } location.reload(); }, 30000);</script>
@endsection

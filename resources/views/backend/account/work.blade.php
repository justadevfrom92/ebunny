@extends('backend.layouts.app')

@section('crumb', 'My Work')

{{-- Everything waiting on you across the apps: your open tickets, approvals, follow-ups and reports still running --}}
@section('content')
    @include('backend.partials.page-head', ['title' => 'My Work', 'sub' => 'What\'s waiting on you across the apps.'])

    {{-- Shift handoff: notes from the last shift for your apps, and leaving one for the next --}}
    <div class="panel" id="handoff"><div class="panel-head"><h2>Shift Handoff</h2><span class="muted">{{ $handoffs->total() }} for you</span></div><div class="table-wrap"><table>
        <thead><tr><th>Note #</th><th>Left</th><th>For</th><th>Note</th><th><span class="sr-only">Got it</span></th></tr></thead>
        <tbody>@forelse ($handoffs as $h)
            <tr><td class="nowrap"><b>#{{ $h->id }}</b></td><td class="nowrap">{{ $h->created_at->format('n/j g:i A') }}<div class="help">{{ $h->author?->name ?? 'System' }}</div></td>
                <td class="nowrap">{{ $apps[$h->app]['name'] ?? $h->app }}</td>
                <td class="wrap">{{ $h->body }}@if ($h->customer)<div class="help">Account <a href="{{ route('corral.customers.show', $h->customer) }}" class="mono">{{ $h->customer->account }}</a> · {{ $h->customer->name }}</div>@endif</td>
                <td class="actions"><form method="post" action="{{ route('admin.account.handoff.read', $h) }}">@csrf<button class="btn sm ghost">Got It</button></form></td></tr>
        @empty <tr><td colspan="5" class="empty">No handoff notes for you.</td></tr> @endforelse</tbody>
    </table></div>
    @include('backend.partials.pager', ['p' => $handoffs])
    <form method="post" action="{{ route('admin.account.handoff') }}" class="panel-body form-stack" style="border-top:1px solid var(--line)">@csrf
        <h3 style="margin:0">Leave a Note for the Next Shift</h3>
        <div class="field"><label for="ho-app">For Everyone In</label><select id="ho-app" name="app">@foreach ($apps as $k => $a)<option value="{{ $k }}" @selected(old('app') === $k)>{{ $a['name'] }}</option>@endforeach</select></div>
        <div class="field"><label for="ho-body">Note</label><textarea id="ho-body" name="body" maxlength="2000" required placeholder="e.g. Waiting on CenterPoint for the Elm St. reconnect; call them back after 10 AM.">{{ old('body') }}</textarea>
            @error('body')<div class="help" style="color:var(--red)">{{ $message }}</div>@enderror</div>
        <div class="field"><label for="ho-acct">Account # (optional)</label><input id="ho-acct" name="account" maxlength="20" value="{{ old('account') }}">
            @error('account')<div class="help" style="color:var(--red)">{{ $message }}</div>@enderror</div>
        <button class="btn cyan">Leave Note</button>
        @if ($myHandoffs->isNotEmpty())<p class="help">Your notes in the last 2 days: @foreach ($myHandoffs as $m)#{{ $m->id }} ({{ $apps[$m->app]['name'] ?? $m->app }}, read by {{ $m->readers_count }})@if (! $loop->last), @endif @endforeach</p>@endif
    </form>
    </div>

    @if ($tickets)
        <div class="panel" id="tickets"><div class="panel-head"><h2>My Open Tickets</h2><span class="muted">{{ $tickets->total() }}</span></div><div class="table-wrap"><table>
            <thead><tr><th>Ticket #</th><th>Last Activity</th><th>Subject</th><th>Customer</th><th>Status</th><th>Priority</th></tr></thead>
            <tbody>@forelse ($tickets as $t)
                <tr class="click" data-href="{{ route('ranger.tickets.show', $t) }}"><td class="nowrap"><a href="{{ route('ranger.tickets.show', $t) }}"><b>{{ $t->number() }}</b></a></td>
                    <td class="nowrap">{{ ($t->last_activity_at ?? $t->created_at)->format('n/j/Y g:i A') }}</td><td class="wrap">{{ $t->subject }}</td>
                    <td class="nowrap">{{ $t->customer?->name ?? $t->name }}</td>
                    <td>@include('backend.partials.pill', ['text' => \App\Models\SupportTicket::STATUSES[$t->status][0] ?? $t->status, 'tone' => \App\Models\SupportTicket::STATUSES[$t->status][1] ?? ''])</td>
                    <td class="nowrap">{{ ucfirst($t->priority) }}</td></tr>
            @empty <tr><td colspan="6" class="empty">No open tickets assigned to you.</td></tr> @endforelse</tbody>
        </table></div>
        @include('backend.partials.pager', ['p' => $tickets])
        </div>
    @endif

    @if ($toApprove)
        <div class="panel" id="approvals"><div class="panel-head"><h2>Waiting for Your Approval</h2><span class="muted">{{ $toApprove->total() }}</span></div><div class="table-wrap"><table>
            <thead><tr><th>Lead Approval #</th><th>Date</th><th>Account</th><th>Change</th><th>Asked By</th></tr></thead>
            <tbody>@forelse ($toApprove as $a)
                <tr class="click" data-href="{{ route('corral.approvals.show', $a) }}"><td class="nowrap"><a href="{{ route('corral.approvals.show', $a) }}"><b>#{{ $a->id }}</b></a></td>
                    <td class="nowrap">{{ $a->created_at->format('n/j/Y g:i A') }}</td><td class="nowrap mono">{{ $a->customer?->account }}</td>
                    <td class="wrap"><b>{{ $a->label() }}</b>@if ($a->details())<div class="help">{{ $a->details() }}</div>@endif</td><td class="nowrap">{{ $a->requester?->name ?? '—' }}</td></tr>
            @empty <tr><td colspan="5" class="empty">Nothing waiting for you.</td></tr> @endforelse</tbody>
        </table></div>
        @include('backend.partials.pager', ['p' => $toApprove])
        </div>
    @endif

    @if ($myRequests)
        <div class="panel" id="requests"><div class="panel-head"><h2>My Lead Approval Requests</h2><span class="muted">{{ $myRequests->total() }}</span></div><div class="table-wrap"><table>
            <thead><tr><th>Lead Approval #</th><th>Date</th><th>Account</th><th>Change</th><th>Status</th></tr></thead>
            <tbody>@forelse ($myRequests as $a)
                <tr class="click" data-href="{{ route('corral.approvals.show', $a) }}"><td class="nowrap"><a href="{{ route('corral.approvals.show', $a) }}"><b>#{{ $a->id }}</b></a></td>
                    <td class="nowrap">{{ $a->created_at->format('n/j/Y g:i A') }}</td><td class="nowrap mono">{{ $a->customer?->account }}</td><td class="wrap">{{ $a->label() }}</td>
                    <td>@include('backend.partials.pill', ['text' => ['pending' => 'Waiting', 'approved' => 'Approved', 'denied' => 'Denied'][$a->status], 'tone' => ['pending' => 'warn', 'approved' => 'ok', 'denied' => 'bad'][$a->status]])</td></tr>
            @empty <tr><td colspan="5" class="empty">You haven't asked a Lead for anything.</td></tr> @endforelse</tbody>
        </table></div>
        @include('backend.partials.pager', ['p' => $myRequests])
        </div>
    @endif

    @if ($callbacks)
        <div class="panel" id="callbacks"><div class="panel-head"><h2>My Call Backs</h2><span class="muted">{{ $callbacks->total() }} due now</span></div><div class="table-wrap"><table>
            <thead><tr><th>Call Back #</th><th>When</th><th>Account #</th><th>Customer</th><th>Phone</th><th>About</th><th>Done</th></tr></thead>
            <tbody>@forelse ($callbacks as $cb)
                <tr><td class="nowrap"><b>#{{ $cb->id }}</b></td>
                    <td>{{ $cb->whenLabel() }}@if ($cb->call_until ? $cb->call_until->isPast() : $cb->call_at->lt(now()->subMinutes(config('corral.callbacks.overdue_minutes')))) <span class="pill bad">Late</span>@elseif ($cb->call_at->isPast()) <span class="pill warn">Now</span>@endif</td>
                    <td class="nowrap">@include('backend.partials.account-link', ['c' => $cb->customer])</td><td>{{ $cb->customer?->name }}</td><td class="nowrap">{{ $cb->phone }}</td><td class="wrap">{{ $cb->reason }}@if ($cb->details)<div class="help">{{ $cb->details }}</div>@endif</td>
                    <td><form method="post" action="{{ route('corral.callbacks.update', $cb) }}" class="inline-search">@csrf @method('put')
                        <select name="status" aria-label="How call back #{{ $cb->id }} went">@foreach (\App\Models\Callback::OUTCOMES as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select><button class="btn sm">Save</button></form></td></tr>
            @empty <tr><td colspan="7" class="empty">No call backs due.</td></tr> @endforelse</tbody>
        </table></div>
        @include('backend.partials.pager', ['p' => $callbacks])</div>
    @endif

    @if ($followUps)
        <div class="panel" id="follow-ups"><div class="panel-head"><h2>My Follow-ups</h2><span class="muted">{{ $followUps->total() }}</span></div><div class="table-wrap"><table>
            <thead><tr><th>Follow-up #</th><th>Due</th><th>For</th><th>What</th></tr></thead>
            <tbody>@forelse ($followUps as $f)
                @php $url = $f->lead ? route('corral.crm.leads.show', $f->lead) : ($f->partner ? route('corral.crm.partners.show', $f->partner) : route('corral.crm.tasks')); @endphp
                <tr class="click" data-href="{{ $url }}"><td class="nowrap"><a href="{{ $url }}"><b>#{{ $f->id }}</b></a></td>
                    <td class="nowrap">{{ $f->due_on->format('n/j/Y') }}@if ($f->due_on->lt(today())) <span class="pill bad">Overdue</span>@elseif ($f->due_on->isToday()) <span class="pill warn">Today</span>@endif</td>
                    <td class="nowrap">{{ $f->lead?->displayName() ?? $f->partner?->name ?? '—' }}</td><td class="wrap">{{ $f->subject }}</td></tr>
            @empty <tr><td colspan="4" class="empty">No follow-ups due.</td></tr> @endforelse</tbody>
        </table></div>
        @include('backend.partials.pager', ['p' => $followUps])
        </div>
    @endif

    @if ($running)
        <div class="banner-note">{{ $running }} {{ Str::plural('report', $running) }} still running. They'll show in <a href="{{ route('admin.files') }}">My Files</a> when ready.</div>
    @endif
@endsection

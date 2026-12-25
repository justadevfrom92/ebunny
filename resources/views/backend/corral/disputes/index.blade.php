@extends('backend.layouts.app')

@section('crumb', 'Bill Disputes')

{{-- Bills customers say are wrong: past-due reminders pause until each is settled --}}
@section('content')
    @include('backend.partials.page-head', ['title' => 'Bill Disputes', 'sub' => 'Opened from an account (Billing - Open Bill Dispute). Each has '.config('billing.dispute_days').' days to be settled; past-due reminders and notices wait until it is. Leads are told about late ones.'])
    <div class="grid-4 stat-row">
        <div class="stat"><span>Open</span><strong>{{ number_format($counts['open']) }}</strong><small>being looked into</small></div>
        <div class="stat"><span>Late</span><strong>{{ number_format($counts['late']) }}</strong><small>past the deadline</small></div>
        <div class="stat"><span>Due This Week</span><strong>{{ number_format($counts['week']) }}</strong><small>deadline in 7 days</small></div>
        <div class="stat"><span>Credited</span><strong>${{ number_format($counts['credited'], 2) }}</strong><small>last 30 days</small></div>
    </div>
    <form method="get" class="filters"><label for="d-status">Status</label><select id="d-status" name="status" data-autosubmit>
        @foreach (['open' => 'Open', 'credited' => 'Credited', 'denied' => 'Denied', 'all' => 'All'] as $k => $l)<option value="{{ $k }}" @selected($status === $k)>{{ $l }}</option>@endforeach
    </select></form>
    <div class="panel"><div class="panel-head"><h2>Disputes</h2><span class="muted">{{ number_format($disputes->total()) }}</span></div>
        <div class="table-wrap"><table>
            <thead><tr><th>Dispute #</th><th>Account</th><th>Bill</th><th>Amount</th><th>Deadline</th><th>Status</th><th>Opened By</th></tr></thead>
            <tbody>@forelse ($disputes as $d)
                <tr><td class="nowrap"><a href="{{ route('corral.disputes.show', $d) }}">#{{ $d->id }}</a></td>
                    <td class="nowrap">@include('backend.partials.account-link', ['c' => $d->customer])<div class="help">{{ $d->customer->name }}</div></td>
                    <td class="nowrap">{{ $d->bill?->reference ?? '—' }}<div class="help">{{ $d->bill?->billed_on?->format('n/j/Y') }}</div></td>
                    <td class="nowrap">${{ number_format($d->amount, 2) }}</td>
                    <td class="nowrap">{{ $d->due_by->format('n/j/Y') }}@if ($d->status === 'open')<div class="help">{{ $d->due_by->isPast() ? (int) $d->due_by->diffInDays(today()).' days late' : 'in '.(int) today()->diffInDays($d->due_by).' days' }}</div>@endif</td>
                    <td>@include('backend.partials.pill', ['text' => ucfirst($d->status), 'tone' => $d->status === 'open' ? ($d->due_by->isPast() ? 'bad' : 'warn') : ($d->status === 'credited' ? 'ok' : 'muted')])</td>
                    <td>{{ $d->opener?->name ?? '—' }}<div class="help">{{ $d->created_at->format('n/j/Y') }}</div></td></tr>
            @empty <tr><td colspan="7" class="empty">No disputes.</td></tr> @endforelse</tbody>
        </table></div>
        @include('backend.partials.pager', ['p' => $disputes])
    </div>
@endsection

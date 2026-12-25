@extends('backend.layouts.app')

@section('crumb', 'Bad Debt')

{{-- Closed accounts still owing: write off or send to collections (Refunds right), and the collections file --}}
@section('content')
    @include('backend.partials.page-head', ['title' => 'Bad Debt', 'sub' => 'Closed accounts ('.implode(', ', config('billing.bad_debt.statuses')).') still owing '.config('billing.bad_debt.days').' days after their last bill. Write the balance off, or send the account to collections.',
        'actions' => Gate::allows('refunds') ? '<a class="btn ghost" href="'.route('caboose.bad-debt.file').'">Collections File ('.$unsent.' new)</a>' : ''])
    <div class="grid-3 stat-row">
        <div class="stat"><span>To Decide</span><strong>{{ number_format($counts['queue']) }}</strong><small>${{ number_format($owed, 2) }} owed</small></div>
        <div class="stat"><span>In Collections</span><strong>{{ number_format($counts['collections']) }}</strong><small>{{ $unsent }} not in a file yet</small></div>
        <div class="stat"><span>Written Off</span><strong>{{ number_format($counts['written-off']) }}</strong><small>all time</small></div>
    </div>
    <form method="post" action="{{ route('caboose.bad-debt.decide') }}" class="panel" id="bad-debt">@csrf
        <div class="panel-head"><h2>{{ ['queue' => 'To Decide', 'collections' => 'In Collections', 'written-off' => 'Written Off'][$tab] }}</h2><span class="muted">{{ number_format($rows->total()) }}</span>
            <select aria-label="Show" form="bd-filter" name="tab" data-autosubmit>@foreach (['queue' => 'To decide', 'collections' => 'In collections', 'written-off' => 'Written off'] as $k => $l)<option value="{{ $k }}" @selected($tab === $k)>{{ $l }}</option>@endforeach</select></div>
        @if ($tab === 'queue' && $rows->total() && Gate::allows('refunds'))
        <div class="panel-body bulk-bar form-row">
            <select name="do" aria-label="What to do" data-show-for><option value="collections">Send to collections</option><option value="write-off">Write off</option></select>
            <input name="reason" maxlength="200" placeholder="Why it's being written off" aria-label="Write-off reason" data-for="write-off" hidden>
            <button class="btn sm red">Do It to Picked</button>
        </div>
        @endif
        <div class="table-wrap"><table>
        <thead><tr>@if ($tab === 'queue' && Gate::allows('refunds'))<th class="check-col"><input type="checkbox" aria-label="Pick all" data-check-all="ids[]"></th>@endif<th>Account</th><th>Customer</th>
            <th class="num">{{ $tab === 'queue' ? 'Owes' : ($tab === 'collections' ? 'Sent For' : 'Written Off') }}</th><th>{{ $tab === 'queue' ? 'Last Bill' : 'Date' }}</th></tr></thead>
        <tbody>@forelse ($rows as $c)
            <tr>@if ($tab === 'queue' && Gate::allows('refunds'))<td class="check-col"><input type="checkbox" name="ids[]" value="{{ $c->id }}" aria-label="Pick {{ $c->account }}"></td>@endif
                <td class="nowrap">@include('backend.partials.account-link', ['c' => $c])</td><td>{{ $c->name }}<div class="help">{{ $c->status }}</div></td>
                <td class="num">${{ number_format($tab === 'queue' ? $c->balance : ($tab === 'collections' ? $c->collections_amount : $c->written_off_amount), 2) }}</td>
                <td class="nowrap">@if ($tab === 'queue'){{ $c->bills()->max('billed_on') ? \Illuminate\Support\Carbon::parse($c->bills()->max('billed_on'))->format('n/j/Y') : '—' }}@elseif ($tab === 'collections'){{ $c->collections_at->format('n/j/Y') }}<div class="help">{{ $c->collections_exported_at ? 'In a file '.$c->collections_exported_at->format('n/j/Y') : 'Not in a file yet' }}</div>@else{{ $c->written_off_at->format('n/j/Y') }}@endif</td></tr>
        @empty <tr><td colspan="5" class="empty">Nothing here.</td></tr> @endforelse</tbody>
    </table></div>
    @include('backend.partials.pager', ['p' => $rows])
    </form>
    <form id="bd-filter" method="get"></form>
@endsection

@extends('backend.layouts.app')

@section('crumb', 'Late Fee Preview')

{{-- Accounts that get a late fee on the chosen day, so staff can call first or skip the fee --}}
@section('content')
    @include('backend.partials.page-head', ['title' => 'Late Fee Preview', 'sub' => 'Unpaid balances due '.$due->format('l, n/j/Y').' get a late fee on '.$day->format('l, n/j/Y').' ('.config('billing.late_fee.percent').'% of the balance'.(config('billing.late_fee.minimum') > 0 ? ', at least $'.number_format(config('billing.late_fee.minimum'), 2) : '').'). The billing system posts the fee; skips go to it in the CSV.',
        'actions' => '<a class="btn ghost" href="'.e(route('caboose.late-fees.export', ['day' => $day->toDateString()])).'">Download Skips (CSV)</a>'])
    @if ($errors->any())<div class="alert bad" role="alert">{{ $errors->first() }}</div>@endif

    <form method="get" class="filters">
        <label>Fee Day <input type="date" name="day" value="{{ $day->toDateString() }}" data-autosubmit></label>
        <label>Show <select name="show" data-autosubmit><option value="">Will be charged ({{ $charged->count() }})</option><option value="covered" @selected(request('show') === 'covered')>Not charged: extension, plan, hold or skipped ({{ $covered->count() }})</option></select></label>
    </form>

    <div class="grid-4 stat-row">
        <div class="stat"><span>Accounts Charged</span><strong>{{ $charged->count() }}</strong></div>
        <div class="stat"><span>Estimated Fees</span><strong>${{ number_format($charged->sum('fee'), 2) }}</strong></div>
        <div class="stat"><span>Unpaid Balances</span><strong>${{ number_format($charged->sum(fn ($r) => $r['c']->balance), 2) }}</strong></div>
        <div class="stat"><span>Not Charged</span><strong>{{ $covered->count() }}</strong></div>
    </div>

    <div class="panel"><div class="table-wrap"><table>
        <thead><tr><th>Account #</th><th>Customer</th><th>Due</th><th class="num">Balance</th><th class="num">Estimated Fee</th><th>AutoPay</th><th>{{ request('show') === 'covered' ? 'Why Not' : 'Skip the Fee' }}</th></tr></thead>
        <tbody>@forelse ($p as $r)
            <tr><td class="nowrap">@include('backend.partials.account-link', ['c' => $r['c']])</td><td>{{ $r['c']->name }}<div class="help">{{ $r['c']->phone }}</div></td>
                <td class="nowrap">{{ $r['c']->due_date?->format('n/j/Y') }}</td><td class="num">${{ number_format($r['c']->balance, 2) }}</td><td class="num">${{ number_format($r['fee'], 2) }}</td>
                <td>@include('backend.partials.pill', ['text' => $r['c']->autopay ? 'On' : 'Off', 'tone' => $r['c']->autopay ? 'ok' : ''])</td>
                <td>@if ($r['covered']){{ $r['covered'] }}@else
                    <form method="post" action="{{ route('caboose.late-fees.skip', $r['c']) }}" class="inline-search">@csrf<input type="hidden" name="due_on" value="{{ $due->toDateString() }}">
                        <input name="reason" required maxlength="300" placeholder="Why skip it" aria-label="Why skip the late fee for {{ $r['c']->account }}"><button class="btn sm ghost">Skip</button></form>@endif</td></tr>
        @empty <tr><td colspan="7" class="empty">{{ request('show') === 'covered' ? 'No accounts kept from the fee.' : 'No late fees on this day.' }}</td></tr> @endforelse</tbody>
    </table></div>@include('backend.partials.pager', ['p' => $p])</div>
@endsection

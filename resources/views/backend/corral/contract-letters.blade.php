@extends('backend.layouts.app')

@section('crumb', 'Contract Letters')

{{-- Contract end letters for customers we can't email (no email, or paper billing) --}}
@section('content')
    @include('backend.partials.page-head', ['title' => 'Contract Letters', 'sub' => 'Printed contract end letters for customers with no email or with paper billing, '.config('corral.contract_letter_days').' days before the contract ends. Print them, mail them, then mark them mailed.'])
    <div class="panel"><div class="panel-head"><h2>{{ ['due' => 'To Print', 'printed' => 'Printed, Not Mailed', 'mailed' => 'Mailed'][$tab] }}</h2><span class="muted">{{ number_format($rows->total()) }}</span>
        <form method="get"><select name="tab" aria-label="Show" data-autosubmit>@foreach (['due' => 'To print ('.$counts['due'].')', 'printed' => 'Printed, not mailed ('.$counts['printed'].')', 'mailed' => 'Mailed'] as $k => $l)<option value="{{ $k }}" @selected($tab === $k)>{{ $l }}</option>@endforeach</select></form></div>
        @if ($tab === 'due')
            <form method="post" action="{{ route('corral.contract-letters.print') }}" target="_blank">@csrf
            @if ($rows->total())<div class="panel-body bulk-bar form-row"><button class="btn sm cyan">Print Picked</button><span class="help">Opens the letters in a new tab, one per page.</span></div>@endif
            <div class="table-wrap"><table>
                <thead><tr>@if ($rows->total())<th class="check-col"><input type="checkbox" aria-label="Pick all" data-check-all="ids[]"></th>@endif<th>Plan Term #</th><th>Ends</th><th>Account</th><th>Customer</th><th>Plan</th><th>Why a Letter</th></tr></thead>
                <tbody>@forelse ($rows as $t)
                    <tr><td class="check-col"><input type="checkbox" name="ids[]" value="{{ $t->id }}" aria-label="Pick {{ $t->customer->account }}"></td><td class="nowrap"><b>#{{ $t->id }}</b></td>
                        <td class="nowrap">{{ $t->contract_end->format('n/j/Y') }}<div class="help">in {{ (int) today()->diffInDays($t->contract_end) }} days</div></td>
                        <td class="nowrap">@include('backend.partials.account-link', ['c' => $t->customer])</td><td>{{ $t->customer->name }}</td><td>{{ $t->plan?->name ?? '—' }}</td>
                        <td>{{ $t->customer->email ? 'Paper billing' : 'No email' }}</td></tr>
                @empty <tr><td colspan="7" class="empty">No letters to print.</td></tr> @endforelse</tbody>
            </table></div>
            </form>
        @else
            <form method="post" action="{{ route('corral.contract-letters.mailed') }}">@csrf
            @if ($tab === 'printed' && $rows->total())<div class="panel-body bulk-bar form-row"><button class="btn sm cyan">Mark Picked Mailed</button><button class="btn sm ghost" formaction="{{ route('corral.contract-letters.print') }}" formtarget="_blank" name="reprint" value="1">Print Again</button></div>@endif
            <div class="table-wrap"><table>
                <thead><tr>@if ($tab === 'printed' && $rows->total())<th class="check-col"><input type="checkbox" aria-label="Pick all" data-check-all="ids[]"></th>@endif<th>Letter #</th><th>Account</th><th>Customer</th><th>Contract Ends</th><th>Printed</th>@if ($tab === 'mailed')<th>Mailed</th>@endif</tr></thead>
                <tbody>@forelse ($rows as $l)
                    <tr>@if ($tab === 'printed')<td class="check-col"><input type="checkbox" name="ids[]" value="{{ $l->id }}" aria-label="Pick letter {{ $l->id }}"></td>@endif<td class="nowrap"><b>#{{ $l->id }}</b></td>
                        <td class="nowrap">@include('backend.partials.account-link', ['c' => $l->customer])</td><td>{{ $l->customer->name }}</td><td class="nowrap">{{ $l->term?->contract_end?->format('n/j/Y') ?? '—' }}</td>
                        <td class="nowrap">{{ $l->printed_at?->format('n/j/Y g:i A') }}<div class="help">{{ $l->printer?->name }}</div></td>
                        @if ($tab === 'mailed')<td class="nowrap">{{ $l->mailed_at->format('n/j/Y') }}<div class="help">{{ $l->mailer?->name }}</div></td>@endif</tr>
                @empty <tr><td colspan="6" class="empty">{{ $tab === 'printed' ? 'Every printed letter has been mailed.' : 'No letters mailed yet.' }}</td></tr> @endforelse</tbody>
            </table></div>
            </form>
        @endif
        @include('backend.partials.pager', ['p' => $rows])
    </div>
@endsection

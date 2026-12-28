@extends('backend.layouts.app')

@section('crumb', 'Estate Accounts')

{{-- Accounts whose holder passed away: estate contact and where the final bill goes --}}
@section('content')
    @include('backend.partials.page-head', ['title' => 'Estate Accounts', 'sub' => 'Accounts whose holder passed away. Set on the account page (Account Holder Passed Away). Marketing is off for these; the final bill and letters go to the estate contact.'])
    <div class="panel"><div class="table-wrap"><table>
        <thead><tr><th>Account #</th><th>Recorded</th><th>Customer</th><th>Estate Contact</th><th>Final Bill Goes To</th><th>Balance</th></tr></thead>
        <tbody>@forelse ($rows as $r)
            @php $u = route('corral.customers.show', $r->customer).'#estate'; @endphp
            <tr class="click" data-href="{{ $u }}"><td class="nowrap"><a class="mono" href="{{ $u }}"><b>{{ $r->customer->account }}</b></a></td>
                <td class="nowrap">{{ $r->created_at->format('n/j/Y') }}<div class="help">{{ $r->creator?->name }}</div></td>
                <td>{{ $r->customer->name }}<div class="help">{{ $r->customer->status }}@if ($r->passed_on) · passed away {{ $r->passed_on->format('n/j/Y') }}@endif</div></td>
                <td>{{ $r->contact_name }}@if ($r->relation)<div class="help">{{ $r->relation }}</div>@endif<div class="help">{{ $r->phone }} {{ $r->email }}</div></td>
                <td class="wrap">{{ $r->mail_to }}</td><td class="num">${{ number_format((float) $r->customer->balance, 2) }}</td></tr>
        @empty <tr><td colspan="6" class="empty">None.</td></tr> @endforelse</tbody>
    </table></div>@include('backend.partials.pager', ['p' => $rows])</div>
@endsection

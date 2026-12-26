@extends('backend.layouts.app')

@section('crumb', 'Bounced Bills')

{{-- "Bill Ready" emails that bounced or were blocked, with nothing sent for that bill since --}}
@section('content')
    @include('backend.partials.page-head', ['title' => 'Bounced Bills', 'sub' => '"Bill Ready" emails that bounced or were blocked, and that bill hasn\'t been sent again since. Check the email address on the account, then resend.'])
    <div class="panel"><div class="panel-head"><h2>Bounced or Blocked</h2><span class="muted">{{ $emails->total() }}</span>
        <form method="get" class="filters"><label>In the last <select name="days" data-autosubmit>@foreach ([30, 60, 90] as $d)<option value="{{ $d }}" @selected($days === $d)>{{ $d }} days</option>@endforeach</select></label></form></div>
        <div class="table-wrap"><table>
            <thead><tr><th>Email #</th><th>Date</th><th>Account #</th><th>Customer</th><th>Bill</th><th>Sent To</th><th>Result</th><th></th></tr></thead>
            <tbody>@forelse ($emails as $e)
                @php [$label, $tone] = \App\Support\BillDelivery::STAGES[$e->stage()] ?? [$e->stage(), '']; @endphp
                <tr><td class="nowrap"><a href="{{ $e->corralUrl() }}"><b>#{{ $e->id }}</b></a></td><td class="nowrap">{{ $e->created_at->format('n/j/Y') }}</td>
                    <td class="nowrap">@include('backend.partials.account-link', ['c' => $e->customer])</td><td>{{ $e->customer?->name }}</td>
                    <td class="nowrap">@if ($e->bill)<span class="mono">{{ $e->bill->invoice ?: $e->bill->reference }}</span><div class="help">${{ number_format((float) $e->bill->amount, 2) }} · {{ $e->bill->billed_on->format('n/j/Y') }}</div>@else — @endif</td>
                    <td class="wrap">{{ $e->to_address ?: '—' }}@if ($e->customer && $e->to_address && $e->customer->email !== $e->to_address)<div class="help">now on file: {{ $e->customer->email ?: 'none' }}</div>@endif</td>
                    <td>@include('backend.partials.pill', ['text' => $label, 'tone' => $tone])</td>
                    <td>@if ($e->bill && $e->customer)<form method="post" action="{{ route('corral.customers.bill-resend', [$e->customer, $e->bill]) }}">@csrf<button class="btn sm">Resend</button></form>@endif</td></tr>
            @empty <tr><td colspan="8" class="empty">No bounced bill emails.</td></tr> @endforelse</tbody>
        </table></div>
        @include('backend.partials.pager', ['p' => $emails])
    </div>
@endsection

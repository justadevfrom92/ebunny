@extends('backend.layouts.app')

@section('crumb', 'Payment Plan #'.$plan->id)

@section('content')
    @include('backend.partials.page-head', ['title' => 'Payment Plan #'.$plan->id, 'sub' => e($plan->kind).' · '.view('backend.partials.pill', ['text' => \App\Models\PaymentPlan::STATUSES[$plan->status] ?? $plan->status, 'tone' => $plan->tone()])->render(),
        'actions' => '<a class="btn ghost" href="'.route('corral.payment-plans').'">All Payment Plans</a>'])

    <div class="grid-2" style="align-items:start">
        <div class="panel"><div class="panel-head"><h2>Plan</h2></div><div class="panel-body"><dl class="kv">
            <dt>Customer</dt><dd>@include('backend.partials.account-link', ['c' => $plan->customer]) {{ $plan->customer->name }}</dd>
            <dt>Amount</dt><dd>${{ number_format((float) $plan->total, 2) }} in {{ $plan->installments->count() }} installments</dd>
            <dt>Paid</dt><dd>${{ number_format($plan->paid(), 2) }}</dd>
            <dt>Left</dt><dd><b>${{ number_format((float) $plan->total - $plan->paid(), 2) }}</b></dd>
            <dt>Set Up</dt><dd>{{ $plan->created_at->format('n/j/Y g:i A') }} · {{ $plan->user?->name ?? 'System' }}</dd>
        </dl></div></div>

        <div class="panel"><div class="panel-head"><h2>Installments</h2></div><div class="table-wrap"><table>
            <thead><tr><th>#</th><th>Due</th><th>Amount</th><th>Status</th><th></th></tr></thead>
            <tbody>@foreach ($plan->installments as $i)
                @php $state = $i->state(); @endphp
                <tr @class(['row-late' => in_array($state, ['Missed', 'Late'], true)])><td><b>{{ $i->number }}</b></td><td class="nowrap">{{ $i->due_on->format('n/j/Y') }}</td><td>${{ number_format((float) $i->amount, 2) }}</td>
                    <td>@include('backend.partials.pill', ['text' => $state, 'tone' => ['Paid' => 'ok', 'Missed' => 'bad', 'Late' => 'warn'][$state] ?? 'info'])@if ($i->paid_at)<div class="help">{{ $i->paid_at->format('n/j/Y') }}</div>@elseif ($i->missed_at)<div class="help">since {{ $i->missed_at->format('n/j/Y') }}</div>@endif</td>
                    <td>@unless ($i->paid_at)<form method="post" action="{{ route('corral.payment-plans.paid', $i) }}" class="inline">@csrf<button class="btn sm ghost">Mark Paid</button></form>@endunless</td></tr>
            @endforeach</tbody>
        </table></div></div>
    </div>
@endsection

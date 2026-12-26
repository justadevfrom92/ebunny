@extends('backend.layouts.app')

@section('content')
    @include('backend.partials.page-head', ['title' => 'Plans', 'sub' => 'Every plan the site can sell.', 'actions' => '<a class="btn" href="'.app_route('plans.create').'">Add a Plan</a>'])
    @foreach (['Active Plans' => $active, 'Inactive Plans' => $inactive] as $heading => $list)
        <div class="panel"><div class="panel-head"><h2>{{ $heading }}</h2><span class="muted">{{ $list->count() }}</span></div>
            <div class="table-wrap"><table>
                <thead><tr><th>Type</th><th class="num">Term</th><th class="num">Due Days</th><th>Display Name</th><th>Internal Name</th><th>Rolloff</th><th>ETF</th><th class="num">MRC</th><th class="num">Green</th><th></th></tr></thead>
                <tbody>@foreach ($list as $p)
                    <tr><td>{{ $p->type }}</td><td class="num">{{ $p->term }}</td><td class="num">{{ $p->due_days ?? '—' }}</td><td><b>{{ $p->name }}</b></td><td class="mono">{{ $p->internal }}</td><td class="mono">{{ $p->rolloff }}</td>
                        <td>{{ $p->etf }}</td><td class="num">{{ $p->mrc ? '$'.number_format($p->mrc, 2) : '-' }}</td><td class="num">{{ $p->green }}%</td>
                        <td><a class="btn sm ghost" href="{{ app_route('plans.edit', $p) }}">Edit</a> @if ($rates = app_route('rates.edit', ['plan' => $p->id]))<a class="btn sm ghost" href="{{ $rates }}">Rates</a>@endif @if ($p->active && ($prices = app_route('rates.index', ['plan' => $p->internal])))<a class="btn sm ghost" href="{{ $prices }}">Prices</a>@endif</td></tr>
                @endforeach</tbody>
            </table></div>
        </div>
    @endforeach

    {{-- Bills come from Utilibill with their due dates; this checks them against each plan's Due Days --}}
    <div class="panel" id="due-check"><div class="panel-head"><h2>Due Date Check</h2><span class="muted">bills in the last 60 days</span></div>
        <div class="panel-body"><p class="help" style="margin:0">Due dates are set by Utilibill when it makes the bill. This lists bills whose due date doesn't match their plan's Due Days, so the plan or the Utilibill setup can be fixed. Plans with no Due Days aren't checked.</p></div>
        <div class="table-wrap"><table>
            <thead><tr><th>Bill #</th><th>Billed</th><th>Account #</th><th>Plan</th><th class="num">Plan Due Days</th><th>Due</th><th class="num">Actual Days</th></tr></thead>
            <tbody>@forelse ($dueCheck->take(10) as $b)
                <tr><td class="nowrap"><b>#{{ $b->id }}</b></td><td class="nowrap">{{ $b->billed_on->format('n/j/Y') }}</td><td class="nowrap">{{ $b->customer->account }}</td><td>{{ $b->customer->plan->name }}</td>
                    <td class="num">{{ $b->customer->plan->due_days }}</td><td class="nowrap">{{ $b->due_on->format('n/j/Y') }}</td><td class="num">{{ (int) $b->billed_on->diffInDays($b->due_on) }}</td></tr>
            @empty <tr><td colspan="7" class="empty">Every checked bill matches its plan.</td></tr> @endforelse</tbody>
        </table></div>
        @if ($dueCheck->count() > 10)<div class="panel-body"><p class="help" style="margin:0">Showing 10 of {{ $dueCheck->count() }}.</p></div>@endif
    </div>
@endsection

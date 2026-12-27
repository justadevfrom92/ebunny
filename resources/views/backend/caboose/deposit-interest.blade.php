@extends('backend.layouts.app')

@section('crumb', 'Deposit Interest')

{{-- Interest owed on deposits for a year --}}
@section('content')
    @php $done = $all->whereNotNull('credited')->count(); $full = $year < now()->year; @endphp
    @include('backend.partials.page-head', ['title' => 'Deposit Interest', 'sub' => 'Simple interest on each deposit held, at the year\'s rate in Caboose → Interest Rates, for the days it was held that year. The billing system posts the credits: download the CSV, then mark them credited here.',
        'actions' => '<a class="btn ghost" href="'.e(route('caboose.deposit-interest.export', ['year' => $year])).'">Download CSV</a>'])
    @if ($errors->any())<div class="alert bad" role="alert">{{ $errors->first() }}</div>@endif

    <form method="get" class="filters">
        <label>Year <select name="year" data-autosubmit>@foreach (range(now()->year, now()->year - 5) as $y)<option @selected($year === $y)>{{ $y }}</option>@endforeach</select></label>
    </form>

    @if ($rate === null)
        <div class="alert bad" role="alert">There's no {{ $year }} rate in Caboose → Interest Rates. Add it there to see this year's interest.</div>
    @else
        <div class="grid-4 stat-row">
            <div class="stat"><span>{{ $year }} Rate</span><strong>{{ rtrim(rtrim(number_format($rate, 3), '0'), '.') }}%</strong></div>
            <div class="stat"><span>Accounts</span><strong>{{ $all->count() }}</strong></div>
            <div class="stat"><span>Interest {{ $full ? 'Owed' : 'So Far' }}</span><strong>${{ number_format($all->sum('amount'), 2) }}</strong></div>
            <div class="stat"><span>Credited</span><strong>{{ $done }} of {{ $all->count() }}</strong></div>
        </div>
        @if ($full && $done < $all->count())
            <form method="post" action="{{ route('caboose.deposit-interest.credited') }}" data-confirm="Mark {{ $year }} credited?|Only do this once the billing system has posted these credits.|Mark Credited">@csrf<input type="hidden" name="year" value="{{ $year }}"><button class="btn cyan">Mark {{ $all->count() - $done }} as Credited</button></form>
        @elseif (! $full)
            <p class="help">{{ $year }} isn't over yet: these are amounts so far.</p>
        @endif
        <div class="panel"><div class="table-wrap"><table>
            <thead><tr><th>Account #</th><th>Customer</th><th class="num">Deposit</th><th class="num">Days Held</th><th class="num">Interest</th><th>Credited</th></tr></thead>
            <tbody>@forelse ($rows as $r)
                <tr><td class="nowrap">@include('backend.partials.account-link', ['c' => $r['customer']])</td><td>{{ $r['customer']->name }}<div class="help">{{ $r['customer']->status }}</div></td>
                    <td class="num">${{ number_format($r['deposit'], 2) }}</td><td class="num">{{ $r['days'] }}</td><td class="num">${{ number_format($r['amount'], 2) }}</td>
                    <td class="nowrap">{{ $r['credited'] ? \Illuminate\Support\Carbon::parse($r['credited']->credited_at)->format('n/j/Y') : '—' }}</td></tr>
            @empty <tr><td colspan="6" class="empty">No deposits held in {{ $year }}.</td></tr> @endforelse</tbody>
        </table></div>@include('backend.partials.pager', ['p' => $rows])</div>
    @endif
@endsection

@extends('backend.layouts.app')

@section('crumb', 'Unsubscribe Reasons')

{{-- Why customers turned off marketing: asked in My Account (optional) and by staff in Corral (Contact Log) --}}
@section('content')
    @include('backend.partials.page-head', ['title' => 'Unsubscribe Reasons', 'sub' => 'Why customers turned off marketing emails: they tell us in My Account, or staff ask in Corral.'])

    <div class="panel"><div class="panel-head"><h2>By Reason</h2><span class="muted">{{ number_format($all->sum()) }} in all</span></div><div class="table-wrap"><table data-page="0">
        <thead><tr><th>Reason</th><th class="num">Last 30 Days</th><th class="num">Last 90 Days</th><th class="num">All</th><th style="width:30%">Share</th></tr></thead>
        <tbody>@foreach (config('corral.opt_out_reasons') as $k => $l)
            @php $share = $all->sum() ? round(100 * ($all[$k] ?? 0) / $all->sum()) : 0; @endphp
            <tr class="click" data-href="{{ route('rodeo.emails.opt-outs', ['reason' => $k]) }}#list"><td><a href="{{ route('rodeo.emails.opt-outs', ['reason' => $k]) }}#list"><b>{{ $l }}</b></a></td>
                <td class="num">{{ number_format($d30[$k] ?? 0) }}</td><td class="num">{{ number_format($d90[$k] ?? 0) }}</td><td class="num">{{ number_format($all[$k] ?? 0) }}</td>
                <td><div class="opt-bar"><span style="width:{{ $share }}%"></span></div><span class="help">{{ $share }}%</span></td></tr>
        @endforeach</tbody>
    </table></div></div>

    <div class="panel" id="list"><div class="panel-head"><h2>{{ $reason ? config('corral.opt_out_reasons')[$reason] : 'Every Opt-Out' }}</h2>
        @if ($reason)<a class="btn sm ghost" href="{{ route('rodeo.emails.opt-outs') }}#list">Show All</a>@else<span class="muted">{{ $items->total() }}</span>@endif</div>
        <div class="table-wrap"><table>
        <thead><tr><th>Opt-Out #</th><th>Date</th><th>Customer</th><th>Reason</th><th>Where</th></tr></thead>
        <tbody>@forelse ($items as $o)
            <tr><td class="nowrap"><b>#{{ $o->id }}</b></td><td class="nowrap">{{ $o->created_at->format('n/j/Y g:i A') }}</td>
                <td>@if ($o->customer)@include('backend.partials.account-link', ['c' => $o->customer]) {{ $o->customer->name }}@else — @endif</td>
                <td class="wrap"><b>{{ $o->label() }}</b>@if ($o->comment)<div class="help">“{{ $o->comment }}”</div>@endif</td>
                <td class="nowrap">{{ $o->via === 'corral' ? 'Corral · '.($o->user?->name ?? 'staff') : 'My Account' }}</td></tr>
        @empty <tr><td colspan="5" class="empty">No opt-outs yet.</td></tr> @endforelse</tbody>
    </table></div>
    @include('backend.partials.pager', ['p' => $items])
    </div>
@endsection

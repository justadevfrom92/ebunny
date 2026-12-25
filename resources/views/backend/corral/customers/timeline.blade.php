@extends('backend.layouts.app')

@section('crumb', $c->account.' · Timeline')

{{-- Everything on the account in date order --}}
@section('content')
    @include('backend.partials.page-head', ['title' => 'Account '.$c->account.' Timeline', 'sub' => e($c->name).' · everything on the account, newest first',
        'actions' => '<a class="btn ghost" href="'.route('corral.customers.show', $c).'">Back to Account</a>'])
    <div class="panel"><div class="panel-head"><h2>Timeline</h2>
        <form method="get"><select name="type" aria-label="Show" data-autosubmit><option value="">-- Everything --</option>
            @foreach (\App\Support\CustomerTimeline::TYPES as $k => $l)<option value="{{ $k }}" @selected($type === $k)>{{ $l }}</option>@endforeach</select></form></div>
        <div class="table-wrap"><table>
        <thead><tr><th>Item #</th><th>Date</th><th>What</th><th>Details</th><th>By</th></tr></thead>
        <tbody>@forelse ($rows as $r)
            <tr @if ($r['url']) class="click" data-href="{{ $r['url'] }}" @endif>
                <td class="nowrap">@if ($r['url'])<a href="{{ $r['url'] }}"><b>{{ \Illuminate\Support\Str::singular(\App\Support\CustomerTimeline::TYPES[$r['type']]) }} #{{ $r['id'] }}</b></a>@else<b>{{ \Illuminate\Support\Str::singular(\App\Support\CustomerTimeline::TYPES[$r['type']]) }} #{{ $r['id'] }}</b>@endif</td>
                <td class="nowrap">{{ $r['at']->format('n/j/Y g:i A') }}</td>
                <td><b>{{ $r['title'] }}</b></td>
                <td class="wrap">{{ Str::limit($r['detail'], 240) }}</td>
                <td>{{ $r['who'] ?? '—' }}</td></tr>
        @empty <tr><td colspan="5" class="empty">Nothing here yet.</td></tr> @endforelse</tbody>
    </table></div>
    @include('backend.partials.pager', ['p' => $rows])
    </div>
@endsection

@extends('backend.layouts.app')

@section('crumb', 'Slow Pages')

{{-- Pages slower than config admin.slow_pages.ms: which ones, how often, how slow --}}
@section('content')
    @include('backend.partials.page-head', ['title' => 'Slow Pages', 'sub' => 'Pages that took longer than '.number_format(config('admin.slow_pages.ms') / 1000, 1).' seconds to load, kept '.config('admin.log_retention.slow_requests.2').' days.'])

    <form method="get" class="panel"><div class="panel-body form-row">
        <div class="field"><label for="sp-days">When</label><select id="sp-days" name="days" data-autosubmit>
            @foreach (\App\Http\Controllers\Backend\Sheriff\SlowPageController::RANGES as $d => $l)<option value="{{ $d }}" @selected($days === $d)>{{ $l }}</option>@endforeach</select></div>
    </div></form>

    <div class="panel"><div class="panel-head"><h2>By Page</h2><span class="muted">{{ number_format($pages->total()) }}</span></div><div class="table-wrap"><table>
        <thead><tr><th>Page</th><th class="num">Slow Loads</th><th class="num">Average</th><th class="num">Slowest</th><th>Last Slow</th></tr></thead>
        <tbody>@forelse ($pages as $p)
            <tr><td class="mono">{{ $p->route }}</td><td class="num">{{ number_format($p->hits) }}</td><td class="num">{{ number_format($p->avg_ms / 1000, 1) }}s</td>
                <td class="num">{{ number_format($p->max_ms / 1000, 1) }}s</td><td class="nowrap">{{ \Illuminate\Support\Carbon::parse($p->last_at)->format('n/j/Y g:i A') }}</td></tr>
        @empty <tr><td colspan="5" class="empty">No slow pages in this time.</td></tr> @endforelse</tbody>
    </table></div>
    @include('backend.partials.pager', ['p' => $pages])
    </div>

    <div class="panel"><div class="panel-head"><h2>Recent Slow Loads</h2></div><div class="table-wrap"><table>
        <thead><tr><th>Load #</th><th>Date</th><th>Page</th><th class="num">Time</th><th>Who</th></tr></thead>
        <tbody>@forelse ($recent as $r)
            <tr><td class="nowrap"><b>#{{ $r->id }}</b></td><td class="nowrap">{{ \Illuminate\Support\Carbon::parse($r->created_at)->format('n/j/Y g:i A') }}</td>
                <td class="wrap"><span class="mono">{{ $r->method }} {{ $r->path }}</span><div class="help">{{ $r->route }}</div></td><td class="num">{{ number_format($r->ms / 1000, 1) }}s</td><td>{{ $r->staff ?? 'Website visitor' }}</td></tr>
        @empty <tr><td colspan="5" class="empty">No slow pages in this time.</td></tr> @endforelse</tbody>
    </table></div>
    @include('backend.partials.pager', ['p' => $recent])
    </div>
@endsection

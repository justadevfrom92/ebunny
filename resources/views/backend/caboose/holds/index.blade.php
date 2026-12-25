@extends('backend.layouts.app')

@section('crumb', 'Disconnect Holds')

@section('content')
    @include('backend.partials.page-head', ['title' => 'Disconnect Holds', 'sub' => 'No disconnect notices, final notices or disconnect reviews on these days, everywhere or for the ZIPs listed. Payment reminders still go out. A disconnect date that lands on a hold moves to the day after it ends.',
        'actions' => '<a class="btn cyan" href="'.route('caboose.holds.create').'">New Hold</a>'])
    @if ($current)<div class="alert warn">{{ $current }} {{ str('hold')->plural($current) }} in effect today.</div>@endif
    <div class="panel"><div class="panel-head"><h2>Holds</h2><span class="muted">{{ number_format($holds->total()) }}</span></div>
        <div class="table-wrap"><table>
            <thead><tr><th>Hold #</th><th>First Day</th><th>Last Day</th><th>Reason</th><th>Where</th><th>Status</th></tr></thead>
            <tbody>@forelse ($holds as $h)
                <tr><td class="nowrap"><a href="{{ route('caboose.holds.edit', $h) }}">#{{ $h->id }}</a></td><td class="nowrap">{{ $h->starts_on->format('n/j/Y') }}</td><td class="nowrap">{{ $h->ends_on->format('n/j/Y') }}</td>
                    <td>{{ $h->reason }}<div class="help">{{ $h->creator?->name }}</div></td><td>{{ $h->zips ?: 'Everywhere' }}</td>
                    <td>@include('backend.partials.pill', ['text' => $h->ends_on->lt(today()) ? 'Over' : ($h->starts_on->gt(today()) ? 'Coming up' : 'In effect'), 'tone' => $h->ends_on->lt(today()) ? 'muted' : ($h->starts_on->gt(today()) ? 'warn' : 'ok')])</td></tr>
            @empty <tr><td colspan="6" class="empty">No disconnect holds.</td></tr> @endforelse</tbody>
        </table></div>
        @include('backend.partials.pager', ['p' => $holds])
    </div>
@endsection

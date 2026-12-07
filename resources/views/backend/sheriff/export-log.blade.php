@extends('backend.layouts.app')

@section('crumb', 'Export Log')

{{-- Every file someone downloaded or exported from the admin: who, what, when, from where --}}
@section('content')
    @include('backend.partials.page-head', ['title' => 'Export Log', 'sub' => 'Every file downloaded or exported from the admin: reports, customer files, PDFs and data exports.'])

    <form method="get" class="panel"><div class="panel-body form-row">
        <div class="field"><label for="el-user">Person</label><select id="el-user" name="user" data-autosubmit><option value="">Everyone</option>
            @foreach ($people as $p)<option value="{{ $p->id }}" @selected($who === $p->id)>{{ $p->name }}</option>@endforeach</select></div>
        <div class="field"><label for="el-type">File Type</label><select id="el-type" name="type" data-autosubmit><option value="">Any</option>
            @foreach ($types as $t)<option value="{{ $t }}" @selected($type === $t)>{{ strtoupper($t) }}</option>@endforeach</select></div>
    </div></form>

    <div class="panel"><div class="panel-head"><h2>Downloads</h2><span class="muted">{{ number_format($items->total()) }}</span></div><div class="table-wrap"><table>
        <thead><tr><th>Export #</th><th>Date</th><th>Who</th><th>File</th><th>Page</th><th>IP Address</th></tr></thead>
        <tbody>@forelse ($items as $e)
            <tr><td class="nowrap"><b>#{{ $e->id }}</b></td><td class="nowrap">{{ $e->created_at->format('n/j/Y g:i A') }}</td>
                <td class="nowrap">{{ $e->user?->name ?? '—' }}@if ($e->impersonator)<div class="help">using Log in as, by {{ $e->impersonator->name }}</div>@endif</td>
                <td class="wrap"><b>{{ $e->what() }}</b><div class="help">{{ strtoupper($e->type ?? '') }}{{ $e->bytes ? ' · '.number_format($e->bytes / 1024, 1).' KB' : '' }}</div></td>
                <td class="wrap mono help" style="font-size:.78rem">{{ $e->url }}</td><td class="mono nowrap">{{ $e->ip ?? '—' }}</td></tr>
        @empty <tr><td colspan="6" class="empty">No downloads logged yet.</td></tr> @endforelse</tbody>
    </table></div>
    @include('backend.partials.pager', ['p' => $items])
    </div>
@endsection

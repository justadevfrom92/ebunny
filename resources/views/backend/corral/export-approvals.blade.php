@extends('backend.layouts.app')

@section('crumb', 'Export Approvals')

{{-- Exports over the row limit wait here for a Lead before they can be downloaded --}}
@section('content')
    @include('backend.partials.page-head', ['title' => 'Export Approvals', 'sub' => 'Exports over '.number_format((int) config('admin.export_approval.rows')).' rows by staff who aren\'t Leads wait here before they can be downloaded. The person is told when you decide.'])
    @if ($errors->any())<div class="alert bad" role="alert">{{ $errors->first() }}</div>@endif
    <form method="get" class="filters">
        <label>Show <select name="show" data-autosubmit>@foreach (\App\Http\Controllers\Backend\Corral\ExportApprovalController::SHOW as $k => $l)<option value="{{ $k }}" @selected($show === $k)>{{ $l }} ({{ (int) ($counts[$k] ?? 0) }})</option>@endforeach</select></label>
    </form>
    <div class="panel"><div class="table-wrap"><table>
        <thead><tr><th>Export #</th><th>Run</th><th>Staff</th><th>Export</th><th class="num">Rows</th><th>{{ $show === 'waiting' ? 'Decide' : 'Decided By' }}</th></tr></thead>
        <tbody>@forelse ($rows as $r)
            <tr><td class="nowrap"><a href="{{ route('admin.files.show', $r) }}"><b>#{{ $r->id }}</b></a></td><td class="nowrap">{{ $r->created_at->format('n/j/Y g:i A') }}</td>
                <td>{{ $r->user?->name ?? 'Former staff' }}<div class="help">{{ $r->user?->role?->name }}</div></td>
                <td class="wrap">{{ $r->label() }}<div class="help">{{ $r->formatLabel() }}</div></td><td class="num">{{ number_format($r->rows) }}</td>
                @if ($r->approval === 'waiting')
                    <td>@if ($r->user_id === auth()->id())<span class="help">Another Lead approves your own exports.</span>@else
                        <form method="post" action="{{ route('corral.export-approvals.decide', $r) }}" class="review-form">@csrf
                        <select name="do" aria-label="Approve or deny export #{{ $r->id }}"><option value="approved">Approve</option><option value="denied">Deny</option></select>
                        <button class="btn sm">Save</button>
                        <input name="note" maxlength="300" placeholder="Why (needed to deny)" aria-label="Why" style="grid-column:1/-1"></form>@endif</td>
                @else
                    <td>@include('backend.partials.pill', ['text' => ucfirst($r->approval), 'tone' => $r->approval === 'approved' ? 'ok' : 'bad'])<div class="help">{{ $r->approver?->name }} · {{ $r->approved_at?->format('n/j/Y g:i A') }}@if ($r->approval_note) · {{ $r->approval_note }}@endif</div></td>
                @endif</tr>
        @empty <tr><td colspan="6" class="empty">Nothing here.</td></tr> @endforelse</tbody>
    </table></div>@include('backend.partials.pager', ['p' => $rows])</div>
@endsection

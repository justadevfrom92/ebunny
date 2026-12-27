@extends('backend.layouts.app')

@section('crumb', $c->account.' › View Log')

{{-- Who opened this account in Corral (one row per visit: opening it again within 10 minutes is the same visit) --}}
@section('content')
    @include('backend.partials.page-head', [
        'title' => 'View Log',
        'sub' => e($c->name).' · Account <span class="mono">'.e($c->account).'</span> · everyone who opened this account in Corral.',
        'actions' => '<a class="btn ghost" href="'.route('corral.customers.show', $c).'#logs">Back to account</a>',
    ])

    <div class="panel"><div class="panel-head"><h2>Views</h2><span class="muted">{{ number_format($views->total()) }}</span></div><div class="table-wrap"><table>
        <thead><tr><th>View #</th><th>Date</th><th>Staff</th><th>Role</th><th>Reason</th><th>IP</th></tr></thead>
        <tbody>@forelse ($views as $v)
            <tr><td class="nowrap"><b>#{{ $v->id }}</b></td><td class="nowrap">{{ $v->created_at->format('n/j/Y g:i A') }}</td>
                <td>{{ $v->user?->name ?? 'Removed user' }}@if ($v->impersonator)<div class="help">Logged in as them: {{ $v->impersonator->name }}</div>@endif</td>
                <td>{{ $v->user?->role?->name ?? '—' }}</td><td class="wrap">{{ $v->reason ?? '—' }}</td><td class="mono">{{ $v->ip ?? '—' }}</td></tr>
        @empty <tr><td colspan="6" class="empty">No one has opened this account yet.</td></tr> @endforelse</tbody>
    </table></div>
    @include('backend.partials.pager', ['p' => $views])
    </div>

    {{-- Hidden details someone clicked Show on --}}
    <div class="panel" id="reveals"><div class="panel-head"><h2>Hidden Details Shown</h2><span class="muted">{{ number_format($reveals->total()) }}</span></div><div class="table-wrap"><table>
        <thead><tr><th>Look #</th><th>Date</th><th>Staff</th><th>Detail</th><th>IP</th></tr></thead>
        <tbody>@forelse ($reveals as $r)
            <tr><td class="nowrap"><b>#{{ $r->id }}</b></td><td class="nowrap">{{ \Illuminate\Support\Carbon::parse($r->created_at)->format('n/j/Y g:i A') }}</td><td>{{ $r->staff ?? 'Removed user' }}</td>
                <td>{{ \App\Http\Controllers\Backend\Corral\PrivacyController::FIELDS[$r->field] ?? $r->field }}</td><td class="mono">{{ $r->ip ?? '—' }}</td></tr>
        @empty <tr><td colspan="5" class="empty">No one has shown a hidden detail on this account.</td></tr> @endforelse</tbody>
    </table></div>
    @include('backend.partials.pager', ['p' => $reveals])
    </div>
@endsection

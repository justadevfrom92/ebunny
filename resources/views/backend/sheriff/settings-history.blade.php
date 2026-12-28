@extends('backend.layouts.app')

@section('crumb', 'Settings History')

{{-- Every change to settings: plans, rates, fees, roles, sites, feature switches, allowed IPs, banners, holidays … --}}
@section('content')
    @include('backend.partials.page-head', ['title' => 'Settings History', 'sub' => 'Who changed which setting, when, and what it was before. Customer account changes are in each account\'s logs; staff account changes are on each person\'s page.'])
    <form method="get" class="panel"><div class="panel-body form-row">
        <div class="field"><label for="sh-what">Setting</label><select id="sh-what" name="what" data-autosubmit><option value="">All settings</option>@foreach ($models as $m)<option value="{{ $m }}" @selected(($f['what'] ?? '') === $m)>{{ \App\Http\Controllers\Backend\Sheriff\FeatureSwitchController::modelName($m) }}</option>@endforeach</select></div>
        <div class="field"><label for="sh-staff">Changed by</label><select id="sh-staff" name="staff" data-autosubmit><option value="">Anyone</option>@foreach ($staff as $s)<option value="{{ $s->id }}" @selected(($f['staff'] ?? '') == $s->id)>{{ $s->name }}</option>@endforeach</select></div>
        <div class="field"><label for="sh-days">Period</label><select id="sh-days" name="days" data-autosubmit>@foreach ([7 => 'Last 7 days', 30 => 'Last 30 days', 90 => 'Last 90 days', 365 => 'Last year'] as $d => $l)<option value="{{ $d }}" @selected((int) ($f['days'] ?? 30) === $d)>{{ $l }}</option>@endforeach</select></div>
    </div></form>
    <div class="panel"><div class="table-wrap"><table>
        <thead><tr><th>Change #</th><th>When</th><th>Setting</th><th>Changed By</th><th>What Changed</th></tr></thead>
        <tbody>@forelse ($rows as $r)
            <tr><td class="nowrap"><b>#{{ $r->id }}</b></td><td class="nowrap">{{ $r->created_at->format('n/j/Y g:i A') }}</td>
                <td>{{ \App\Http\Controllers\Backend\Sheriff\FeatureSwitchController::modelName($r->model) }}@if ($r->record_id)<div class="help">#{{ $r->record_id }}</div>@endif</td>
                <td>{{ $r->user?->name ?? 'System' }}</td>
                <td class="wrap">{{ $r->summary }}
                    @if ($r->changes)<ul class="change-list">@foreach ($r->changes as $field => [$old, $new])<li><b>{{ \Illuminate\Support\Str::headline($field) }}</b>: <s>{{ is_scalar($old) ? \Illuminate\Support\Str::limit((string) $old, 80) : '—' }}</s> → {{ is_scalar($new) ? \Illuminate\Support\Str::limit((string) $new, 80) : '—' }}</li>@endforeach</ul>@endif</td></tr>
        @empty <tr><td colspan="5" class="empty">No setting changes in this period.</td></tr> @endforelse</tbody>
    </table></div>@include('backend.partials.pager', ['p' => $rows])</div>
@endsection

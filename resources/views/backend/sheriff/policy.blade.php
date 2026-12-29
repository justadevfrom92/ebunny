@extends('backend.layouts.app')

@section('crumb', 'Policy Updates › Policy Update #'.$p->id)

@section('content')
    @include('backend.partials.page-head', ['title' => 'Policy Update #'.$p->id.': '.$p->title, 'sub' => 'Posted '.$p->created_at->format('n/j/Y g:i A').' by '.e($p->creator?->name ?? '—').' · for '.e($p->roles ? collect($p->roles)->map(fn ($r) => $roles[$r] ?? '')->filter()->implode(', ') : 'everyone')])
    <div class="grid-2" style="grid-template-columns:minmax(0,3fr) minmax(0,2fr);align-items:start">
        <div class="panel"><div class="panel-head"><h2>What Changed</h2></div><div class="panel-body rt-body">{!! nl2br(e($p->body)) !!}</div></div>
        <div class="panel"><div class="panel-head"><h2>Who Has Read It</h2><span class="muted">{{ $reads->count() }} / {{ $audience->count() }}</span></div><div class="table-wrap"><table data-page="0">
            <thead><tr><th>Staff</th><th>Read</th></tr></thead>
            <tbody>@foreach ($audience as $u)<tr><td>{{ $u->name }}<div class="help">{{ $u->role?->name }}</div></td><td class="nowrap">@if ($r = $reads[$u->id] ?? null)<span class="pill ok">Read</span> {{ $r->read_at->format('n/j g:i A') }}@else<span class="pill warn">Not yet</span>@endif</td></tr>@endforeach</tbody>
        </table></div></div>
    </div>
@endsection

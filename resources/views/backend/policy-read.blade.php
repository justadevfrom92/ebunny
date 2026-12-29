@extends('backend.layouts.plain')

@section('title', $p->title)

{{-- A policy update: read it, then confirm --}}
@section('content')
    <div class="panel" style="max-width:820px;margin:0 auto"><div class="panel-head"><h2>Policy Update: {{ $p->title }}</h2><span class="muted">{{ $p->created_at->format('n/j/Y') }}</span></div>
        <div class="panel-body rt-body">{!! nl2br(e($p->body)) !!}</div>
        <div class="panel-body" style="border-top:1px solid var(--line)">
            @if ($read)<p class="muted" style="margin:0">You confirmed you read this on {{ $read->read_at->format('n/j/Y g:i A') }}.</p>
            @else<form method="post" action="{{ route('admin.policies.confirm', $p) }}">@csrf<button class="btn">I've Read This</button></form>@endif
        </div>
    </div>
@endsection

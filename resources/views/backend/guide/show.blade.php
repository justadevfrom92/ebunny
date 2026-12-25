@extends('backend.layouts.app')

@section('crumb')<a href="{{ route('admin.guide') }}">Staff Guide</a> / How-To #{{ $a->id }}@endsection

@section('content')
    @include('backend.partials.page-head', ['title' => $a->title, 'sub' => $a->topic.' · written by '.($a->author?->name ?? 'a former staff member').($a->editor && $a->updated_by !== $a->author_id ? ' · last changed by '.$a->editor->name : '').' · updated '.$a->updated_at->format('M j, Y'),
        'actions' => $a->editableBy(auth()->user()) ? '<a class="btn ghost" href="'.route('admin.guide.edit', $a).'">Edit</a>' : null])
    <div class="panel guide-article"><div class="panel-body">
        @if ($a->summary)<p class="guide-summary">{{ $a->summary }}</p>@endif
        <ol class="guide-steps">@foreach ($a->steps as $step)<li>{{ $step }}</li>@endforeach</ol>
        @if ($a->tips)<div class="guide-tips"><h3>Good to Know</h3>{!! nl2br(e($a->tips)) !!}</div>@endif
    </div></div>
@endsection

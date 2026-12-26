@extends('backend.layouts.app')

@section('crumb', 'How-To #'.$a->id)

@section('content')
    @include('backend.partials.page-head', ['title' => $a->title, 'sub' => $a->topic.' · written by '.($a->author?->name ?? 'a former staff member').($a->editor && $a->updated_by !== $a->author_id ? ' · last changed by '.$a->editor->name : '').' · updated '.$a->updated_at->format('M j, Y'),
        'actions' => (($qn = \App\Models\QuizQuestion::where('guide_article_id', $a->id)->count()) || auth()->user()->isLead() ? '<a class="btn" href="'.route('admin.quiz', $a).'">'.($qn ? 'Take the Quiz ('.$qn.')' : 'Write a Quiz').'</a> ' : '')
            .($a->editableBy(auth()->user()) ? '<a class="btn ghost" href="'.route('admin.guide.edit', $a).'">Edit</a>' : '')])
    <div class="panel guide-article"><div class="panel-body">
        @if ($a->summary)<p class="guide-summary">{{ $a->summary }}</p>@endif
        <ol class="guide-steps">@foreach ($a->steps as $step)<li>{{ $step }}</li>@endforeach</ol>
        @if ($a->tips)<div class="guide-tips"><h3>Good to Know</h3>{!! nl2br(e($a->tips)) !!}</div>@endif
    </div></div>
@endsection

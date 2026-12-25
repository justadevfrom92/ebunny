@extends('backend.layouts.app')

@section('crumb')<a href="{{ route('admin.guide') }}">Staff Guide</a> / {{ $a->exists ? 'How-To #'.$a->id : 'New How-To' }}@endsection

@section('content')
    @include('backend.partials.page-head', ['title' => $a->exists ? 'Edit How-To #'.$a->id : 'New How-To', 'sub' => 'Write the steps the way you\'d walk a teammate through it, using the exact menu and button names.'])
    <form method="post" action="{{ $a->exists ? route('admin.guide.update', $a) : route('admin.guide.store') }}" class="panel simple-form">@csrf @if ($a->exists) @method('put') @endif
        <div class="panel-body form-grid">
            <label for="g-title">How to…</label><input id="g-title" name="title" required maxlength="150" value="{{ old('title', $a->title) }}" placeholder="e.g. Set up a payment arrangement">
            <label for="g-topic">Topic</label><select id="g-topic" name="topic" required style="max-width:320px">@foreach (\App\Models\GuideArticle::TOPICS as $t)<option @selected(old('topic', $a->topic) === $t)>{{ $t }}</option>@endforeach</select>
            <label for="g-summary">When to use it</label><textarea id="g-summary" name="summary" maxlength="1000" style="min-height:60px">{{ old('summary', $a->summary) }}</textarea>
            <label for="g-steps">Steps</label><div><textarea id="g-steps" name="steps" required maxlength="10000" style="min-height:220px">{{ old('steps', implode("\n", $a->steps ?? [])) }}</textarea>
                <div class="help">One step per line. They're numbered for you.</div>@error('steps')<div class="error">{{ $message }}</div>@enderror</div>
            <label for="g-tips">Good to know</label><textarea id="g-tips" name="tips" maxlength="3000" style="min-height:80px">{{ old('tips', $a->tips) }}</textarea>
        </div>
        <div class="panel-body actions"><button class="btn cyan">Save</button><a class="btn ghost" href="{{ $a->exists ? route('admin.guide.show', $a) : route('admin.guide') }}">Cancel</a></div>
    </form>
    @if ($a->exists)
        <form method="post" action="{{ route('admin.guide.destroy', $a) }}" class="panel" data-confirm="Remove this how-to?"><div class="panel-body">@csrf @method('delete')<button class="btn danger">Remove How-To</button></div></form>
    @endif
@endsection

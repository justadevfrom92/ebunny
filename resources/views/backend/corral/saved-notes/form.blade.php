@extends('backend.layouts.app')

@section('crumb')<a href="{{ route('corral.saved-notes') }}">Saved Notes</a> / {{ $n->exists ? 'Saved Note #'.$n->id : 'New' }}@endsection

@section('content')
    @include('backend.partials.page-head', ['title' => $n->exists ? 'Saved Note #'.$n->id : 'New Saved Note', 'sub' => 'Write it once, use it on any account.'])
    <form method="post" action="{{ $n->exists ? route('corral.saved-notes.update', $n) : route('corral.saved-notes.store') }}" class="panel simple-form">@csrf @if ($n->exists) @method('put') @endif
        <div class="panel-body form-grid">
            <label for="sn-name">Name</label><input id="sn-name" name="name" required maxlength="80" value="{{ old('name', $n->name) }}" placeholder="e.g. Payment arrangement set up">
            <label for="sn-cat">Category</label><select id="sn-cat" name="category" data-note-category style="max-width:320px"><option value="">-- Category --</option>@foreach (array_keys(config('corral.note_categories')) as $cat)<option @selected(old('category', $n->category) === $cat)>{{ $cat }}</option>@endforeach</select>
            <label for="sn-act">Action</label><select id="sn-act" name="action" data-note-action style="max-width:320px"><option value="">-- Action --</option>
                @foreach (config('corral.note_categories') as $cat => $acts)<optgroup label="{{ $cat }}">@foreach ($acts as $a)<option @selected(old('action', $n->action) === $a)>{{ $a }}</option>@endforeach</optgroup>@endforeach</select>
            <label for="sn-body">Text</label><div><textarea id="sn-body" name="body" required maxlength="5000" style="min-height:140px">{{ old('body', $n->body) }}</textarea>
                <div class="help">Filled in from the account when used: @foreach (\App\Models\NoteTemplate::PLACEHOLDERS as $k => $l)<code>{{ $k }}</code> {{ strtolower($l) }}@if (! $loop->last), @endif @endforeach</div></div>
            <label>For</label><div class="chips small"><label><input type="radio" name="shared" value="1" @checked(old('shared', $n->shared ? '1' : '0') === '1')><span>Everyone</span></label><label><input type="radio" name="shared" value="0" @checked(old('shared', $n->shared ? '1' : '0') === '0')><span>Only me</span></label></div>
        </div>
        <div class="panel-body actions"><button class="btn cyan">Save</button><a class="btn ghost" href="{{ route('corral.saved-notes') }}">Cancel</a></div>
    </form>
    @if ($n->exists)
        <form method="post" action="{{ route('corral.saved-notes.destroy', $n) }}" class="panel" data-confirm="Remove this saved note?"><div class="panel-body">@csrf @method('delete')<button class="btn danger">Remove Saved Note</button></div></form>
    @endif
@endsection

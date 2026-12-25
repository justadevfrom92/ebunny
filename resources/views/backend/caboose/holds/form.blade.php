@extends('backend.layouts.app')

@section('crumb', $h->exists ? 'Disconnect Hold #'.$h->id : 'New Disconnect Hold')

@section('content')
    @include('backend.partials.page-head', ['title' => $h->exists ? 'Disconnect Hold #'.$h->id : 'New Disconnect Hold', 'sub' => 'No disconnect notices or disconnections on these days.'])
    <form method="post" action="{{ $h->exists ? route('caboose.holds.update', $h) : route('caboose.holds.store') }}" class="panel simple-form">@csrf @if ($h->exists) @method('put') @endif
        <div class="panel-body form-grid">
            <label for="h-start">First Day</label><div><input id="h-start" type="date" name="starts_on" required value="{{ old('starts_on', $h->starts_on?->toDateString()) }}" style="max-width:200px">@error('starts_on')<div class="err">{{ $message }}</div>@enderror</div>
            <label for="h-end">Last Day</label><div><input id="h-end" type="date" name="ends_on" required value="{{ old('ends_on', $h->ends_on?->toDateString()) }}" style="max-width:200px">@error('ends_on')<div class="err">{{ $message }}</div>@enderror</div>
            <label for="h-reason">Reason</label><div><input id="h-reason" name="reason" required maxlength="200" value="{{ old('reason', $h->reason) }}" placeholder="e.g. Extreme heat warning">@error('reason')<div class="err">{{ $message }}</div>@enderror</div>
            <label for="h-zips">ZIPs</label><div><textarea id="h-zips" name="zips" maxlength="1000" placeholder="Leave empty for everywhere">{{ old('zips', $h->zips) }}</textarea>
                <div class="help">Separate with commas. A 3-digit start covers a whole area (750 = 750xx).</div>@error('zips')<div class="err">{{ $message }}</div>@enderror</div>
        </div>
        <div class="panel-body actions"><button class="btn cyan">Save</button><a class="btn ghost" href="{{ route('caboose.holds') }}">Cancel</a></div>
    </form>
    @if ($h->exists)
        <form method="post" action="{{ route('caboose.holds.destroy', $h) }}" class="panel" data-confirm="Remove this hold?"><div class="panel-body">@csrf @method('delete')<button class="btn danger">Remove Hold</button></div></form>
    @endif
@endsection

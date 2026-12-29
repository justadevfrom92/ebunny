@extends('backend.layouts.app')

@section('crumb', 'Auto Tags')

{{-- Keywords that tag tickets as customer messages come in (subject and message text) --}}
@section('content')
    @include('backend.partials.page-head', ['title' => 'Auto Tags', 'sub' => 'When a customer\'s ticket subject or message has the keyword (a whole word or phrase, any capitals), the ticket gets the tag. Filter the ticket list by tag.'])
    @if ($errors->any())<div class="alert bad" role="alert">{{ $errors->first() }}</div>@endif

    <div class="panel"><div class="panel-head"><h2>Add an Auto Tag</h2></div><div class="panel-body">
        <form method="post" action="{{ route('ranger.auto-tags.store') }}" class="landing-form">@csrf
            <div class="field"><label for="at-kw">Keyword or phrase</label><input id="at-kw" name="keyword" required minlength="3" maxlength="80" value="{{ old('keyword') }}" placeholder="e.g. autopay"></div>
            <div class="field"><label for="at-tag">Tag</label><input id="at-tag" name="tag" required maxlength="40" value="{{ old('tag') }}" placeholder="e.g. AutoPay"></div>
            <div class="field"><label>&nbsp;</label><button class="btn">Add Auto Tag</button></div>
        </form>
    </div></div>

    <div class="panel"><div class="panel-head"><h2>Auto Tags</h2><span class="muted">{{ $rules->total() }}</span></div><div class="table-wrap"><table>
        <thead><tr><th>Rule #</th><th>Keyword</th><th>Tag</th><th class="num">Tickets, 30 Days</th><th>On</th><th></th></tr></thead>
        <tbody>@forelse ($rules as $r)
            <tr><td class="nowrap"><b>#{{ $r->id }}</b></td>
                <td colspan="4"><form method="post" action="{{ route('ranger.auto-tags.update', $r) }}" class="rule-row">@csrf @method('put')
                    <input name="keyword" value="{{ $r->keyword }}" required minlength="3" maxlength="80" aria-label="Keyword for rule #{{ $r->id }}">
                    <input name="tag" value="{{ $r->tag }}" required maxlength="40" aria-label="Tag for rule #{{ $r->id }}">
                    <span class="num"><a href="{{ route('ranger.tickets', ['view' => 'all', 'tag' => $r->tag]) }}">{{ (int) ($counts[$r->tag] ?? 0) }}</a></span>
                    <label class="check"><input type="checkbox" name="active" value="1" @checked($r->active)> On</label>
                    <button class="btn sm ghost">Save</button></form></td>
                <td><form method="post" action="{{ route('ranger.auto-tags.destroy', $r) }}" data-confirm="Remove the auto tag &quot;{{ $r->keyword }}&quot;?">@csrf @method('delete')<button class="btn sm ghost">Remove</button></form></td></tr>
        @empty<tr><td colspan="6" class="empty">No auto tags yet.</td></tr>@endforelse</tbody>
    </table></div>{{ $rules->links() }}</div>
@endsection

@extends('backend.layouts.app')

@section('crumb', 'Bill Messages')

{{-- One line printed on bills dated in a date range, for chosen ZIPs and plans; also shown in My Account → Bills --}}
@section('content')
    @include('backend.partials.page-head', ['title' => 'Bill Messages', 'sub' => 'A one-line message printed on bills dated between the start and end dates, for the ZIP codes and plans you pick (blank means everyone). It also shows on that bill in My Account. When more than one fits, the newest is used.'])

    <div class="panel"><div class="panel-head"><h2>Messages</h2><span class="muted">{{ $items->total() }}</span></div><div class="table-wrap"><table>
        <thead><tr><th>Message #</th><th>Bill Dates</th><th>Message</th><th>ZIP Codes</th><th>Plans</th><th class="num">Reaches</th><th>Status</th><th>Added By</th><th></th></tr></thead>
        <tbody>@forelse ($items as $m)
            @php [$sl, $st] = $m->status(); @endphp
            <tr><td class="nowrap"><a href="{{ route('rodeo.bill-messages', ['edit' => $m->id]) }}#message-form"><b>#{{ $m->id }}</b></a></td>
                <td class="nowrap">{{ $m->starts_on->format('n/j/Y') }} – {{ $m->ends_on->format('n/j/Y') }}</td>
                <td class="wrap"><b>{{ $m->title }}</b><div class="help">{{ $m->body }}</div></td>
                <td class="wrap mono">{{ $m->zips ? implode(', ', $m->zips) : 'Everyone' }}</td>
                <td class="wrap">{{ $m->plan_ids ? $plans->whereIn('id', $m->plan_ids)->pluck('name')->implode(', ') : 'Every plan' }}</td>
                <td class="num">{{ number_format($m->reach()) }}</td><td>@include('backend.partials.pill', ['text' => $sl, 'tone' => $st])</td><td class="nowrap">{{ $m->user?->name ?? '—' }}</td>
                <td class="actions"><form method="post" action="{{ route('rodeo.bill-messages.destroy', $m) }}" data-confirm="Remove bill message #{{ $m->id }}?">@csrf @method('delete')<button class="btn sm ghost">Remove</button></form></td></tr>
        @empty <tr><td colspan="9" class="empty">No bill messages yet.</td></tr> @endforelse</tbody>
    </table></div>
    @include('backend.partials.pager', ['p' => $items])
    </div>

    <form method="post" action="{{ $edit ? route('rodeo.bill-messages.update', $edit) : route('rodeo.bill-messages.store') }}" class="panel" id="message-form">@csrf @if ($edit) @method('put') @endif
        <div class="panel-head"><h2>{{ $edit ? 'Edit Message #'.$edit->id : 'Add a Message' }}</h2></div>
        <div class="panel-body form-stack">
            <div class="field"><label for="bm-title">Name (staff only)</label><input id="bm-title" name="title" maxlength="80" required value="{{ old('title', $edit?->title) }}" placeholder="e.g. Summer saving tips"></div>
            <div class="field"><label for="bm-body">Message on the Bill</label><input id="bm-body" name="body" maxlength="120" required value="{{ old('body', $edit?->body) }}" data-count>
                <div class="help"><span data-count-for="bm-body">{{ strlen(old('body', $edit?->body ?? '')) }}</span> / 120 characters</div>@error('body')<div class="help" style="color:var(--red)">{{ $message }}</div>@enderror</div>
            <div class="field"><label for="bm-start">Bills Dated From</label><input id="bm-start" name="starts_on" type="date" required value="{{ old('starts_on', $edit?->starts_on->toDateString() ?? today()->toDateString()) }}"></div>
            <div class="field"><label for="bm-end">Until</label><input id="bm-end" name="ends_on" type="date" required value="{{ old('ends_on', $edit?->ends_on->toDateString() ?? today()->addMonth()->toDateString()) }}">@error('ends_on')<div class="help" style="color:var(--red)">{{ $message }}</div>@enderror</div>
            <div class="field"><label for="bm-zips">ZIP Codes</label><textarea id="bm-zips" name="zips" rows="2" placeholder="Blank for everyone, or 77002, 78701">{{ old('zips', $edit?->zips ? implode(', ', $edit->zips) : '') }}</textarea>@error('zips')<div class="help" style="color:var(--red)">{{ $message }}</div>@enderror</div>
            <div class="field"><label>Plans</label><div class="check-list">@foreach ($plans as $p)<label class="check"><input type="checkbox" name="plan_ids[]" value="{{ $p->id }}" @checked(in_array($p->id, array_map('intval', old('plan_ids', $edit?->plan_ids ?? [])), true))> {{ $p->name }}</label>@endforeach</div><div class="help">None ticked means every plan.</div></div>
            <input type="hidden" name="active" value="0"><label class="check"><input type="checkbox" name="active" value="1" @checked(old('active', $edit?->active ?? true))> On</label>
            <div class="actions"><button class="btn cyan">{{ $edit ? 'Save Message' : 'Add Message' }}</button>@if ($edit)<a class="btn ghost" href="{{ route('rodeo.bill-messages') }}">Cancel</a>@endif</div>
        </div>
    </form>
    <script>(function () { var i = document.getElementById('bm-body'), o = document.querySelector('[data-count-for="bm-body"]'); if (i && o) i.addEventListener('input', function () { o.textContent = i.value.length; }); })();</script>
@endsection

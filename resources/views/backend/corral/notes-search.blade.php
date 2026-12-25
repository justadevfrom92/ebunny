@extends('backend.layouts.app')

@section('crumb', 'Notes Search')

{{-- Notes across every account: by words, category, who wrote it, dates --}}
@section('content')
    @include('backend.partials.page-head', ['title' => 'Notes Search', 'sub' => 'Find notes on any account by what they say, their category, who wrote them, or when.'])
    <form method="get" class="panel"><div class="panel-body form-row">
        <div class="field grow"><label for="n-q">Words</label><input id="n-q" name="q" value="{{ $f['q'] ?? '' }}" placeholder="e.g. disconnect, refund"></div>
        <div class="field"><label for="n-cat">Category</label><select id="n-cat" name="category"><option value="">-- All Categories --</option>@foreach (array_keys(config('corral.note_categories')) as $cat)<option @selected(($f['category'] ?? '') === $cat)>{{ $cat }}</option>@endforeach</select></div>
        <div class="field"><label for="n-author">Written By</label><select id="n-author" name="author"><option value="">-- Anyone --</option>@foreach ($authors as $a)<option @selected(($f['author'] ?? '') === $a)>{{ $a }}</option>@endforeach</select></div>
        <div class="field"><label for="n-from">From</label><input id="n-from" type="date" name="from" value="{{ $f['from'] ?? '' }}"></div>
        <div class="field"><label for="n-to">To</label><input id="n-to" type="date" name="to" value="{{ $f['to'] ?? '' }}"></div>
        <div class="actions"><button class="btn">Search Notes</button>@if ($searched)<a class="btn ghost" href="{{ route('corral.notes.search') }}">Clear</a>@endif</div>
    </div></form>

    <div class="panel"><div class="panel-head"><h2>{{ $searched ? 'Matching Notes' : 'Latest Notes' }}</h2><span class="muted">{{ number_format($notes->total()) }}</span></div>
        <div class="table-wrap"><table>
        <thead><tr><th>Note #</th><th>Date</th><th>Account</th><th>Category</th><th>Note</th><th>Written By</th></tr></thead>
        <tbody>@forelse ($notes as $n)
            @php $u = $n->customer ? route('corral.customers.show', $n->customer).'#all-notes' : null; @endphp
            <tr @if ($u) class="click" data-href="{{ $u }}" @endif><td class="nowrap">@if ($u)<a href="{{ $u }}"><b>#{{ $n->id }}</b></a>@else<b>#{{ $n->id }}</b>@endif</td>
                <td class="nowrap">{{ $n->created_at->format('n/j/Y g:i A') }}</td>
                <td>{{ $n->customer?->name }}<div class="help mono">{{ $n->customer?->account }}</div></td>
                <td>{{ $n->category ?: '—' }}@if ($n->action)<div class="help">{{ $n->action }}</div>@endif</td>
                <td class="wrap">{{ Str::limit($n->body, 220) }}</td>
                <td>{{ $n->author }}</td></tr>
        @empty <tr><td colspan="6" class="empty">No notes match.</td></tr> @endforelse</tbody>
    </table></div>
    @include('backend.partials.pager', ['p' => $notes])
    </div>
@endsection

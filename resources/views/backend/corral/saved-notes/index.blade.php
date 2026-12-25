@extends('backend.layouts.app')

@section('crumb', 'Saved Notes')

{{-- Note text staff reuse on accounts: shared ones for everyone, private ones for whoever wrote them --}}
@section('content')
    @include('backend.partials.page-head', ['title' => 'Saved Notes', 'sub' => 'Note text you reuse on accounts. Pick one under "Use a saved note" on an account\'s Notes and the account\'s details are filled in.',
        'actions' => '<a class="btn cyan" href="'.route('corral.saved-notes.create').'">New Saved Note</a>'])
    <div class="panel"><div class="panel-head"><h2>Saved Notes</h2><span class="muted">{{ number_format($notes->total()) }}</span></div>
        <div class="table-wrap"><table>
            <thead><tr><th>ID</th><th>Name</th><th>Category / Action</th><th>Text</th><th>For</th><th>Written By</th><th class="num">Used</th></tr></thead>
            <tbody>@forelse ($notes as $n)
                @php $u = $n->editableBy(auth()->user()) ? route('corral.saved-notes.edit', $n) : null; @endphp
                <tr @if ($u) class="click" data-href="{{ $u }}" @endif><td class="nowrap">@if ($u)<a href="{{ $u }}"><b>#{{ $n->id }}</b></a>@else<b>#{{ $n->id }}</b>@endif</td>
                    <td><b>{{ $n->name }}</b></td><td>{{ $n->category ?? '—' }}@if ($n->action)<div class="help">{{ $n->action }}</div>@endif</td>
                    <td class="wrap" style="min-width:220px">{{ \Illuminate\Support\Str::limit($n->body, 140) }}</td>
                    <td>@include('backend.partials.pill', ['text' => $n->shared ? 'Everyone' : 'Only me', 'tone' => $n->shared ? 'ok' : ''])</td>
                    <td>{{ $n->user?->name ?? '—' }}</td><td class="num">{{ number_format($n->uses) }}</td></tr>
            @empty <tr><td colspan="7" class="empty">No saved notes yet.</td></tr> @endforelse</tbody>
        </table></div>
        @include('backend.partials.pager', ['p' => $notes])
    </div>
@endsection

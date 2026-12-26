@extends('backend.layouts.app')

@section('crumb', 'Staff #'.$u->id)

@section('content')
    @include('backend.partials.page-head', ['title' => $u->name, 'sub' => e($u->role?->name ?? '').($u->hired_on ? ' · Hired '.$u->hired_on->format('n/j/Y') : '').($u->manager ? ' · Reports to '.e($u->manager->name) : '').' · Only Leads see this page.'])

    <div class="grid-2-1">
        <div>
            <form method="post" action="{{ route('admin.coaching.notes', $u) }}" class="panel">@csrf
                <div class="panel-head"><h2>Add a Coaching Note</h2></div>
                <div class="panel-body form-stack">
                    <div class="field"><label for="cn-kind">Kind</label><select id="cn-kind" name="kind">@foreach (config('corral.coaching_kinds') as $k => [$l])<option value="{{ $k }}" @selected(old('kind') === $k)>{{ $l }}</option>@endforeach</select></div>
                    <div class="field"><label for="cn-body">Note</label><textarea id="cn-body" name="body" rows="4" maxlength="3000" required>{{ old('body') }}</textarea>@error('body')<div class="help" style="color:var(--red)">{{ $message }}</div>@enderror</div>
                    <div class="field"><label for="cn-follow">Follow Up On (optional)</label><input id="cn-follow" name="follow_up_on" type="date" min="{{ today()->addDay()->toDateString() }}" value="{{ old('follow_up_on') }}">
                        <div class="help">You get a notification that morning.</div>@error('follow_up_on')<div class="help" style="color:var(--red)">{{ $message }}</div>@enderror</div>
                    <div><button class="btn cyan">Save Note</button></div>
                </div>
            </form>
            <div class="panel"><div class="panel-head"><h2>Coaching Notes</h2><span class="muted">{{ $notes->total() }}</span></div><div class="table-wrap"><table>
                <thead><tr><th>Note #</th><th>Date</th><th>Kind</th><th>Note</th><th>By</th></tr></thead>
                <tbody>@forelse ($notes as $n)
                    <tr><td class="nowrap"><b>#{{ $n->id }}</b></td><td class="nowrap">{{ $n->created_at->format('n/j/Y') }}</td>
                        <td>@include('backend.partials.pill', ['text' => config('corral.coaching_kinds')[$n->kind][0] ?? $n->kind, 'tone' => config('corral.coaching_kinds')[$n->kind][1] ?? ''])</td>
                        <td class="wrap">{{ $n->body }}@if ($n->follow_up_on)<div class="help">Follow up {{ $n->follow_up_on->format('n/j/Y') }}</div>@endif</td><td>{{ $n->author?->name }}
                            @if ($n->author_id === auth()->id())<form method="post" action="{{ route('admin.coaching.notes.destroy', $n) }}" data-confirm="Remove this coaching note?" style="margin-top:6px">@csrf @method('delete')<button class="btn sm ghost">Remove</button></form>@endif</td></tr>
                @empty <tr><td colspan="5" class="empty">No coaching notes yet.</td></tr> @endforelse</tbody>
            </table></div>@include('backend.partials.pager', ['p' => $notes])</div>
        </div>
        <div class="panel"><div class="panel-head"><h2>New Hire Checklist</h2><span class="muted">{{ collect($checklist)->where('done', true)->count() }} of {{ count($checklist) }}</span></div>
            <ul class="checklist">@foreach ($checklist as $key => $s)
                <li @class(['done' => $s['done']])><span class="tick">{{ $s['done'] ? '✓' : '' }}</span><div><b>{{ $s['label'] }}</b>
                    <div class="help">@if ($s['auto']){{ $s['done'] ? 'Done' : 'Ticks itself when done' }}@elseif ($s['done'])Ticked {{ $s['when']?->format('n/j/Y') }}{{ $s['by'] ? ' by '.$s['by'] : '' }}@endif</div></div>
                    @unless ($s['auto'])<form method="post" action="{{ route('admin.coaching.step', [$u, $key]) }}">@csrf<button class="btn sm ghost">{{ $s['done'] ? 'Untick' : 'Done' }}</button></form>@endunless</li>
            @endforeach</ul></div>
    </div>
@endsection

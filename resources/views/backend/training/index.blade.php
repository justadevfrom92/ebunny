@extends('backend.layouts.app')

@section('crumb', 'Training')

{{-- The new-hire checklist: tick your steps, a Lead signs them off --}}
@section('content')
    @php $mine = $person->id === $me->id; $signed = $progress->whereNotNull('signed_off_at')->count(); @endphp
    @include('backend.partials.page-head', ['title' => $mine ? 'My Training' : 'Training: '.$person->name, 'sub' => 'The new-hire checklist. Tick a step when you\'ve done it; a Lead signs it off. Steps with a how-to link to the Staff Guide.'])
    @if ($me->isLead())
        <form method="get" class="panel"><div class="panel-body form-row">
            <div class="field"><label for="t-person">Checklist for</label><select id="t-person" name="person" data-autosubmit>
                @foreach ($everyone as $u)<option value="{{ $u->id }}" @selected($u->id === $person->id)>{{ $u->name }}{{ $u->id === $me->id ? ' (me)' : '' }}</option>@endforeach</select></div>
        </div></form>
    @endif
    <div class="grid-4 stat-row">
        <div class="stat"><span>Steps</span><strong>{{ $items->count() }}</strong><small>on the checklist</small></div>
        <div class="stat"><span>Ticked</span><strong>{{ $progress->whereNotNull('done_at')->count() }}</strong><small>done</small></div>
        <div class="stat"><span>Signed Off</span><strong>{{ $signed }}</strong><small>by a Lead</small></div>
        <div class="stat"><span>Complete</span><strong>{{ $items->count() ? round($signed / $items->count() * 100) : 0 }}%</strong><small>signed off</small></div>
    </div>
    <div class="panel"><div class="panel-head"><h2>Checklist</h2></div>
        <div class="table-wrap"><table>
            <thead><tr><th>Step #</th><th>What To Do</th><th>Done</th><th>Signed Off</th>@if ($me->isLead())<th></th>@endif</tr></thead>
            <tbody>@forelse ($items as $i => $it)
                @php $p = $progress[$it->id] ?? null; @endphp
                <tr id="item-{{ $it->id }}"><td class="nowrap"><b>{{ $i + 1 }}</b></td>
                    <td class="wrap"><b>{{ $it->title }}</b>@if ($it->details)<div class="help">{{ $it->details }}</div>@endif
                        @if ($it->article)<div><a href="{{ route('admin.guide.show', $it->article) }}">How-To: {{ $it->article->title }}</a></div>@endif</td>
                    <td class="nowrap">@if ($mine && ! $p?->signed_off_at)<form method="post" action="{{ route('admin.training.toggle', $it) }}">@csrf<button class="btn sm {{ $p?->done_at ? 'ghost' : '' }}">{{ $p?->done_at ? '✓ Done · Untick' : 'Mark Done' }}</button></form>
                        @elseif ($p?->done_at)✓ {{ \Illuminate\Support\Carbon::parse($p->done_at)->format('n/j/Y') }}@else<span class="muted">Not yet</span>@endif</td>
                    <td class="nowrap">@if ($p?->signed_off_at)@include('backend.partials.pill', ['text' => \Illuminate\Support\Carbon::parse($p->signed_off_at)->format('n/j/Y'), 'tone' => 'ok'])<div class="help">{{ \App\Models\User::find($p->signed_off_by)?->name }}</div>@endif
                        @if ($me->isLead() && ! $mine)<form method="post" action="{{ route('admin.training.sign-off', [$it, $person]) }}">@csrf<button class="btn sm {{ $p?->signed_off_at ? 'ghost' : 'cyan' }}">{{ $p?->signed_off_at ? 'Undo' : 'Sign Off' }}</button></form>@elseif (! $p?->signed_off_at)<span class="muted">—</span>@endif</td>
                    @if ($me->isLead())<td><form method="post" action="{{ route('admin.training.destroy', $it) }}" data-confirm="Remove this step for everyone?">@csrf @method('delete')<button class="btn sm danger">Remove</button></form></td>@endif</tr>
            @empty <tr><td colspan="5" class="empty">No training steps yet.</td></tr> @endforelse</tbody>
        </table></div>
    </div>
    {{-- Quiz scores: best try on each Staff Guide quiz --}}
    @if ($quizzes->isNotEmpty())
    <div class="panel" id="quizzes"><div class="panel-head"><h2>Quizzes{{ $person->is($me) ? '' : ': '.$person->name }}</h2></div><div class="table-wrap"><table>
        <thead><tr><th>How-To #</th><th>Quiz</th><th class="num">Questions</th><th class="num">Best Score</th><th>Last Try</th></tr></thead>
        <tbody>@foreach ($quizzes as $qa)
            @php $b = $best->get($qa->id); $qu = route('admin.quiz', $qa); @endphp
            <tr class="click" data-href="{{ $qu }}"><td class="nowrap"><a href="{{ $qu }}"><b>#{{ $qa->id }}</b></a></td><td>{{ $qa->title }}</td><td class="num">{{ $qa->quiz_questions_count }}</td>
                <td class="num">@if ($b)@include('backend.partials.pill', ['text' => $b->score.' / '.$b->total.' ('.$b->percent().'%)', 'tone' => $b->percent() >= 80 ? 'ok' : 'warn'])@else Not taken @endif</td>
                <td class="nowrap">{{ $b?->created_at->format('n/j/Y') ?? '—' }}</td></tr>
        @endforeach</tbody>
    </table></div></div>
    @endif
    @if ($me->isLead() && $quizTeam->isNotEmpty())
    <div class="panel"><div class="panel-head"><h2>Quiz Scores by Person</h2></div><div class="table-wrap"><table>
        <thead><tr><th>Staff</th><th class="num">Quizzes Taken</th><th class="num">Average Best Score</th></tr></thead>
        <tbody>@foreach ($quizTeam as $r)
            @php $u = route('admin.training', ['person' => $r['user']->id]).'#quizzes'; @endphp
            <tr class="click" data-href="{{ $u }}"><td><a href="{{ $u }}"><b>{{ $r['user']->name }}</b></a></td><td class="num">{{ $r['quizzes'] }} / {{ $quizzes->count() }}</td><td class="num">{{ $r['avg'] }}%</td></tr>
        @endforeach</tbody>
    </table></div></div>
    @endif
    @if ($me->isLead())
        @if ($team->isNotEmpty())
        <div class="panel"><div class="panel-head"><h2>Where Everyone Is</h2></div><div class="table-wrap"><table>
            <thead><tr><th>Staff</th><th class="num">Ticked</th><th class="num">Signed Off</th><th>Last Ticked</th></tr></thead>
            <tbody>@foreach ($team as $r)
                @php $u = route('admin.training', ['person' => $r['user']->id]); @endphp
                <tr class="click" data-href="{{ $u }}"><td><a href="{{ $u }}"><b>{{ $r['user']->name }}</b></a></td><td class="num">{{ $r['ticked'] }} / {{ $items->count() }}</td><td class="num">{{ $r['signed'] }} / {{ $items->count() }}</td>
                    <td class="nowrap">{{ $r['last'] ? \Illuminate\Support\Carbon::parse($r['last'])->format('n/j/Y') : '—' }}</td></tr>
            @endforeach</tbody>
        </table></div></div>
        @endif
        <form method="post" action="{{ route('admin.training.store') }}" class="panel simple-form">@csrf
            <div class="panel-head"><h2>Add a Step</h2></div>
            <div class="panel-body form-grid">
                <label for="ti-title">Step</label><div><input id="ti-title" name="title" required maxlength="150" value="{{ old('title') }}" placeholder="e.g. Shadow a Lead on 5 calls">@error('title')<div class="err">{{ $message }}</div>@enderror</div>
                <label for="ti-details">Details</label><textarea id="ti-details" name="details" maxlength="2000">{{ old('details') }}</textarea>
                <label for="ti-guide">How-To</label><select id="ti-guide" name="guide_article_id" style="max-width:420px"><option value="">-- None --</option>@foreach ($articles as $a)<option value="{{ $a->id }}" @selected(old('guide_article_id') == $a->id)>{{ $a->title }}</option>@endforeach</select>
            </div>
            <div class="panel-body actions"><button class="btn cyan">Add Step</button></div>
        </form>
    @endif
@endsection

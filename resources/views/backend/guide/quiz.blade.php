@extends('backend.layouts.app')

@section('crumb', 'How-To #'.$a->id.' › Quiz')

{{-- A short quiz on one how-to. Scores show on Training. Leads add and remove questions. --}}
@section('content')
    @include('backend.partials.page-head', ['title' => 'Quiz: '.$a->title, 'sub' => $questions->count().' '.Str::plural('question', $questions->count()).'. Your scores show on your Training page.',
        'actions' => '<a class="btn ghost" href="'.route('admin.guide.show', $a).'">Read the How-To</a>'])

    @if ($questions->isEmpty())
        <div class="alert info">No questions yet.{{ auth()->user()->isLead() ? ' Add some below.' : ' A Lead adds them.' }}</div>
    @else
        <form method="post" action="{{ route('admin.quiz.submit', $a) }}" class="panel">@csrf
            <div class="panel-body quiz">
                @foreach ($questions as $i => $q)
                    @php $picked = $result['answers'][$q->id] ?? old('answers.'.$q->id); @endphp
                    <fieldset class="quiz-q"><legend><b>{{ $i + 1 }}.</b> {{ $q->question }}</legend>
                        @foreach ($q->choices as $ci => $choice)
                            <label @class(['check', 'right' => $result && $ci === $q->answer, 'wrong' => $result && $picked !== null && (int) $picked === $ci && $ci !== $q->answer])>
                                <input type="radio" name="answers[{{ $q->id }}]" value="{{ $ci }}" @checked($picked !== null && (int) $picked === $ci)> {{ $choice }}
                                @if ($result && $ci === $q->answer)<span class="help">right answer</span>@endif</label>
                        @endforeach
                        @if (auth()->user()->isLead())<button form="del-q{{ $q->id }}" class="link-btn" style="margin-top:6px">Remove question</button>@endif
                    </fieldset>
                @endforeach
                @error('answers')<div class="alert bad">{{ $message }}</div>@enderror
                <button class="btn cyan">{{ $result ? 'Try Again' : 'Check My Answers' }}</button>
            </div>
        </form>
        @if (auth()->user()->isLead())@foreach ($questions as $q)<form id="del-q{{ $q->id }}" method="post" action="{{ route('admin.quiz.destroy', [$a, $q]) }}" data-confirm="Remove this question?">@csrf @method('delete')</form>@endforeach @endif
    @endif

    @if ($mine->isNotEmpty())
    <div class="panel"><div class="panel-head"><h2>Your Tries</h2></div><div class="table-wrap"><table>
        <thead><tr><th>Try #</th><th>Date</th><th class="num">Score</th></tr></thead>
        <tbody>@foreach ($mine as $t)<tr><td class="nowrap"><b>#{{ $t->id }}</b></td><td class="nowrap">{{ $t->created_at->setTimezone('America/Chicago')->format('n/j/Y g:i A') }}</td><td class="num">{{ $t->score }} / {{ $t->total }} ({{ $t->percent() }}%)</td></tr>@endforeach</tbody>
    </table></div></div>
    @endif

    @if (auth()->user()->isLead())
    <form method="post" action="{{ route('admin.quiz.store', $a) }}" class="panel" id="add-question">@csrf
        <div class="panel-head"><h2>Add a Question</h2></div>
        <div class="panel-body form-stack">
            <div class="field"><label for="qq">Question</label><input id="qq" name="question" maxlength="300" required value="{{ old('question') }}"></div>
            @foreach (range(0, 3) as $ci)
                <div class="field"><label for="qc{{ $ci }}">Choice {{ $ci + 1 }}{{ $ci > 1 ? ' (optional)' : '' }}</label>
                    <div class="form-row"><input id="qc{{ $ci }}" name="choices[{{ $ci }}]" maxlength="200" value="{{ old('choices.'.$ci) }}" @if ($ci < 2) required @endif style="flex:1">
                        <label class="check"><input type="radio" name="answer" value="{{ $ci }}" @checked((int) old('answer', 0) === $ci)> Right answer</label></div></div>
            @endforeach
            @error('choices')<div class="help" style="color:var(--red)">{{ $message }}</div>@enderror
            <button class="btn cyan">Add Question</button>
        </div>
    </form>
    @endif
@endsection

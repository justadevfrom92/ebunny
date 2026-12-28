@extends('backend.layouts.app')

@section('crumb', 'Scoring Checks › Check #'.$c->id)

{{-- One scoring check: score the call yourself, then see everyone's scores side by side --}}
@section('content')
    @include('backend.partials.page-head', ['title' => 'Scoring Check #'.$c->id, 'sub' => 'Call #'.$c->phonecall_id.' answered by '.($c->call?->user?->name ?? 'former staff').' on '.$c->call?->started_at?->format('n/j/Y g:i A').'. Started by '.($c->creator?->name ?? 'a Lead').'.',
        'actions' => '<a class="btn ghost" href="'.route('corral.calls.transcript', $c->call).'">Open the Call</a>'])
    @if ($errors->any())<div class="alert bad" role="alert">{{ $errors->first() }}</div>@endif
    <div class="grid-2" style="align-items:start">
        <div class="panel"><div class="panel-head"><h2>Your Scores</h2>@if ($mine)<span class="approval {{ $mine->percent >= 85 ? 'ok' : ($mine->percent >= 70 ? 'warn' : 'bad') }}">{{ rtrim(rtrim(number_format($mine->percent, 1), '0'), '.') }}%</span>@endif</div><div class="panel-body">
            @if ($c->status === 'open' && $c->call?->user_id !== auth()->id())
                <form method="post" action="{{ route('corral.calibrations.score', $c) }}" class="review-form score-form">@csrf
                    @foreach (config('corral.call_review') as $k => $label)
                        <fieldset class="review-item"><legend>{{ $label }}</legend><div class="chips small">
                            @foreach ([2 => 'Yes', 1 => 'Partly', 0 => 'No'] as $v => $l)<label><input type="radio" name="scores[{{ $k }}]" value="{{ $v }}" required @checked((string) old('scores.'.$k, $mine?->scores[$k] ?? '') === (string) $v)><span>{{ $l }}</span></label>@endforeach
                        </div></fieldset>
                    @endforeach
                    <label for="cc-c" class="label">Why (optional)</label><textarea id="cc-c" name="comment" maxlength="1000">{{ old('comment', $mine?->comment) }}</textarea>
                    <div style="margin-top:10px"><button class="btn cyan">{{ $mine ? 'Update My Scores' : 'Save My Scores' }}</button></div>
                </form>
            @elseif ($c->call?->user_id === auth()->id())
                <p class="help">This is your call, so you don't score it.</p>
            @else
                <p class="help">This check is closed.</p>
            @endif
        </div></div>
        <div class="panel"><div class="panel-head"><h2>Status</h2>@include('backend.partials.pill', ['text' => $c->status === 'open' ? 'Open' : 'Closed', 'tone' => $c->status === 'open' ? 'warn' : ''])</div><div class="panel-body">
            <p style="margin:0 0 8px">{{ $c->scores->count() }} {{ \Illuminate\Support\Str::plural('Lead', $c->scores->count()) }} scored it.@unless ($reveal) Score it yourself to see the others' scores.@endunless</p>
            @if ($c->note)<p class="help">{{ $c->note }}</p>@endif
            @if ($c->status === 'open')
                <form method="post" action="{{ route('corral.calibrations.close', $c) }}" class="filters">@csrf
                    <label for="cc-note">What was agreed</label><input id="cc-note" name="note" maxlength="500"><button class="btn sm ghost">Close Check</button></form>
            @endif
        </div></div>
    </div>
    @if ($reveal)
    <div class="panel"><div class="panel-head"><h2>Side by Side</h2><span class="help">items where scores differ are marked</span></div><div class="table-wrap"><table data-page="0">
        <thead><tr><th>Item</th>@foreach ($c->scores as $s)<th>{{ $s->reviewer?->name ?? 'Former staff' }}</th>@endforeach<th>Differ</th></tr></thead>
        <tbody>@foreach ($compare as $k => $row)
            <tr><td class="wrap">{{ $row['label'] }}</td>@foreach ($c->scores as $s)<td>{{ [2 => 'Yes', 1 => 'Partly', 0 => 'No'][$row['by'][$s->reviewer_id] ?? 0] }}</td>@endforeach
                <td>@if ($row['spread'] === 0)@include('backend.partials.pill', ['text' => 'Same', 'tone' => 'ok'])@else @include('backend.partials.pill', ['text' => $row['spread'] === 2 ? 'Far apart' : 'A little', 'tone' => $row['spread'] === 2 ? 'bad' : 'warn'])@endif</td></tr>
        @endforeach
            <tr><td><b>Total</b></td>@foreach ($c->scores as $s)<td><b>{{ rtrim(rtrim(number_format($s->percent, 1), '0'), '.') }}%</b></td>@endforeach<td></td></tr></tbody>
    </table></div>
    @if ($c->scores->whereNotNull('comment')->isNotEmpty())
        <div class="panel-body">@foreach ($c->scores->whereNotNull('comment') as $s)<p style="margin:0 0 6px"><b>{{ $s->reviewer?->name }}:</b> {{ $s->comment }}</p>@endforeach</div>
    @endif
    </div>
    @endif
@endsection

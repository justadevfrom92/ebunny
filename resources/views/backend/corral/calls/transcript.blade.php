@extends('backend.layouts.app')

@section('crumb', 'Phone Call #'.$call->id)

@section('content')
    @include('backend.partials.page-head', ['title' => 'Phone Call'.($call->customer ? ': '.$call->customer->name : ''),
        'sub' => $call->started_at->format('l, F j, Y g:i A').' · '.ucfirst($call->direction).' · '.intdiv($call->duration_sec, 60).' min '.($call->duration_sec % 60).' sec',
        'actions' => '<a class="btn ghost" href="'.route('corral.calls').'">Back to Phone Calls</a>'.($call->customer ? '<a class="btn ghost" href="'.route('corral.customers.show', $call->customer).'">Back to account</a>' : '')
            .'<a class="btn cyan" href="'.route('corral.contacts.create', array_filter(['account' => $call->customer?->account, 'channel' => 'call'])).'">New Contact</a>'])
    <div class="grid-2" style="align-items:start;grid-template-columns:minmax(0,1fr) minmax(0,2fr)">
        <div class="panel"><div class="panel-head"><h2>Call</h2></div><div class="panel-body"><dl class="kv">
            <dt>Account</dt><dd>@include('backend.partials.account-link', ['c' => $call->customer])<br><span class="help">{{ $call->customer?->name }}</span></dd>
            <dt>Phone</dt><dd class="mono">@include('backend.partials.phone-actions', ['phone' => $call->phone, 'c' => $call->customer])</dd>
            <dt>Issue</dt><dd>{{ $call->disposition ?? '—' }}</dd>
            <dt>Answered by</dt><dd>{{ $call->user?->name ?? '—' }} <span class="mono muted">{{ $call->agent_id }}</span></dd>
            <dt>Duration</dt><dd>{{ intdiv($call->duration_sec, 60) }}:{{ str_pad((string) ($call->duration_sec % 60), 2, '0', STR_PAD_LEFT) }}</dd>
            <dt>Resolution</dt><dd>@include('backend.partials.resolution-pill', ['value' => $call->resolution])</dd>
        </dl></div>
            @php $rev = \App\Models\CallReview::with('reviewer')->where('phonecall_id', $call->id)->first(); $canReview = auth()->user()->isLead() && $call->user_id && $call->user_id !== auth()->id(); @endphp
            @if ($rev || $canReview)
            <div class="panel-body" style="border-top:1px solid var(--line)" id="review"><h3>Quality Review @if ($rev)<span class="approval {{ $rev->percent >= 85 ? 'ok' : ($rev->percent >= 70 ? 'warn' : 'bad') }}">{{ rtrim(rtrim(number_format($rev->percent, 1), '0'), '.') }}%</span>@endif</h3>
                @if ($rev)<p class="help" style="margin:0 0 8px">By {{ $rev->reviewer?->name }} · {{ $rev->updated_at->format('n/j/Y') }}</p>@endif
                @if ($canReview)
                    <form method="post" action="{{ route('corral.calls.review', $call) }}" class="review-form score-form">@csrf
                        @foreach (config('corral.call_review') as $k => $label)
                            <fieldset class="review-item"><legend>{{ $label }}</legend><div class="chips small">
                                @foreach ([2 => 'Yes', 1 => 'Partly', 0 => 'No'] as $v => $l)<label><input type="radio" name="scores[{{ $k }}]" value="{{ $v }}" required @checked((string) old('scores.'.$k, $rev?->scores[$k] ?? '') === (string) $v)><span>{{ $l }}</span></label>@endforeach
                            </div></fieldset>
                        @endforeach
                        @error('scores.*')<div class="err">{{ $message }}</div>@enderror
                        <label for="rv-c" class="label">Coaching note</label><textarea id="rv-c" name="comment" maxlength="2000">{{ old('comment', $rev?->comment) }}</textarea>
                        <div style="margin-top:10px"><button class="btn cyan">{{ $rev ? 'Update Review' : 'Save Review' }}</button></div>
                    </form>
                @else
                    <ul class="review-list">@foreach (config('corral.call_review') as $k => $label)<li><span>{{ $label }}</span><b>{{ [2 => 'Yes', 1 => 'Partly', 0 => 'No'][$rev->scores[$k] ?? 0] }}</b></li>@endforeach</ul>
                    @if ($rev->comment)<p style="margin:8px 0 0;white-space:pre-line">{{ $rev->comment }}</p>@endif
                @endif
            </div>
            @endif
            <div class="panel-body" style="border-top:1px solid var(--line)"><h3>How did it end?</h3>@include('backend.corral._resolution', ['type' => 'call', 'id' => $call->id, 'value' => $call->resolution, 'by' => $call->resolvedBy?->name, 'at' => $call->resolved_at])</div>
        </div>
        <div class="panel"><div class="panel-head"><h2>Transcript</h2></div><div class="panel-body transcript">
            @forelse (preg_split("/\r?\n/", (string) $call->transcript, -1, PREG_SPLIT_NO_EMPTY) as $line)
                @php [$who, $said] = str_contains($line, ':') ? array_map('trim', explode(':', $line, 2)) : ['', $line]; @endphp
                <p @class(['agent' => strtolower($who) === 'agent'])><b>{{ $who }}</b> {{ $said }}</p>
            @empty <p class="muted">No transcript for this call.</p> @endforelse
        </div></div>
    </div>
@endsection

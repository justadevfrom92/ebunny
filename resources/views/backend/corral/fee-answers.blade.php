@extends('backend.layouts.app')

@section('crumb', 'Fee Answers')

{{-- What staff tell a customer who asks why they were charged a fee. Shown next to each charge on the account (Bills & Payments). --}}
@section('content')
    @include('backend.partials.page-head', ['title' => 'Fee Answers', 'sub' => 'What to tell a customer who asks "why was I charged this?". Each answer shows next to matching charges on the account (Bills & Payments → Charges and Fees), ready to copy. {amount} and {date} are filled in from the charge.'])

    <div class="panel"><div class="panel-head"><h2>Answers</h2><span class="muted">{{ $answers->count() }}</span></div><div class="table-wrap"><table>
        <thead><tr><th>Answer #</th><th>Charge Starts With</th><th>Answer</th><th>Written By</th><th></th></tr></thead>
        <tbody>@forelse ($answers as $a)
            <tr><td class="nowrap"><a href="{{ route('corral.fee-answers', ['edit' => $a->id]) }}#answer-form"><b>#{{ $a->id }}</b></a></td><td class="nowrap"><b>{{ $a->fee }}</b></td>
                <td class="wrap">{{ $a->answer }}</td><td class="nowrap">{{ $a->user?->name ?? '—' }}</td>
                <td class="actions"><form method="post" action="{{ route('corral.fee-answers.destroy', $a) }}" data-confirm="Remove the answer for “{{ $a->fee }}”?">@csrf @method('delete')<button class="btn sm ghost">Remove</button></form></td></tr>
        @empty <tr><td colspan="5" class="empty">No answers yet.</td></tr> @endforelse</tbody>
    </table></div></div>

    @if ($missing->isNotEmpty())
    <div class="panel"><div class="panel-head"><h2>Charges With No Answer Yet</h2><span class="muted">last 12 months</span></div><div class="table-wrap"><table>
        <thead><tr><th>Charge</th><th class="num">Times Charged</th><th></th></tr></thead>
        <tbody>@foreach ($missing as $m)
            <tr><td>{{ $m->description }}</td><td class="num">{{ $m->n }}</td><td class="actions"><a class="btn sm" href="{{ route('corral.fee-answers', ['fee' => $m->description]) }}#answer-form">Write an Answer</a></td></tr>
        @endforeach</tbody>
    </table></div></div>
    @endif

    <form method="post" action="{{ $edit ? route('corral.fee-answers.update', $edit) : route('corral.fee-answers.store') }}" class="panel" id="answer-form">@csrf @if ($edit) @method('put') @endif
        <div class="panel-head"><h2>{{ $edit ? 'Edit Answer #'.$edit->id : 'Add an Answer' }}</h2></div>
        <div class="panel-body form-stack">
            <div class="field"><label for="fa-fee">Charge Starts With</label><input id="fa-fee" name="fee" maxlength="80" required value="{{ old('fee', $edit?->fee ?? $prefill) }}" placeholder="e.g. Returned payment fee">
                <div class="help">Matches any charge whose description starts with this (capitals don't matter).</div></div>
            <div class="field"><label for="fa-answer">What to Tell the Customer</label><textarea id="fa-answer" name="answer" rows="4" maxlength="2000" required placeholder="e.g. Your payment on {date} was returned by your bank, so a {amount} returned payment fee was added.">{{ old('answer', $edit?->answer) }}</textarea></div>
            <div class="actions"><button class="btn cyan">{{ $edit ? 'Save Answer' : 'Add Answer' }}</button>@if ($edit)<a class="btn ghost" href="{{ route('corral.fee-answers') }}">Cancel</a>@endif</div>
        </div>
    </form>
@endsection

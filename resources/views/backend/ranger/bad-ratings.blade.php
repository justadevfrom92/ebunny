@extends('backend.layouts.app')

@section('crumb', 'Bad Ratings')

{{-- Tickets a customer rated bad, until a Lead has followed up --}}
@section('content')
    @include('backend.partials.page-head', ['title' => 'Bad Ratings', 'sub' => 'Every ticket a customer rated 👎 lands here. A Lead follows up (call, email, fix, coaching) and writes what happened; it goes on the ticket as a note. Oldest first.'])
    @if ($errors->any())<div class="alert bad" role="alert">{{ $errors->first() }}</div>@endif

    <div class="grid-2 stat-row">
        <div class="stat"><span>Waiting</span><strong>{{ (int) ($counts['open'] ?? 0) }}</strong></div>
        <div class="stat"><span>Followed Up</span><strong>{{ (int) ($counts['done'] ?? 0) }}</strong></div>
    </div>
    <form method="get" class="filters">
        <label>Show <select name="status" data-autosubmit><option value="open" @selected($status === 'open')>Waiting ({{ (int) ($counts['open'] ?? 0) }})</option><option value="done" @selected($status === 'done')>Followed up ({{ (int) ($counts['done'] ?? 0) }})</option></select></label>
    </form>

    <div class="panel"><div class="table-wrap"><table>
        <thead><tr><th>Ticket #</th><th>Rated</th><th>Customer</th><th>Handled By</th><th>Their Comment</th><th>{{ $status === 'open' ? 'Follow Up' : 'What Was Done' }}</th></tr></thead>
        <tbody>@forelse ($rows as $r) @php $t = $r->ticket; @endphp
            <tr><td class="nowrap"><a class="mono" href="{{ route('ranger.tickets.show', $t) }}">{{ $t->number() }}</a><div class="help">{{ \Illuminate\Support\Str::limit($t->subject, 40) }}</div></td>
                <td class="nowrap">{{ $t->rated_at?->format('n/j/Y') ?? $r->created_at->format('n/j/Y') }}</td>
                <td>{{ $t->name }}@if ($t->customer)<div class="help">@include('backend.partials.account-link', ['c' => $t->customer])</div>@endif</td>
                <td>{{ $t->assignee?->name ?? '—' }}</td>
                <td class="wrap">{{ $t->rating_comment ?: '—' }}</td>
                @if ($r->status === 'open')
                    <td>@if ($canAct)<form method="post" action="{{ route('ranger.bad-ratings.resolve', $r) }}" class="review-form">@csrf
                        <select name="outcome" aria-label="What was done for {{ $t->number() }}">@foreach (\App\Models\RatingFollowup::OUTCOMES as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select>
                        <button class="btn sm">Done</button>
                        <input name="note" required maxlength="1000" placeholder="What happened" aria-label="What happened" style="grid-column:1/-1"></form>@else<span class="muted">Waiting for a Lead</span>@endif</td>
                @else
                    <td class="wrap"><b>{{ \App\Models\RatingFollowup::OUTCOMES[$r->outcome] ?? $r->outcome }}</b><div>{{ $r->note }}</div><div class="help">{{ $r->user?->name }} · {{ $r->done_at?->format('n/j/Y') }}</div></td>
                @endif</tr>
        @empty<tr><td colspan="6" class="empty">{{ $status === 'open' ? 'Nothing waiting.' : 'None yet.' }}</td></tr>@endforelse</tbody>
    </table></div>{{ $rows->links() }}</div>
@endsection

@extends('backend.layouts.app')

@section('crumb', 'Help Articles')

{{-- Monthly gaps report: what customers asked about that no help article answers; and articles due for review --}}
@section('content')
    @include('backend.partials.page-head', ['title' => 'Help Articles', 'sub' => 'On the 1st of each month a report groups last month\'s tickets and calls into issues and checks each against the published help articles ('.$articles.'). Start a draft article from an issue that has none; the customers\' own questions come with it.',
        'actions' => '<form method="post" action="'.route('lando.help-articles.run').'" class="inline">'.csrf_field().'<button class="btn cyan">Run Last Month Now</button></form>'
            .($run ? ' <a class="btn ghost" href="'.route('lando.help-articles.download', $run).'">Download CSV</a>' : '')])
    @if ($errors->any())<div class="alert bad" role="alert">{{ $errors->first() }}</div>@endif

    @if ($run)
    <form method="get" class="filters">
        <label>Month <select name="run" data-autosubmit>@foreach ($runs as $r)<option value="{{ $r->id }}" @selected($r->id === $run->id)>{{ $r->month->format('F Y') }}</option>@endforeach</select></label>
        <label>Show <select name="show" data-autosubmit>@foreach (\App\Models\HelpGapItem::STATUSES as $k => $l)<option value="{{ $k }}" @selected($show === $k)>{{ $l }} ({{ (int) ($counts[$k] ?? 0) }})</option>@endforeach</select></label>
    </form>
    <div class="grid-3 stat-row">
        <div class="stat"><span>Tickets in {{ $run->month->format('F') }}</span><strong>{{ number_format($run->tickets) }}</strong></div>
        <div class="stat"><span>Calls in {{ $run->month->format('F') }}</span><strong>{{ number_format($run->calls) }}</strong></div>
        <div class="stat"><span>Need an Article</span><strong>{{ (int) ($counts['open'] ?? 0) }}</strong></div>
    </div>
    @endif

    <div class="panel"><div class="panel-head"><h2>{{ $run ? \App\Models\HelpGapItem::STATUSES[$show].', '.$run->month->format('F Y') : 'Gaps Report' }}</h2></div><div class="table-wrap"><table data-page="0">
        <thead><tr><th>Issue #</th><th>What Customers Asked</th><th class="num">Tickets</th><th class="num">Calls</th><th>Closest Article</th><th></th></tr></thead>
        <tbody>@forelse ($items as $i)
            <tr><td class="nowrap"><b>#{{ $i->id }}</b></td>
                <td class="wrap"><b>{{ $i->issue }}</b>@php $more = collect($i->examples ?? [])->reject(fn ($ex) => mb_strtolower(rtrim($ex, '?.! ')) === mb_strtolower(rtrim($i->issue, '?.!… ')))->take(3); @endphp
                    @if ($more->isNotEmpty())<div class="help">@foreach ($more as $ex)“{{ $ex }}”@if (! $loop->last) · @endif @endforeach</div>@endif</td>
                <td class="num">{{ $i->tickets }}</td><td class="num">{{ $i->calls }}</td>
                <td class="wrap">@if ($i->closest)<a href="{{ url($i->closest->path) }}" target="_blank" rel="noopener">{{ $i->closest->title }}</a>@else<span class="muted">None</span>@endif</td>
                <td class="nowrap">@if (in_array($i->status, ['open', 'covered'], true))
                        <form method="post" action="{{ route('lando.help-articles.draft', $i) }}" class="inline">@csrf<button class="btn sm">Start Draft</button></form>
                        <form method="post" action="{{ route('lando.help-articles.dismiss', $i) }}" class="inline">@csrf<button class="btn sm ghost">Dismiss</button></form>
                    @elseif ($i->status === 'drafted' && $i->page)<a href="{{ route('lando.pages.edit', $i->page) }}">Page #{{ $i->page->id }}</a> · {{ $i->page->status }}<div class="help">{{ $i->handler?->name }}</div>
                    @else<span class="help">{{ $i->handler?->name }}</span>@endif</td></tr>
        @empty<tr><td colspan="6" class="empty">{{ $run ? 'Nothing here.' : 'No report yet. Click Run Last Month Now.' }}</td></tr>@endforelse</tbody>
    </table></div></div>

    <div class="panel"><div class="panel-head"><h2>Due for a Review</h2><span class="muted">not reviewed in {{ config('cms.help_articles.review_months') }} months</span></div><div class="table-wrap"><table data-page="0">
        <thead><tr><th>Page #</th><th>Article</th><th>Last Reviewed</th><th></th></tr></thead>
        <tbody>@forelse ($stale as $p)
            <tr><td class="nowrap"><a href="{{ route('lando.pages.edit', $p) }}"><b>#{{ $p->id }}</b></a></td><td class="wrap"><a href="{{ url($p->path) }}" target="_blank" rel="noopener">{{ $p->title }}</a></td>
                <td class="nowrap">{{ ($p->reviewed_at ?? $p->updated_at)?->format('n/j/Y') }}@unless ($p->reviewed_at)<div class="help">last edited</div>@endunless</td>
                <td><form method="post" action="{{ route('lando.help-articles.reviewed', $p) }}">@csrf<button class="btn sm ghost">Mark Reviewed</button></form></td></tr>
        @empty<tr><td colspan="4" class="empty">Every article was reviewed recently.</td></tr>@endforelse</tbody>
    </table></div></div>
@endsection

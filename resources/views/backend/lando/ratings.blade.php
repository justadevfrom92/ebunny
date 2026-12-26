@extends('backend.layouts.app')

@section('crumb', 'Article Ratings')

{{-- "Was this helpful?" votes on help articles, least helpful first --}}
@section('content')
    @include('backend.partials.page-head', ['title' => 'Article Ratings', 'sub' => 'Votes from "Was this helpful?" under each help article (Get to Learnin\'), least helpful first, and what readers said was missing.'])
    <div class="panel"><div class="panel-head"><h2>Articles</h2><span class="muted">{{ $rows->count() }}</span></div><div class="table-wrap"><table data-page="10">
        <thead><tr><th>Page #</th><th>Article</th><th class="num">Votes</th><th class="num">Helpful</th><th class="num">Not Helpful</th><th>Rating</th></tr></thead>
        <tbody>@forelse ($rows as $r)
            <tr class="click" data-href="{{ route('lando.pages.edit', $r['page']) }}"><td class="nowrap"><a href="{{ route('lando.pages.edit', $r['page']) }}"><b>#{{ $r['page']->id }}</b></a></td><td>{{ $r['page']->title }}<div class="help">/{{ ltrim($r['page']->path, '/') }}</div></td>
                <td class="num">{{ $r['n'] }}</td><td class="num">{{ $r['yes'] }}</td><td class="num">{{ $r['n'] - $r['yes'] }}</td>
                <td>@if ($r['pct'] === null)<span class="muted">No votes yet</span>@else @include('backend.partials.pill', ['text' => $r['pct'].'% helpful', 'tone' => $r['pct'] >= 75 ? 'ok' : ($r['pct'] >= 50 ? 'warn' : 'bad')])@endif</td></tr>
        @empty <tr><td colspan="6" class="empty">No help articles.</td></tr> @endforelse</tbody>
    </table></div></div>
    <div class="panel"><div class="panel-head"><h2>What Was Missing</h2><span class="muted">{{ $comments->total() }}</span></div><div class="table-wrap"><table>
        <thead><tr><th>Vote #</th><th>Date</th><th>Article</th><th>Comment</th></tr></thead>
        <tbody>@forelse ($comments as $c)<tr><td class="nowrap"><b>#{{ $c->id }}</b></td><td class="nowrap">{{ \Illuminate\Support\Carbon::parse($c->created_at)->format('n/j/Y') }}</td><td>{{ $c->title }}</td><td class="wrap">{{ $c->comment }}</td></tr>
        @empty <tr><td colspan="4" class="empty">No comments yet.</td></tr> @endforelse</tbody>
    </table></div>@include('backend.partials.pager', ['p' => $comments])</div>
@endsection

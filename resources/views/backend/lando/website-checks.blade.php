@extends('backend.layouts.app')

@section('crumb', 'Website Checks')

{{-- Broken links on published pages (weekly, or now) and images that have no description --}}
@section('content')
    @include('backend.partials.page-head', ['title' => 'Website Checks', 'sub' => 'Every link on every published page is checked each week. Every image needs a description: content with an image that has none can\'t be saved, and an image that still has none isn\'t shown on the website or in emails until it gets one.',
        'actions' => '<form method="post" action="'.route('lando.website-checks.run').'" class="inline">'.csrf_field().'<button class="btn cyan">Check Links Now</button></form>'])

    <div class="grid-3 stat-row">
        <div class="stat"><span>Links Checked</span><strong>{{ number_format($checked) }}</strong></div>
        <div class="stat"><span>Broken Links</span><strong>{{ $broken->count() }}</strong></div>
        <div class="stat"><span>Images With No Description</span><strong>{{ count($images) }}</strong></div>
    </div>

    <div class="panel"><div class="panel-head"><h2>Broken Links</h2><span class="muted">{{ $at ? 'Checked '.\Illuminate\Support\Carbon::parse($at)->format('n/j/Y g:i A') : 'Not checked yet' }}</span></div><div class="table-wrap"><table data-page="0">
        <thead><tr><th>Link</th><th>Problem</th><th>On Pages</th></tr></thead>
        <tbody>@forelse ($broken as $url => $rows) @php $r = $rows->first(); @endphp
            <tr><td class="wrap mono">{{ $url }}</td><td class="nowrap">@if ($r->error){{ $r->error }}@elseif ($r->status){{ $r->status === 404 ? 'Page not found (404)' : 'Error '.$r->status }}@else No answer @endif</td>
                <td class="wrap">@foreach ($rows->pluck('found_on')->unique() as $on)<a href="{{ url($on) }}" target="_blank" rel="noopener">{{ $on }}</a>@if (! $loop->last), @endif @endforeach</td></tr>
        @empty<tr><td colspan="3" class="empty">{{ $at ? 'No broken links.' : 'Click Check Links Now.' }}</td></tr>@endforelse</tbody>
    </table></div></div>

    <div class="panel"><div class="panel-head"><h2>Images With No Description</h2></div><div class="table-wrap"><table data-page="0">
        <thead><tr><th>Where</th><th>Image</th><th></th></tr></thead>
        <tbody>@forelse ($images as $i)
            <tr><td><b>{{ $i['where'] }}</b><div class="help">{{ $i['name'] }}</div></td><td class="wrap mono">{{ $i['src'] ?: '(no src)' }}</td>
                <td>@if ($i['url'])<a class="btn sm ghost" href="{{ $i['url'] }}">Add Description</a>@else<span class="help">Edit it where it's managed and add alt="…"</span>@endif</td></tr>
        @empty<tr><td colspan="3" class="empty">Every image has a description.</td></tr>@endforelse</tbody>
    </table></div></div>
@endsection

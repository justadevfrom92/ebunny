@extends('backend.layouts.app')

@section('crumb', 'Outage Banner')

{{-- A banner across the top of every website and My Account page: an outage, or any other notice --}}
@section('content')
    @include('backend.partials.page-head', ['title' => 'Outage Banner', 'sub' => $current ? 'On now across the website and My Account.' : 'Off. Turn one on below and every website and My Account page shows it right away.'])

    @if ($current)
        <div class="panel secure-panel"><div class="secure-head"><h2>On Now: {{ $current->title }}</h2></div>
            <div class="panel-body form-stack">
                <div class="site-notice-preview site-notice-preview-{{ $current->tone }}"><b>{{ $current->title }}</b> {{ $current->message }}@if ($current->link_url) <u>{{ $current->link_label ?: 'Learn more' }}</u>@endif</div>
                <p class="help">{{ $current->zipList() ? 'Affected ZIPs: '.implode(', ', $current->zipList()) : 'All areas' }} · customers can check theirs at <a href="/outages" target="_blank">/outages</a></p>
                <p class="help">Turned on {{ $current->created_at->format('n/j/Y g:i A') }} by {{ $current->creator?->name ?? 'System' }}{{ $current->ends_at ? ' · turns itself off '.$current->ends_at->format('n/j/Y g:i A') : ' · stays on until turned off' }}</p>
                @if ($current->text_customers)<p class="help">Outage text sent to {{ number_format((int) $current->texted_count) }} {{ Str::plural('customer', (int) $current->texted_count) }}.</p>@endif
                <form method="post" action="{{ route('lando.notice.end', $current) }}" data-confirm="Turn off the banner?|It disappears from the website and My Account right away.|Turn Off">@csrf
                    @if ($current->text_customers)<input type="hidden" name="all_clear" value="0"><label class="check" style="margin-bottom:8px"><input type="checkbox" name="all_clear" value="1" checked> Text the all-clear to the {{ number_format((int) $current->texted_count) }} customers who got the outage text</label>@endif<button class="btn danger">Turn Off</button></form>
            </div>
        </div>
    @endif

    <form method="post" action="{{ route('lando.notice.store') }}" class="panel">@csrf
        <div class="panel-head"><h2>{{ $current ? 'Replace It' : 'Turn On' }}</h2><span class="help">shows under the header on every page</span></div>
        <div class="panel-body form-stack">
            <div class="field"><label>Kind</label><div class="chips small" aria-label="Kind">
                @foreach (\App\Models\SiteNotice::TONES as $k => $l)<label><input type="radio" name="tone" value="{{ $k }}" @checked(old('tone', 'outage') === $k)><span>{{ $l }}</span></label>@endforeach
            </div></div>
            <div class="field"><label for="n-title">Headline</label><input id="n-title" name="title" maxlength="120" required value="{{ old('title') }}" placeholder="e.g. Power outage in north Houston">
                @error('title')<div class="help" style="color:var(--red)">{{ $message }}</div>@enderror</div>
            <div class="field"><label for="n-message">Message</label><input id="n-message" name="message" maxlength="500" required value="{{ old('message') }}" placeholder="e.g. CenterPoint crews are working on it. Expected back by 6 PM.">
                @error('message')<div class="help" style="color:var(--red)">{{ $message }}</div>@enderror</div>
            <div class="field"><label for="n-ll">Link Text (optional)</label><input id="n-ll" name="link_label" maxlength="60" value="{{ old('link_label') }}" placeholder="e.g. See the outage map"></div>
            <div class="field"><label for="n-lu">Link Address (optional)</label><input id="n-lu" name="link_url" maxlength="300" value="{{ old('link_url') }}" placeholder="https://… or /contact-us.html">
                @error('link_url')<div class="help" style="color:var(--red)">{{ $message }}</div>@enderror</div>
            <div class="field"><label for="n-zips">Affected ZIP Codes (optional)</label><input id="n-zips" name="zips" maxlength="1000" value="{{ old('zips') }}" placeholder="e.g. 77002, 77003, 770 (blank = everywhere)">
                <div class="help">Used by the website's outage lookup (/outages): customers in these ZIPs see this outage. A short start like 770 covers every ZIP starting with it.</div>
                @error('zips')<div class="help" style="color:var(--red)">{{ $message }}</div>@enderror</div>
            <label class="check"><input type="checkbox" name="text_customers" value="1" @checked(old('text_customers'))> Outage only: text customers with service on in these ZIPs (blank ZIPs = everyone) right away, and the all-clear when it's turned off</label>
            <div class="field"><label for="n-end">Turn Off Automatically (optional)</label><input id="n-end" name="ends_at" type="datetime-local" value="{{ old('ends_at') }}">
                @error('ends_at')<div class="help" style="color:var(--red)">{{ $message }}</div>@enderror</div>
            <button class="btn cyan">{{ $current ? 'Replace the Banner' : 'Turn On the Banner' }}</button>
        </div>
    </form>

    <div class="panel"><div class="panel-head"><h2>Banner History</h2><span class="muted">{{ $past->total() }}</span></div><div class="table-wrap"><table>
        <thead><tr><th>Banner #</th><th>Turned On</th><th>Headline</th><th>Kind</th><th>Status</th></tr></thead>
        <tbody>@forelse ($past as $n)
            <tr><td class="nowrap"><b>#{{ $n->id }}</b></td><td class="nowrap">{{ $n->created_at->format('n/j/Y g:i A') }}<div class="help">{{ $n->creator?->name }}</div></td>
                <td class="wrap"><b>{{ $n->title }}</b><div class="help">{{ $n->message }}</div></td><td class="nowrap">{{ \App\Models\SiteNotice::TONES[$n->tone] ?? $n->tone }}</td>
                <td class="nowrap">@if ($n->isOn())@include('backend.partials.pill', ['text' => 'On', 'tone' => 'bad'])@else Off {{ ($n->ended_at ?? $n->ends_at)?->format('n/j g:i A') }}@if ($n->ender)<div class="help">{{ $n->ender->name }}</div>@endif @endif</td></tr>
        @empty <tr><td colspan="5" class="empty">No banners yet.</td></tr> @endforelse</tbody>
    </table></div>
    @include('backend.partials.pager', ['p' => $past])
    </div>
@endsection

@extends('backend.layouts.app')

@section('crumb', 'Outage History')

{{-- Past outage banners (Lando → Outage Banner, kind Outage): when each started and ended, and the ZIP codes --}}
@section('content')
    @include('backend.partials.page-head', ['title' => 'Outage History', 'sub' => 'Every outage banner: when it went up, when it came down, how long it lasted and the ZIP codes it covered. Customers see the last 90 days for their ZIP on the outage lookup page.'])
    @php $fmt = fn ($m) => $m === null ? '—' : ($m >= 60 ? intdiv($m, 60).' hr ' : '').($m % 60).' min'; @endphp
    <div class="grid-3 stat-row">
        <div class="stat"><span>Outages</span><strong>{{ number_format($stats['count']) }}</strong><small>{{ $days === 90 ? 'last 90 days' : ($days === 365 ? 'last year' : 'last 2 years') }}{{ ($f['zip'] ?? null) ? ' in '.$f['zip'] : '' }}</small></div>
        <div class="stat"><span>Average Length</span><strong class="sm">{{ $fmt($stats['avg']) }}</strong><small>from banner up to down</small></div>
        <div class="stat"><span>Longest</span><strong class="sm">{{ $fmt($stats['longest']) }}</strong><small>&nbsp;</small></div>
    </div>
    <form method="get" class="panel"><div class="panel-body form-row">
        <div class="field"><label for="oh-zip">ZIP Code</label><input id="oh-zip" name="zip" inputmode="numeric" maxlength="5" value="{{ $f['zip'] ?? '' }}" style="max-width:10ch"></div>
        <div class="field"><label for="oh-days">When</label><select id="oh-days" name="days">@foreach ([90 => 'Last 90 days', 365 => 'Last year', 730 => 'Last 2 years'] as $k => $l)<option value="{{ $k }}" @selected($days === $k)>{{ $l }}</option>@endforeach</select></div>
        <div class="field" style="align-self:end"><button class="btn">Search</button>@if (array_filter($f))<a class="btn ghost" href="{{ route('lando.outages') }}">Clear</a>@endif</div>
    </div></form>
    <div class="panel"><div class="panel-head"><h2>Outages</h2><span class="muted">{{ number_format($outages->total()) }}</span></div>
        <div class="table-wrap"><table>
            <thead><tr><th>Banner #</th><th>Started</th><th>Ended</th><th>Length</th><th>ZIP Codes</th><th>Headline</th></tr></thead>
            <tbody>@forelse ($outages as $n)
                <tr><td class="nowrap"><b>#{{ $n->id }}</b></td><td class="nowrap">{{ $n->created_at->setTimezone(config('corral.text_hours.timezone'))->format('n/j/Y g:i A') }}</td>
                    <td class="nowrap">@if ($n->endedAt()){{ $n->endedAt()->setTimezone(config('corral.text_hours.timezone'))->format('n/j/Y g:i A') }}@else @include('backend.partials.pill', ['text' => 'On now', 'tone' => 'bad'])@endif</td>
                    <td class="nowrap">{{ $n->lengthLabel() }}</td><td class="wrap">{{ $n->zipList() ? implode(', ', $n->zipList()) : 'Everywhere' }}</td>
                    <td class="wrap"><b>{{ $n->title }}</b><div class="help">{{ \Illuminate\Support\Str::limit($n->message, 120) }}</div></td></tr>
            @empty <tr><td colspan="6" class="empty">No outages {{ ($f['zip'] ?? null) ? 'for that ZIP ' : '' }}in this time.</td></tr> @endforelse</tbody>
        </table></div>
        @include('backend.partials.pager', ['p' => $outages])
    </div>
@endsection

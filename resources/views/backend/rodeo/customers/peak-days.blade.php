@extends('backend.layouts.app')

@section('crumb', 'Peak Days')

{{-- Busy grid days: the afternoon before, Peak Perks members and customers who turned on peak day alerts get a text --}}
@section('content')
    @include('backend.partials.page-head', ['title' => 'Peak Days', 'sub' => 'Days the grid is expected to be busy. The afternoon before, Peak Perks members and customers who turned on peak day alerts in My Account get a text (an email when they can\'t get texts).'])

    <form method="post" action="{{ route('rodeo.peak-days.store') }}" class="panel">@csrf
        <div class="panel-head"><h2>Add a Peak Day</h2></div>
        <div class="panel-body form-stack">
            <div class="field"><label for="pd-day">Day</label><input id="pd-day" name="day" type="date" required min="{{ today()->toDateString() }}" value="{{ old('day', today()->addDay()->toDateString()) }}">@error('day')<div class="help" style="color:var(--red)">{{ $message }}</div>@enderror</div>
            <div class="field"><label for="pd-start">From</label><select id="pd-start" name="start_hour">@foreach (range(0, 23) as $h)<option value="{{ $h }}" @selected((int) old('start_hour', 14) === $h)>{{ \App\Support\TextHours::hourLabel($h) }}</option>@endforeach</select></div>
            <div class="field"><label for="pd-end">Until</label><select id="pd-end" name="end_hour">@foreach (range(1, 24) as $h)<option value="{{ $h }}" @selected((int) old('end_hour', 19) === $h)>{{ $h === 24 ? 'Midnight' : \App\Support\TextHours::hourLabel($h) }}</option>@endforeach</select>@error('end_hour')<div class="help" style="color:var(--red)">{{ $message }}</div>@enderror</div>
            <div class="field"><label for="pd-zips">ZIP Codes</label><textarea id="pd-zips" name="zips" rows="2" placeholder="Blank for everyone, or 77002, 787">{{ old('zips') }}</textarea>@error('zips')<div class="help" style="color:var(--red)">{{ $message }}</div>@enderror</div>
            <div class="field"><label for="pd-note">Added to the Text</label><input id="pd-note" name="note" maxlength="300" value="{{ old('note') }}" placeholder="Optional, e.g. Credits are doubled this time."></div>
            <button class="btn cyan">Add Peak Day</button>
        </div>
    </form>

    <div class="panel"><div class="panel-head"><h2>Peak Days</h2><span class="muted">{{ $items->total() }}</span></div><div class="table-wrap"><table>
        <thead><tr><th>Peak Day #</th><th>Day</th><th>Hours</th><th>ZIP Codes</th><th class="num">Reaches</th><th>Alert</th><th>Added By</th><th></th></tr></thead>
        <tbody>@forelse ($items as $d)
            <tr><td class="nowrap"><b>#{{ $d->id }}</b></td><td class="nowrap">{{ $d->day->format('D n/j/Y') }}</td><td class="nowrap">{{ $d->hours() }}</td>
                <td class="wrap mono">{{ $d->zips ?: 'Everyone' }}</td><td class="num">{{ number_format($d->sent_at ? $d->sent_count : $d->recipients()->count()) }}</td>
                <td class="nowrap">@if ($d->sent_at)@include('backend.partials.pill', ['text' => 'Sent '.$d->sent_at->setTimezone('America/Chicago')->format('n/j g:i A'), 'tone' => 'ok'])@elseif ($d->day->lt(today()))@include('backend.partials.pill', ['text' => 'Not sent', 'tone' => ''])@else Goes out {{ $d->day->copy()->subDay()->format('n/j') }} afternoon @endif</td>
                <td class="nowrap">{{ $d->user?->name ?? '—' }}</td>
                <td class="actions">@if (! $d->sent_at && $d->day->gte(today()))
                    <form method="post" action="{{ route('rodeo.peak-days.send', $d) }}" data-confirm="Send the peak day #{{ $d->id }} alert now?|Texts go out inside each customer's text window.|Send">@csrf<button class="btn sm">Send Now</button></form>
                    <form method="post" action="{{ route('rodeo.peak-days.destroy', $d) }}" data-confirm="Remove peak day #{{ $d->id }}?">@csrf @method('delete')<button class="btn sm ghost">Remove</button></form>
                @endif</td></tr>
        @empty <tr><td colspan="8" class="empty">No peak days yet.</td></tr> @endforelse</tbody>
    </table></div>
    @include('backend.partials.pager', ['p' => $items])
    </div>
@endsection

@extends('backend.layouts.app')

@section('crumb', 'Weather Notices')

{{-- Heads-ups before extreme weather, to customers whose service is on in the ZIP codes picked. Texts follow each customer's text window. --}}
@section('content')
    @php [$kLabel, $kSubject, $kMessage, $kSubjectEs, $kMessageEs] = config('corral.weather_notices.'.$kind) + [3 => '', 4 => '']; @endphp
    @include('backend.partials.page-head', ['title' => 'Weather Notices', 'sub' => 'A heads-up before extreme weather to customers whose service is on in the ZIP codes you pick. Texts go out inside each customer\'s text window.'])

    <form method="get" action="{{ route('rodeo.weather') }}" class="panel"><div class="panel-head"><h2>1. Who Gets It</h2></div><div class="panel-body form-stack">
        <div class="field"><label for="w-kind">Weather</label><select id="w-kind" name="kind">@foreach (config('corral.weather_notices') as $k => [$l])<option value="{{ $k }}" @selected($kind === $k)>{{ $l }}</option>@endforeach</select></div>
        <div class="field"><label for="w-zips">ZIP Codes</label><textarea id="w-zips" name="zips" rows="2" placeholder="77002, 77003 or 787 for every ZIP starting with 787">{{ $zips }}</textarea></div>
        <div class="actions"><button class="btn">Check Who Gets It</button>@if ($reach !== null)<b>{{ number_format($reach) }} {{ Str::plural('customer', $reach) }}</b>@endif</div>
    </div></form>

    @if ($reach)
    <form method="post" action="{{ route('rodeo.weather.send') }}" class="panel" data-confirm="Send to {{ number_format($reach) }} customers?|They get it right away (texts inside their text window).|Send">@csrf
        <input type="hidden" name="kind" value="{{ $kind }}"><input type="hidden" name="zips" value="{{ $zips }}">
        <div class="panel-head"><h2>2. The Message</h2><span class="muted">{{ $kLabel }} · {{ number_format($reach) }} customers</span></div><div class="panel-body form-stack">
            <div class="field"><label for="w-channel">Send By</label><select id="w-channel" name="channel"><option value="Both">Text and email</option><option value="SMS">Text only</option><option value="Email">Email only</option></select></div>
            <div class="field"><label for="w-subject">Email Subject</label><input id="w-subject" name="subject" maxlength="150" value="{{ old('subject', $kSubject) }}"></div>
            <div class="field"><label for="w-message">Message</label><textarea id="w-message" name="message" maxlength="640" rows="4" required>{{ old('message', $kMessage) }}</textarea></div>
            <div class="field"><label for="w-subject-es">Email Subject, Spanish</label><input id="w-subject-es" name="subject_es" maxlength="150" value="{{ old('subject_es', $kSubjectEs) }}"></div>
            <div class="field"><label for="w-message-es">Message, Spanish</label><textarea id="w-message-es" name="message_es" maxlength="640" rows="4">{{ old('message_es', $kMessageEs) }}</textarea>
                <div class="help">Customers whose language is Spanish get this version. Left blank, they get the English one.</div></div>
            <button class="btn cyan">Send Weather Notice</button>
        </div>
    </form>
    @elseif ($reach === 0)
        <div class="alert info">No customers with service on in those ZIP codes.</div>
    @endif

    <div class="panel"><div class="panel-head"><h2>Sent</h2><span class="muted">{{ $items->total() }}</span></div><div class="table-wrap"><table>
        <thead><tr><th>Notice #</th><th>Sent</th><th>Weather</th><th>ZIP Codes</th><th class="num">Customers</th><th class="num">Texts</th><th class="num">Emails</th><th>By</th></tr></thead>
        <tbody>@forelse ($items as $w)
            <tr><td class="nowrap"><b>#{{ $w->id }}</b></td><td class="nowrap">{{ $w->created_at->format('n/j/Y g:i A') }}</td><td class="wrap">{{ $w->kindLabel() }}<div class="help">{{ Str::limit($w->message, 60) }}</div></td>
                <td class="wrap mono">{{ $w->zips }}</td><td class="num">{{ number_format($w->customers) }}</td><td class="num">{{ number_format($w->texts) }}</td><td class="num">{{ number_format($w->emails) }}</td><td class="nowrap">{{ $w->user?->name ?? '—' }}</td></tr>
        @empty <tr><td colspan="8" class="empty">None sent yet.</td></tr> @endforelse</tbody>
    </table></div>
    @include('backend.partials.pager', ['p' => $items])
    </div>
@endsection

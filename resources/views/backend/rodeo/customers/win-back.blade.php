@extends('backend.layouts.app')

@section('crumb', 'Win-Back Emails')

{{-- Offers to former customers a set number of days after they leave (et:win-back, daily). Marketing: only to people who still get marketing emails. --}}
@section('content')
    @include('backend.partials.page-head', ['title' => 'Win-Back Emails', 'sub' => 'An email with your offer to former customers a set number of days after they leave. It goes only to people who still get marketing emails, and only once per offer.'])

    @foreach ($offers as $o)
    <form method="post" action="{{ route('rodeo.win-back.save', $o) }}" class="panel">@csrf @method('put')
        <div class="panel-head"><h2>{{ $o->days }} Days After Leaving</h2>@include('backend.partials.pill', ['text' => $o->active ? 'On' : 'Off', 'tone' => $o->active ? 'ok' : ''])</div>
        <div class="panel-body form-stack">
            <div class="field"><label for="offer-{{ $o->id }}">Offer</label><textarea id="offer-{{ $o->id }}" name="offer" maxlength="500" rows="3" required>{{ old('offer', $o->offer) }}</textarea></div>
            <div class="field"><label for="offer-es-{{ $o->id }}">Offer, Spanish</label><textarea id="offer-es-{{ $o->id }}" name="offer_es" maxlength="500" rows="3">{{ old('offer_es', $o->offer_es) }}</textarea><div class="help">Former customers whose language is Spanish get this version. Left blank, they get the English one.</div></div>
            <div class="field"><label for="code-{{ $o->id }}">Promo Code</label><select id="code-{{ $o->id }}" name="promo_code"><option value="">None</option>
                @foreach ($codes as $code)<option value="{{ $code->code }}" @selected(old('promo_code', $o->promo_code) === $code->code)>{{ $code->code }}: {{ $code->description }}</option>@endforeach</select></div>
            <label class="check"><input type="checkbox" name="active" value="1" @checked($o->active)> Send this email</label>
            <details><summary>Preview</summary><p class="help" style="white-space:pre-wrap">{{ $o->message(new \App\Models\Customer(['first_name' => 'Avery'])) }}</p></details>
            <div class="actions"><button class="btn cyan">Save</button>@if ($o->editor)<span class="help">Last saved by {{ $o->editor->name }}, {{ $o->updated_at->format('n/j/Y') }}</span>@endif</div>
        </div>
    </form>
    @endforeach

    <div class="panel"><div class="panel-head"><h2>Sent</h2><span class="muted">{{ $sends->total() }}</span></div><div class="table-wrap"><table>
        <thead><tr><th>Email #</th><th>Sent</th><th>Customer</th><th>Offer</th><th>Status</th></tr></thead>
        <tbody>@forelse ($sends as $s)
            <tr><td class="nowrap"><b>#{{ $s->id }}</b></td><td class="nowrap">{{ $s->created_at->format('n/j/Y g:i A') }}</td>
                <td>@if ($s->customer)@include('backend.partials.account-link', ['c' => $s->customer]) {{ $s->customer->name }}@endif</td>
                <td class="wrap">{{ $s->days }} days · {{ \Illuminate\Support\Str::limit($s->offer, 80) }}@if ($s->promo_code)<div class="help mono">{{ $s->promo_code }}</div>@endif</td>
                <td>{{ $s->contactLog ? ($s->contactLog->clicked_at ? 'Clicked' : ($s->contactLog->opened_at ? 'Opened' : ucfirst($s->contactLog->status))) : '—' }}</td></tr>
        @empty <tr><td colspan="5" class="empty">None sent yet.</td></tr> @endforelse</tbody>
    </table></div>
    @include('backend.partials.pager', ['p' => $sends])
    </div>
@endsection

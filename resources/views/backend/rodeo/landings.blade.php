@extends('backend.layouts.app')

@section('crumb', 'Landing Pages')

{{-- A simple website page per campaign; its button starts sign-up with the campaign's MSID and promo code --}}
@section('content')
    @include('backend.partials.page-head', ['title' => 'Landing Pages', 'sub' => 'A simple page on the website for a campaign, at /go/your-page-name. The button starts sign-up with the MSID and promo code filled in, so sign-ups count toward the campaign.'])
    @if ($errors->any())<div class="alert bad" role="alert">{{ $errors->first() }}</div>@endif
    @php $l = $edit; @endphp
    <form method="post" action="{{ $l ? route('rodeo.landings.update', $l) : route('rodeo.landings.store') }}" class="panel">@csrf @if ($l) @method('PUT') @endif
        <div class="panel-head"><h2>{{ $l ? 'Change Landing Page #'.$l->id : 'New Landing Page' }}</h2>@if ($l)<a class="btn sm ghost" href="{{ route('rodeo.landings') }}">Cancel</a>@endif</div>
        <div class="panel-body landing-form">
            <div class="field"><label for="lp-title">Name (browser tab)</label><input id="lp-title" name="title" required maxlength="120" value="{{ old('title', $l?->title) }}"></div>
            <div class="field"><label for="lp-slug">Page address</label><div class="prefix-input"><span>/go/</span><input id="lp-slug" name="slug" required maxlength="60" pattern="[a-z0-9]+(-[a-z0-9]+)*" placeholder="fall-savings" value="{{ old('slug', $l?->slug) }}"></div></div>
            <div class="field"><label for="lp-camp">Campaign</label><select id="lp-camp" name="campaign_id"><option value="">None</option>@foreach ($campaigns as $c)<option value="{{ $c->id }}" @selected((string) old('campaign_id', $l?->campaign_id) === (string) $c->id)>{{ $c->name }}</option>@endforeach</select><div class="help">Its MSID and promo code are used unless you type others.</div></div>
            <div class="field span-all"><label for="lp-head">Headline</label><input id="lp-head" name="headline" required maxlength="160" value="{{ old('headline', $l?->headline) }}"></div>
            <div class="field span-all"><label for="lp-body">Text</label><textarea id="lp-body" name="body" maxlength="3000" rows="4">{{ old('body', $l?->body) }}</textarea></div>
            <div class="field"><label for="lp-btn">Button text</label><input id="lp-btn" name="button_text" required maxlength="40" value="{{ old('button_text', $l?->button_text ?? 'See Plans') }}"></div>
            <div class="field"><label for="lp-msid">MSID</label><input id="lp-msid" name="msid" inputmode="numeric" maxlength="20" value="{{ old('msid', $l?->msid) }}"></div>
            <div class="field"><label for="lp-promo">Promo code</label><input id="lp-promo" name="promo_code" maxlength="40" value="{{ old('promo_code', $l?->promo_code) }}"></div>
            <div class="field"><label class="check"><input type="hidden" name="active" value="0"><input type="checkbox" name="active" value="1" @checked(old('active', $l?->active ?? true))> Live on the website</label></div>
            <div><button class="btn cyan">{{ $l ? 'Save' : 'Make Page' }}</button></div>
        </div>
    </form>
    <div class="panel"><div class="table-wrap"><table>
        <thead><tr><th>Page #</th><th>Made</th><th>Page</th><th>Campaign</th><th class="num">Visits</th><th class="num">Sign-ups</th><th>Status</th></tr></thead>
        <tbody>@forelse ($rows as $r)
            @php $u = route('rodeo.landings', ['edit' => $r->id]); @endphp
            <tr class="click" data-href="{{ $u }}"><td class="nowrap"><a href="{{ $u }}"><b>#{{ $r->id }}</b></a></td><td class="nowrap">{{ $r->created_at->format('n/j/Y') }}<div class="help">{{ $r->creator?->name }}</div></td>
                <td>{{ $r->title }}<div class="help mono">/go/{{ $r->slug }}</div></td><td>{{ $r->campaign?->name ?? '—' }}@if ($r->msid)<div class="help">MSID {{ $r->msid }}{{ $r->promo_code ? ' · '.$r->promo_code : '' }}</div>@endif</td>
                <td class="num">{{ number_format($r->visits) }}</td><td class="num">{{ number_format($r->signups()) }}</td>
                <td>@include('backend.partials.pill', ['text' => $r->active ? 'Live' : 'Off', 'tone' => $r->active ? 'ok' : ''])</td></tr>
        @empty <tr><td colspan="7" class="empty">No landing pages yet.</td></tr> @endforelse</tbody>
    </table></div>@include('backend.partials.pager', ['p' => $rows])</div>
@endsection

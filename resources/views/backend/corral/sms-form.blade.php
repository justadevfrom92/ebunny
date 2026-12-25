@extends('backend.layouts.app')

@section('crumb', 'Send a Text')

@section('content')
    @include('backend.partials.page-head', ['title' => 'Send a Text', 'sub' => $c ? 'To '.e($c->name).' at <span class="mono">'.e($c->phone).'</span>' : 'Texts go to the phone number on the account.'])
    @unless ($ready)<div class="alert info" style="margin-bottom:16px"><b>Texts are logged, not sent.</b> Add the Twilio settings to .env (see Sheriff → APIs) to send texts.</div>@endunless
    @if ($recent->isNotEmpty())
        <div class="panel simple-form" style="margin-bottom:16px"><div class="panel-head"><h2>Last messages</h2></div><div class="table-wrap"><table><tbody>
            @foreach ($recent as $m)<tr><td class="nowrap">{{ $m->created_at->format('n/j g:i A') }}</td><td>{{ $m->direction === 'in' ? 'From customer' : 'To customer' }}</td><td class="wrap">{{ $m->body }}</td></tr>@endforeach
        </tbody></table></div></div>
    @endif
    <form method="post" action="{{ route('corral.sms.send') }}" class="panel simple-form">@csrf
        <div class="panel-body form-grid">
            <label for="account">Account Number</label><input id="account" name="account" required value="{{ old('account', $c?->account) }}" inputmode="numeric" style="max-width:16ch">
            @if ($replies->isNotEmpty())
                <label for="saved-reply">Saved Reply</label><select id="saved-reply" data-fill="message"><option value="">-- Pick a saved reply --</option>
                    @foreach ($replies as $r)<option value="{{ $r->textFor($c) }}">{{ $r->name }}</option>@endforeach</select>
            @endif
            @if ($c?->language === 'Spanish')<span></span><div class="alert info" style="margin:0">{{ $c->first_name ?: $c->name }}'s language is Spanish. Saved replies fill in their Spanish text when they have one.</div>@endif
            <label for="message">Message</label><textarea id="message" name="message" required maxlength="480" style="min-height:110px;font-family:inherit">{{ old('message') }}</textarea>
            <label for="urgency">When</label><select id="urgency" name="urgency">
                <option value="">Routine: 9 AM – 8 PM the customer's time (held until 9 AM otherwise)</option>
                @foreach (config('corral.text_hours.urgent') as $k => $l)<option value="{{ $k }}" @selected(old('urgency') === $k)>Urgent, send now: {{ $l }}</option>@endforeach
            </select>
        </div>
        <div class="panel-body actions"><button class="btn cyan">Send Text</button><a class="btn ghost" href="{{ route('corral.sms') }}">Cancel</a></div>
    </form>
@endsection

@extends('backend.layouts.app')

@section('crumb', $c->account.' › '.$label)

{{-- One account action. Fields come from config/corral.php; with no fields it is a confirmation. --}}
@section('content')
    @include('backend.partials.page-head', [
        'title' => $label,
        'sub' => e($c->name).' · Account <span class="mono">'.e($c->account).'</span> · Balance $'.number_format($c->balance, 2),
        'actions' => '<a class="btn ghost" href="'.route('corral.customers.show', $c).'#actions">Back to account</a>',
    ])

    @if ($callerCheck)
        <div class="alert bad" id="needs-caller-check"><b>Check the caller first.</b> Pass the caller check on the account before making changes. <a href="{{ route('corral.customers.show', $c) }}#caller-check">Go to Caller Check</a></div>
    @endif
    @if ($action === 'text-hours' && ! $needsApproval)
    {{-- Laid out like the Text Messages card the customer sees in My Account --}}
    @php [$tS, $tE] = \App\Support\TextHours::window($c); @endphp
    <form method="post" action="{{ route('corral.customers.action.run', [$c, $action]) }}" class="panel">@csrf
        <div class="panel-head"><h2>Text Messages</h2></div>
        <div class="panel-body">
            <p class="muted" style="margin:0 0 14px">When we can text {{ $c->name }} about their account. Pick a window of at least {{ config('corral.text_hours.min_hours') }} hours.</p>
            <div class="text-hours-pick">
                <div class="field"><label for="f-start">From</label><select id="f-start" name="start" required>
                    @foreach (\App\Support\TextHours::startHours() as $h)<option value="{{ $h }}" @selected((int) old('start', $tS) === $h)>{{ \App\Support\TextHours::hourLabel($h) }}</option>@endforeach
                </select></div>
                <div class="field"><label for="f-end">Until</label><select id="f-end" name="end" required>
                    @foreach (\App\Support\TextHours::endHours() as $h)<option value="{{ $h }}" @selected((int) old('end', $tE) === $h)>{{ \App\Support\TextHours::hourLabel($h) }}</option>@endforeach
                </select></div>
            </div>
            <div class="actions" style="margin-top:16px">
                <button class="btn">Save Text Times</button>
                <a class="btn ghost" href="{{ route('corral.customers.show', $c) }}#actions">Cancel</a>
            </div>
            <p class="muted" style="margin:12px 0 0">Urgent texts, like outages, service emergencies, disconnect or reconnect notices and account security alerts, can still go any time.</p>
        </div>
    </form>
    @else
    {{-- Before a move-out or cancel: the save offers that fit, and a quick record of what the customer said --}}
    @if (in_array($action, ['move-out', 'cancel-order'], true) && ($saveOffers = \App\Models\SaveOffer::for(null))->isNotEmpty())
    <div class="panel save-panel"><div class="panel-head"><h2>Before You Do This: Save Offers</h2><a class="muted" href="{{ route('corral.save-offers') }}">All offers</a></div>
        <div class="panel-body">
            <p class="muted" style="margin:0 0 12px">Ask why they're leaving, then offer what fits. Record what they said; if they stay, nothing below needs to be done.</p>
            @foreach ($saveOffers as $o)
                <form method="post" action="{{ route('corral.customers.save-attempt', $c) }}" class="save-offer">@csrf
                    <input type="hidden" name="save_offer_id" value="{{ $o->id }}"><input type="hidden" name="action" value="{{ $action }}">
                    <div class="so-text"><b>{{ $o->name }}</b>@if ($o->credit) <span class="pill ok">${{ number_format($o->credit, 2) }} credit</span>@endif
                        <div class="help">For: {{ collect($o->reasons)->map(fn ($r) => config('corral.leave_reasons.'.$r))->filter()->implode(', ') }}</div>
                        <p>{{ $o->script }}</p></div>
                    <div class="so-do">
                        <select name="reason" aria-label="Why they're leaving (offer {{ $o->name }})"><option value="">Reason…</option>@foreach (collect(config('corral.leave_reasons'))->except('none') as $k => $l)<option value="{{ $k }}" @selected(count($o->reasons ?? []) === 1 && $o->reasons[0] === $k)>{{ $l }}</option>@endforeach</select>
                        <button class="btn sm cyan" name="outcome" value="saved">They Stayed</button>
                        <button class="btn sm ghost" name="outcome" value="declined">Said No</button>
                    </div>
                </form>
            @endforeach
        </div>
    </div>
    @endif
    <div class="panel"><div class="panel-body">
        <form method="post" action="{{ route($needsApproval ? 'corral.customers.action.request' : 'corral.customers.action.run', [$c, $action]) }}" class="form-grid">@csrf
            @forelse ($fields as $name => [$fLabel, $type])
                <label for="f-{{ $name }}">{{ $fLabel }}</label>
                @switch($type)
                    @case('money')
                        <input id="f-{{ $name }}" name="{{ $name }}" type="number" step="0.01" min="0.01" value="{{ old($name, $name === 'amount' && in_array($action, ['make-payment', 'payment-arrangement', 'deferred-payment-plan'], true) && $c->balance > 0 ? number_format($c->balance, 2, '.', '') : '') }}" required>
                        @if ($overLimit)<p class="help" style="grid-column:2">Over ${{ number_format($overLimit, 2) }} goes to a Lead for approval.</p>@endif
                        @break
                    @case('number')
                        <input id="f-{{ $name }}" name="{{ $name }}" type="number" step="1" min="1" value="{{ old($name) }}" required>
                        @break
                    @case('date')
                        <input id="f-{{ $name }}" name="{{ $name }}" type="date" value="{{ old($name, today()->toDateString()) }}" required>
                        @break
                    @case('textarea')
                        <textarea id="f-{{ $name }}" name="{{ $name }}" maxlength="2000" required style="font-family:inherit;min-height:140px">{{ old($name) }}</textarea>
                        @break
                    @case('hour')
                        @php $cur = \App\Support\TextHours::window($c)[$name === 'start' ? 0 : 1]; @endphp
                        <select id="f-{{ $name }}" name="{{ $name }}" required>
                            @foreach (range(config('corral.text_hours.earliest'), config('corral.text_hours.latest')) as $h)<option value="{{ $h }}" @selected((int) old($name, $cur) === $h)>{{ \App\Support\TextHours::hourLabel($h) }}</option>@endforeach
                        </select>
                        @break
                    @case('day')
                        <select id="f-{{ $name }}" name="{{ $name }}" required>
                            @foreach (range(1, 28) as $d)<option value="{{ $d }}" @selected((int) old($name, $c->bill_due_day ?? $c->due_date?->day) === $d)>{{ \App\Support\BillingChoices::dayLabel($d) }} of each month</option>@endforeach
                        </select>
                        @break
                    @case('leave')
                        <select id="f-{{ $name }}" name="{{ $name }}" required><option value="">-- Ask the customer --</option>@foreach (config('corral.leave_reasons') as $k => $l)<option value="{{ $k }}" @selected(old($name) === $k)>{{ $l }}</option>@endforeach</select>
                        @break
                    @case('choice')
                        <select id="f-{{ $name }}" name="{{ $name }}" required>@foreach ($fields[$name][2] ?? [] as $o)<option @selected(old($name) === $o)>{{ $o }}</option>@endforeach</select>
                        @break
                    @case('language')
                        <select id="f-{{ $name }}" name="{{ $name }}" required>@foreach (['English', 'Spanish'] as $l)<option @selected(old($name, $c->language) === $l)>{{ $l }}</option>@endforeach</select>
                        <div class="help">Automatic emails and texts (receipts, reminders, alerts) go out in this language.</div>
                        @break
                    @case('cbday')
                        <select id="f-{{ $name }}" name="{{ $name }}" required>@foreach (\App\Models\Callback::days() as $d => $l)<option value="{{ $d }}" @selected(old($name) === $d)>{{ $l }}</option>@endforeach</select>
                        @break
                    @case('slot')
                        <select id="f-{{ $name }}" name="{{ $name }}" required>@foreach (\App\Models\Callback::slots() as $t => $l)<option value="{{ $t }}" @selected(old($name) === $t)>{{ $l }}</option>@endforeach</select>
                        @break
                    @case('cbreason')
                        <select id="f-{{ $name }}" name="{{ $name }}" required>@foreach (config('corral.callbacks.reasons') as $r)<option @selected(old($name) === $r)>{{ $r }}</option>@endforeach</select>
                        @break
                    @case('urgency')
                        <select id="f-{{ $name }}" name="{{ $name }}">
                            <option value="">Routine: 9 AM – 8 PM the customer's time (held until 9 AM otherwise)</option>
                            @foreach (config('corral.text_hours.urgent') as $k => $l)<option value="{{ $k }}" @selected(old($name) === $k)>Urgent, send now: {{ $l }}</option>@endforeach
                        </select>
                        @break
                    @case('method')
                        <select id="f-{{ $name }}" name="{{ $name }}" required><option value="">-- Payment method --</option>
                            @foreach ($methods as $m)<option value="{{ $m->id }}" @selected(old($name, $methods->firstWhere('autopay', true)?->id) == $m->id)>{{ $m->label() }}{{ $m->autopay ? ' (AutoPay)' : '' }}</option>@endforeach
                        </select>
                        @break
                    @case('payment')
                        <select id="f-{{ $name }}" name="{{ $name }}" required><option value="">-- Payment --</option>
                            @foreach ($payments as $p)<option value="{{ $p->id }}" @selected(old($name) == $p->id)>{{ $p->paid_on?->format('n/j/Y') }} · ${{ number_format($p->amount, 2) }} · {{ $p->method }} · {{ $p->status }}</option>@endforeach
                        </select>
                        @break
                    @case('fee')
                        @php $fees = \App\Support\FeeWaivers::fees($c); @endphp
                        <select id="f-{{ $name }}" name="{{ $name }}" required><option value="">-- Fee --</option>
                            @foreach ($fees as $fe)<option value="{{ $fe->id }}" @selected(old($name) == $fe->id)>{{ $fe->created_at->format('n/j/Y') }} · {{ $fe->description }} · ${{ number_format($fe->amount, 2) }} ({{ $fe->status }})</option>@endforeach
                        </select>
                        <div class="help">{{ \App\Support\FeeWaivers::waivedThisYear($c) }} waived in the last 12 months. More than {{ config('billing.fee_waivers.free_per_year') }} a year, or over your credit limit, goes to a Lead.</div>
                        @break
                    @case('bill')
                        <select id="f-{{ $name }}" name="{{ $name }}" required><option value="">-- Bill --</option>
                            @foreach ($c->bills()->latest('billed_on')->limit(12)->get() as $bb)<option value="{{ $bb->id }}" @selected(old($name) == $bb->id)>{{ $bb->billed_on->format('n/j/Y') }} · {{ $bb->reference }} · ${{ number_format($bb->amount, 2) }}</option>@endforeach
                        </select>
                        @break
                    @case('template')
                        <select id="f-{{ $name }}" name="{{ $name }}" required><option value="">-- Template --</option>
                            @foreach (\App\Models\EmailTemplate::orderBy('name')->pluck('name') as $t)<option @selected(old($name) === $t)>{{ $t }}</option>@endforeach
                        </select>
                        @break
                    @default
                        <input id="f-{{ $name }}" name="{{ $name }}" maxlength="200" value="{{ old($name, request()->query($name)) }}" required>
                @endswitch
            @empty
                @unless ($needsApproval)<p style="grid-column:1/-1">Run <b>{{ $label }}</b> on {{ $c->name }}'s account? A note is added to the account with your name.</p>@endunless
            @endforelse
            @if ($needsApproval)
                <label for="approval_note">Why (for the Lead)</label><input id="approval_note" name="approval_note" maxlength="500" value="{{ old('approval_note') }}">
            @endif
            {{-- Merge: what comes over from the duplicate, before it's done --}}
            @if ($action === 'merge-account' && ($dupAcct = request('account', old('account'))) && ($dup = \App\Models\Customer::where('account', $dupAcct)->where('id', '!=', $c->id)->first()))
                @php $willMove = \App\Services\AccountActions::mergePreview($dup); @endphp
                <div class="alert info merge-preview" style="grid-column:1/-1">
                    <b>Merging {{ $dup->account }} ({{ $dup->name }}, {{ $dup->status }}) into {{ $c->account }}.</b>
                    @if ($dup->merged_into_id)<div style="color:var(--red)">{{ $dup->account }} was already merged into another account.</div>@endif
                    <div>Comes over: {{ $willMove ? collect($willMove)->map(fn ($n, $l) => $n.' '.$l)->implode(', ') : 'nothing' }}{{ (float) $dup->balance ? '; balance $'.number_format((float) $dup->balance, 2).' is added to this account' : '' }}.</div>
                    <div class="help">The duplicate keeps its plan, products, addresses and ERCOT history, and is marked as merged.</div>
                </div>
            @endif
            @error('confirm_duplicate')
                <div class="alert bad" style="grid-column:1/-1">{{ $message }}
                    <label class="check" style="margin-top:6px"><input type="checkbox" name="confirm_duplicate" value="1"> Yes, take a second payment</label></div>
            @enderror
            @if ($action === 'make-payment' && $methods->isEmpty())
                <p class="help" style="grid-column:1/-1">No payment methods on file. Add one through MyAccount or the customer's next payment.</p>
            @endif
            <div class="actions" style="grid-column:1/-1">
                @if ($needsApproval)
                    <button class="btn cyan">Request Lead Approval</button>
                @else
                    <button class="btn {{ in_array($action, ['delete-order', 'disconnect', 'cancel-order']) ? 'red' : '' }}">{{ $fields ? 'Submit' : 'Yes, '.\Illuminate\Support\Str::after($label, ' - ') }}</button>
                @endif
                <a class="btn ghost" href="{{ route('corral.customers.show', $c) }}#actions">Cancel</a>
            </div>
        </form>
    </div></div>
    @endif
@endsection

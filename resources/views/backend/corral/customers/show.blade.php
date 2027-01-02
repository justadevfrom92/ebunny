@extends('backend.layouts.app')

@section('crumb', $c->account)

{{-- The Corral account page, in the same order as the original. --}}
@section('content')
    @php $money = fn ($v) => $v < 0 ? '($'.number_format(abs($v), 2).')' : '$'.number_format($v, 2); @endphp

    @include('backend.partials.page-head', [
        'title' => $c->name.($c->preferred_name ? ' ('.$c->preferred_name.')' : ''),
        'sub' => 'Account <span class="mono">'.e($c->account).'</span> · Ticket <span class="mono">'.e($c->ticket).'</span> · '
            .view('backend.partials.pill', ['text' => $c->status, 'tone' => $c->statusTone()])->render(),
        'actions' => '<form method="post" action="'.route('corral.customers.bookmark', $c).'" class="inline">'.csrf_field().'<button class="btn ghost">'.($bookmarked ? '★ Bookmarked' : '☆ Bookmark').'</button></form>'
            .'<form method="post" action="'.route('corral.customers.watch', $c).'" class="inline">'.csrf_field().'<button class="btn ghost" title="Get a notification when a payment, ticket, service order or status changes">'.($watching ? '👁 Watching' : 'Watch').'</button></form>'
            .'<a class="btn ghost" href="'.route('corral.customers.ticket', $c).'">Account Ticket</a>'
            .'<a class="btn ghost" href="'.route('corral.customers.timeline', $c).'">Timeline</a>'
            .'<a class="btn ghost" href="'.route('corral.customers.summary', $c).'" target="_blank" rel="noopener">Print Summary</a>',
    ])

    <nav class="jump" aria-label="Sections">
        @foreach (['actions' => 'Actions', 'general' => 'General', 'products' => 'Products', 'address' => 'Address', 'stars' => 'Stars', 'details' => 'Details', 'files' => 'Files', 'notes' => 'Notes', 'calls' => 'Calls & Texts', 'bills' => 'Bills & Payments', 'plans' => 'Plans & Addresses', 'ercot' => 'ERCOT', 'tech' => 'TECH', 'warehouse' => 'Warehouse', 'logs' => 'Logs'] as $id => $label)
            <a href="#{{ $id }}">{{ $label }}</a>
        @endforeach
    </nav>

    {{-- Tags: free-form labels, searchable from Customer Search --}}
    <div class="tag-row" id="tags">
        @foreach ($c->tags as $t)
            <span class="chip"><a href="{{ route('corral.customers.index', ['tag' => $t->tag]) }}">{{ $t->tag }}</a><form method="post" action="{{ route('corral.tags.remove', $t) }}" class="inline">@csrf @method('delete')<button class="chip-x" aria-label="Remove tag {{ $t->tag }}">×</button></form></span>
        @endforeach
        <form method="post" action="{{ route('corral.customers.tags.add', $c) }}" class="tag-add">@csrf
            <input name="tag" maxlength="40" required placeholder="Add a tag" aria-label="Add a tag" list="tag-list"><button class="btn sm ghost">Add Tag</button>
            <datalist id="tag-list">@foreach (\App\Models\CustomerTag::inUse() as $t)<option value="{{ $t }}">@endforeach</datalist>
        </form>
    </div>

    @php $alsoHere = \App\Support\AccountPresence::here($c, auth()->user()); @endphp
    <div class="alert info" id="also-here" data-here="{{ route('corral.customers.here', $c) }}" @if (! $alsoHere) hidden @endif><b>Also on this account now:</b> <span>{{ \App\Support\AccountPresence::label($alsoHere) }}</span>. Check with them before calling or changing anything.</div>
    @if ($coworkerOwner = \App\Support\CoworkerAccounts::owner($c))
        <div class="alert warn"><b>Coworker's account:</b> this is {{ $coworkerOwner->is(auth()->user()) ? 'your own' : $coworkerOwner->name.'\'s' }} customer account. Each visit is logged with their name for Leads.</div>
    @endif
    @if ($c->mergedInto)
        <div class="alert bad"><b>Merged</b> This account was merged into @include('backend.partials.account-link', ['c' => $c->mergedInto]) {{ $c->mergedInto->name }} as a duplicate.</div>
    @endif

    {{-- Next Steps (what to do on this account now) and Account Health (0–100) --}}
    @php $nextSteps = \App\Support\NextSteps::for($c); $health = \App\Support\AccountHealth::for($c); @endphp
    <div class="grid-2 next-health">
        <div class="panel" id="next-steps"><div class="panel-head"><h2>Next Steps</h2><span class="muted">{{ count($nextSteps) }}</span></div>
            <div class="panel-body">@if ($nextSteps)<ul class="next-steps">@foreach ($nextSteps as $st)<li @class([$st['tone']])><a href="{{ $st['url'] }}">{{ $st['text'] }}</a></li>@endforeach</ul>
                @else<p class="muted" style="margin:0">Nothing waiting on this account.</p>@endif</div></div>
        <div class="panel" id="health"><div class="panel-head"><h2>Account Health</h2>@include('backend.partials.pill', ['text' => $health['band'][0], 'tone' => $health['band'][1]])</div>
            <div class="panel-body"><div class="health-score"><strong>{{ $health['score'] }}</strong><span>/ 100</span></div>
                @if ($health['reasons'])<ul class="health-reasons">@foreach ($health['reasons'] as [$why, $pts])<li><span>{{ $why }}</span><b @class(['ok' => $pts > 0, 'bad' => $pts < 0])>{{ $pts > 0 ? '+' : '' }}{{ $pts }}</b></li>@endforeach</ul>
                @else<p class="muted" style="margin:0">No payment, complaint or usage problems.</p>@endif</div></div>
    </div>
    @if ($c->hardship_reason && $c->hardship_until)
        <div class="alert {{ \App\Support\Hardship::active($c) ? 'info' : '' }}" id="hardship"><b>Hardship hold{{ \App\Support\Hardship::active($c) ? '' : ' (ended)' }}:</b> {{ \App\Support\Hardship::REASONS[$c->hardship_reason] ?? $c->hardship_reason }} until {{ $c->hardship_until->format('n/j/Y') }}. {{ $c->hardship_note }}
            @if (\App\Support\Hardship::active($c) && auth()->user()->isLead())<form method="post" action="{{ route('corral.customers.hardship-end', $c) }}" class="inline" data-confirm="End the hardship hold now?|Past-due steps start again.|End Hold">@csrf<button class="btn sm ghost">End Hold</button></form>@endif</div>
    @endif

    {{-- Pinned notes stay at the top of the account --}}
    @if ($c->pinnedNotes->isNotEmpty())
        <div class="pinned-notes" id="pinned">
            @foreach ($c->pinnedNotes as $n)
                <div class="pinned-note"><span class="pin-label">Pinned</span><p>{{ $n->body }}</p>
                    <span class="help">#{{ $n->id }} · {{ $n->author ?? 'System' }} · pinned {{ $n->pinned_at->format('n/j/Y') }}{{ $n->pinnedBy ? ' by '.$n->pinnedBy->name : '' }}</span>
                    <form method="post" action="{{ route('corral.notes.pin', $n) }}" class="inline">@csrf<button class="link-btn">[ unpin ]</button></form></div>
            @endforeach
        </div>
    @endif

    {{-- Alerts from flags, and the protection cross-sell --}}
    @foreach ($banners as [$bTitle, $bText])
        <div class="alert bad"><b>{{ $bTitle }}</b> {{ $bText }}</div>
    @endforeach
    @error('action')<div class="alert bad" role="alert">{{ $message }}</div>@enderror
    @error('caller')<div class="alert bad" role="alert">{{ $message }}</div>@enderror
    @if ($wrongArea = \App\Support\AreaCheck::mismatch($c))
        <div class="alert bad" id="wrong-area"><b>Wrong utility area?</b> ZIP {{ $c->zip }} is in {{ $wrongArea->name }}, but this account is set to {{ $c->market?->name ?? 'no area' }}. Check the service address, plan and rates.</div>
    @endif
    @if ($c->anonymized_at)
        <div class="alert info"><b>Personal details removed</b> {{ $c->anonymized_at->format('n/j/Y') }}: closed over {{ config('corral.closed_cleanup.years') }} years. Bills and payments are kept.</div>
    @endif
    {{-- Account holder passed away: estate contact, where the final bill goes; marketing stops --}}
    @php $estate = $c->estate; @endphp
    <div class="panel {{ $estate ? 'hold-on' : '' }}" id="estate"><div class="panel-head"><h2>Account Holder Passed Away</h2>@if ($estate)@include('backend.partials.pill', ['text' => 'Estate account', 'tone' => 'warn'])@endif</div><div class="panel-body">
        @if ($estate)<p style="margin:0 0 8px">Estate contact <b>{{ $estate->contact_name }}</b>{{ $estate->relation ? ' ('.$estate->relation.')' : '' }}@if ($estate->passed_on) · passed away {{ $estate->passed_on->format('n/j/Y') }}@endif. Final bill and letters go to {{ $estate->mail_to }}. Marketing is off. Put the death certificate or letters in Files.</p>@endif
        <details @if ($errors->has('contact_name') || $errors->has('mail_to')) open @endif><summary>{{ $estate ? 'Change estate details' : 'Record that the account holder passed away' }}</summary>
        <form method="post" action="{{ route('corral.estates.save', $c) }}" class="estate-form">@csrf @method('PUT')
            <div class="field"><label for="es-name">Estate contact name</label><input id="es-name" name="contact_name" required maxlength="150" value="{{ old('contact_name', $estate?->contact_name) }}"></div>
            <div class="field"><label for="es-rel">Relation</label><input id="es-rel" name="relation" maxlength="60" placeholder="e.g. Spouse, Executor" value="{{ old('relation', $estate?->relation) }}"></div>
            <div class="field"><label for="es-phone">Phone</label><input id="es-phone" name="phone" type="tel" maxlength="30" value="{{ old('phone', $estate?->phone) }}"></div>
            <div class="field"><label for="es-email">Email</label><input id="es-email" name="email" type="email" maxlength="200" value="{{ old('email', $estate?->email) }}"></div>
            <div class="field"><label for="es-date">Date passed away</label><input id="es-date" name="passed_on" type="date" max="{{ today()->toDateString() }}" value="{{ old('passed_on', $estate?->passed_on?->toDateString()) }}"></div>
            <div class="field span-all"><label for="es-mail">Mail the final bill and letters to</label><input id="es-mail" name="mail_to" required maxlength="300" value="{{ old('mail_to', $estate?->mail_to) }}"></div>
            <div class="field span-all"><label for="es-note">Note</label><input id="es-note" name="note" maxlength="1000" value="{{ old('note', $estate?->note) }}"></div>
            <div><button class="btn sm">Save</button></div>
        </form>
        @error('contact_name')<div class="err">{{ $message }}</div>@enderror @error('mail_to')<div class="err">{{ $message }}</div>@enderror
        </details>
        @if ($estate && (auth()->user()->isLead() || auth()->user()->can('configure')))
            <form method="post" action="{{ route('corral.estates.destroy', $c) }}" style="margin-top:8px" data-confirm="Remove estate details?|Use this only if they were entered by mistake.|Remove">@csrf @method('DELETE')<button class="btn sm ghost">Remove (entered by mistake)</button></form>
        @endif
    </div></div>
    {{-- Records hold (Leads): keeps this account out of closed account cleanup --}}
    @if ($c->records_hold_at || auth()->user()->isLead())
        <div class="panel {{ $c->records_hold_at ? 'hold-on' : '' }}" id="records-hold"><div class="panel-head"><h2>Records Hold</h2>@if ($c->records_hold_at)@include('backend.partials.pill', ['text' => 'On hold', 'tone' => 'warn'])@endif</div><div class="panel-body">
            @if ($c->records_hold_at)
                <p style="margin:0 0 8px">Since {{ $c->records_hold_at->format('n/j/Y') }} by {{ \App\Models\User::find($c->records_hold_by)?->name ?? 'a former staff member' }}: {{ $c->records_hold_reason }}</p>
                @if (auth()->user()->isLead())<form method="post" action="{{ route('corral.customers.records-hold', $c) }}">@csrf<button class="btn sm ghost">Lift Hold</button></form>@endif
            @else
                <form method="post" action="{{ route('corral.customers.records-hold', $c) }}" class="filters">@csrf
                    <label for="hold-reason">Reason</label><input id="hold-reason" name="hold_reason" required maxlength="300" placeholder="e.g. PUC complaint, legal request">
                    <button class="btn sm">Place Hold</button></form>
                @error('hold_reason')<div class="err">{{ $message }}</div>@enderror
            @endif
        </div></div>
    @endif
    {{-- Caller check (config corral.caller_check): the caller matches enough details before changes are made --}}
    @if (in_array(auth()->user()->role?->name, config('corral.caller_check.roles'), true) || \App\Http\Controllers\Backend\Corral\PrivacyController::passedCheck(request(), $c))
        @php $cc = \App\Http\Controllers\Backend\Corral\PrivacyController::passedCheck(request(), $c); $ccChecks = config('corral.caller_check.checks'); @endphp
        <div class="panel caller-check {{ $cc ? 'ok' : '' }}" id="caller-check"><div class="panel-head"><h2>Caller Check</h2>@if ($cc)@include('backend.partials.pill', ['text' => 'Passed', 'tone' => 'ok'])@endif</div><div class="panel-body">
            @if ($cc)
                <p class="muted" style="margin:0"><b>{{ $cc->caller }}</b> matched {{ collect(json_decode($cc->checks))->map(fn ($k) => strtolower($ccChecks[$k] ?? $k))->implode(', ') }} at {{ \Illuminate\Support\Carbon::parse($cc->created_at)->setTimezone('America/Chicago')->format('g:i A') }}. Good until {{ \Illuminate\Support\Carbon::parse($cc->created_at)->addMinutes((int) config('corral.caller_check.minutes'))->setTimezone('America/Chicago')->format('g:i A') }}.</p>
            @else
                <form method="post" action="{{ route('corral.customers.caller-check', $c) }}" class="caller-form">@csrf
                    <div class="field"><label for="cc-caller">Who's calling?</label><select id="cc-caller" name="caller" required>
                        <option value="{{ $c->name }}">{{ $c->name }} (account holder)</option>
                        @foreach ($c->authorized_users ?? [] as $au)<option value="{{ $au['name'] }}">{{ $au['name'] }} (authorized user)</option>@endforeach
                    </select></div>
                    <fieldset class="field"><legend>The caller matched (at least {{ config('corral.caller_check.min') }})</legend>
                        <div class="check-list">@foreach ($ccChecks as $k => $l)<label><input type="checkbox" name="checks[]" value="{{ $k }}" @checked(in_array($k, old('checks', []), true))> {{ $l }}</label>@endforeach</div></fieldset>
                    <div class="field caller-go"><button class="btn cyan">Caller Checked</button></div>
                </form>
                @error('checks', 'caller')<div class="err">{{ $message }}</div>@enderror
            @endif
        </div></div>
    @endif
    @php $apFails = \App\Support\AutoPayFailures::streak($c); @endphp
    @if ($apFails->count() >= config('corral.autopay_failures'))
        <div class="alert bad"><b>AutoPay failing</b> The last {{ $apFails->count() }} AutoPay payments failed (latest {{ $apFails->first()->paid_on?->format('n/j/Y') }}).@if ($c->autopay_notice_payment_id) The customer was emailed and texted a link to pay.@endif</div>
    @endif
    @if ($crossSell)
        <div class="alert info"><b>Generic Protection</b> {{ config('brand.name') }} has partnered with AIG to help customers avoid costly home repairs: heating and cooling, electrical system and surge protection. Ask if they're interested.</div>
    @endif

    {{-- Closing checklist: once the account closes, what's left to do (Corral → Closing Accounts) --}}
    @if ($c->closed_on)
        @php $closing = \App\Support\ClosingChecklist::check($c); $cDone = collect($closing)->where('done', true)->count(); @endphp
        <div class="panel" id="closing"><div class="panel-head"><h2>Closing Checklist</h2>@include('backend.partials.pill', ['text' => $cDone.' of '.count($closing).' done', 'tone' => $cDone === count($closing) ? 'ok' : 'warn'])<span class="muted">closed {{ $c->closed_on->format('n/j/Y') }}</span></div>
            <div class="table-wrap"><table>
                <thead><tr><th>Item</th><th>Done</th><th>What We See</th><th></th></tr></thead>
                <tbody>@foreach ($closing as $key => $it)
                    @php $marked = isset(($c->closing_checks ?? [])[$key]); @endphp
                    <tr><td><b>{{ $it['label'] }}</b></td><td>@include('backend.partials.pill', ['text' => $it['done'] ? 'Done' : 'To do', 'tone' => $it['done'] ? 'ok' : 'warn'])</td><td>{{ $it['how'] }}</td>
                        <td class="nowrap">@if (! $it['done'] || $marked)<form method="post" action="{{ route('corral.customers.closing', $c) }}" class="inline">@csrf<input type="hidden" name="item" value="{{ $key }}">@if ($marked)<input type="hidden" name="undo" value="1"><button class="link-btn">[ undo ]</button>@else<button class="btn sm ghost">Mark Done</button>@endif</form>@endif</td></tr>
                @endforeach</tbody>
            </table></div>
        </div>
    @endif

    {{-- Flags · Balances · Actions --}}
    <div class="grid-3" id="actions">
        <div class="panel" id="flags"><div class="panel-head"><h2>Flags</h2><a class="btn sm ghost" href="{{ route('corral.customers.panel-log', [$c, 'flags']) }}">Log</a></div><div class="panel-body">
            <div class="mini-scroll">
            @forelse ($c->flags as $f)
                <div class="row-line"><span><b>{{ $f->flag }}</b><br><span class="help">{{ $f->created_at->format('Y-m-d H:i:s') }} · {{ $f->author ?? 'System' }}</span>
                    @if ($f->expires_on)<br>@include('backend.partials.pill', ['text' => ($f->expires_on->isPast() ? 'Expired ' : 'Certified until ').$f->expires_on->format('n/j/Y'), 'tone' => $f->expires_on->isPast() ? 'bad' : ($f->expires_on->lte(today()->addDays(config('corral.critical_care.remind_days'))) ? 'warn' : 'ok')])@endif</span>
                    <form method="post" action="{{ route('corral.flags.remove', $f) }}" class="inline">@csrf @method('delete')<button class="link-btn">[ remove ]</button></form></div>
            @empty <p class="muted">No flags.</p> @endforelse
            </div>
            <form method="post" action="{{ route('corral.customers.flags.add', $c) }}" class="form-row" style="margin-top:12px">@csrf
                <select name="flag" aria-label="Add flag" required data-show-for><option value="">-- New Flag --</option>@foreach (config('corral.flags') as $flag)<option value="{{ $flag }}">{{ $flag }}</option>@endforeach</select>
                <label data-for="{{ config('corral.critical_care.flag') }}" hidden class="help">Certified until <input type="date" name="expires_on"></label>
                <button class="btn sm">Add</button>
            </form>
            @error('expires_on')<div class="help" style="color:var(--red)">{{ $message }}</div>@enderror
        </div></div>

        <div class="panel" id="balances"><div class="panel-head"><h2>Balances</h2><form method="post" action="{{ route('corral.customers.text-pay-link', $c) }}" class="inline">@csrf<button class="btn sm ghost" title="Text a QuickPay link to {{ $c->phone }}">Text Pay Link</button></form><a class="btn sm ghost" href="{{ route('corral.customers.panel-log', [$c, 'balances']) }}">Log</a></div><div class="panel-body">
            @php $dueOn = $c->due_date ? \App\Models\Holiday::nextBusinessDay($c->due_date) : null; @endphp
            <dl class="kv"><dt>Current Balance</dt><dd><b>{{ $money($c->balance) }}</b></dd><dt>Due Date</dt><dd>{{ $dueOn?->format('n/j/Y') ?? '—' }}@if ($dueOn && ! $dueOn->isSameDay($c->due_date))<div class="help">Moved from {{ $c->due_date->format('D n/j') }} ({{ \App\Models\Holiday::whereDate('date', $c->due_date->toDateString())->value('name') ?? 'weekend' }})</div>@endif</dd>
                <dt>Due Day</dt><dd>{{ $c->bill_due_day ? \App\Support\BillingChoices::dayLabel($c->bill_due_day).' of each month' : 'Usual date' }} <a class="link-btn" href="{{ route('corral.customers.action', [$c, 'due-day']) }}">[ change ]</a><div class="help">Changes left this year: {{ \App\Support\DueDayLimit::left($c) }}</div>@if ($c->bill_due_day)<div class="help">Next: {{ \App\Support\BillingChoices::nextDue($c)?->format('D n/j/Y') }}@if ($moved = \App\Support\BillingChoices::movedNote($c)) · {{ $moved }}@endif</div>@endif</dd>
                @if ($c->low_income_certified_on)
                    @php $openDispute = \App\Models\BillDispute::where('customer_id', $c->id)->where('status', 'open')->latest('id')->first(); $lastExt = \App\Models\PaymentExtension::where('customer_id', $c->id)->latest('id')->first(); @endphp
                    @if ($openDispute)<dt>Bill Dispute</dt><dd><a href="{{ route('corral.disputes.show', $openDispute) }}">#{{ $openDispute->id }}</a> · ${{ number_format($openDispute->amount, 2) }} · due {{ $openDispute->due_by->format('n/j/Y') }}<div class="help">Past-due reminders paused</div></dd>@endif
                    @if ($c->prepaid)@php $pp = \App\Support\Prepaid::status($c); @endphp<dt>Prepaid</dt><dd>${{ number_format($pp['funds'], 2) }} in funds{{ $pp['days'] !== null ? ' · about '.$pp['days'].' days left' : '' }}</dd>@endif
                    @if ($lastExt)<dt>Extension</dt><dd>{{ $lastExt->created_at->format('n/j/Y') }}: due {{ $lastExt->from_date->format('n/j') }} → {{ $lastExt->to_date->format('n/j') }} ({{ $lastExt->source }})</dd>@endif
                    <dt>Low-Income</dt><dd>@if ($c->lowIncomeOn())@include('backend.partials.pill', ['text' => 'On until '.$c->low_income_expires_on->format('n/j/Y'), 'tone' => $c->low_income_expires_on->lte(today()->addDays(config('billing.low_income.remind_days'))) ? 'warn' : 'ok'])<div class="help">{{ \App\Support\LowIncome::label() }}</div>@else<span class="muted">Ended {{ $c->low_income_expires_on?->format('n/j/Y') }}</span>@endif</dd>
                @endif
                @foreach ($c->paymentPlans->whereIn('status', ['active', 'missed']) as $pp)
                    @php $ppNext = $pp->nextDue(); @endphp
                    <dt>{{ $pp->kind }}</dt><dd><a href="{{ route('corral.payment-plans.show', $pp) }}">#{{ $pp->id }}</a> ${{ number_format($pp->paid(), 2) }} of ${{ number_format((float) $pp->total, 2) }} paid
                        @if ($ppNext)<div @class(['help', 'bad-text' => $ppNext->missed_at])>{{ $ppNext->missed_at ? 'Missed' : 'Next' }}: ${{ number_format((float) $ppNext->amount, 2) }} due {{ $ppNext->due_on->format('n/j/Y') }}</div>@endif</dd>
                @endforeach
                @if ($pastDue = \App\Support\PastDue::bill($c))
                    <dt>Past Due</dt><dd><b class="bad-text">Bill {{ $pastDue->reference }} due {{ $pastDue->due_on->format('n/j/Y') }}</b>
                        <ol class="pd-steps">@foreach (\App\Support\PastDue::timeline($pastDue) as $st)
                            <li @class(['done' => $st['done'], 'off' => $st['kind'] === 'disconnect'])><span>{{ $st['date']->format('n/j') }}</span> {{ $st['label'] }}@if ($st['done'] && $st['kind'] !== 'due') <span class="muted">(done)</span>@endif</li>
                        @endforeach</ol></dd>
                @endif
                @if ($c->balanced_amount)<dt>Balanced Billing</dt><dd>{{ $money($c->balanced_amount) }} a month<div class="help">since {{ $c->balanced_since?->format('n/j/Y') }}</div></dd>@endif</dl>
            <div class="actions" style="margin:12px 0">
                <a class="btn sm" href="{{ route('corral.customers.action', [$c, 'make-payment']) }}">Make Payment</a>
                <a class="btn sm ghost" href="{{ route('corral.customers.action', [$c, 'add-bill-credit']) }}">Add Credit</a>
            </div>
            <div class="pending-split">
            @foreach (['credit' => 'Pending Credits', 'debit' => 'Pending Debits'] as $kind => $heading)
                <div><h3>{{ $heading }}</h3>
                @forelse ($pending->where('kind', $kind) as $e)
                    <div class="row-line"><span>{{ $money($e->amount) }} — {{ $e->description }}</span>
                        @if ($c->canDeleteLedger(auth()->user()))
                            <form method="post" action="{{ route('corral.ledger.delete', $e) }}" class="inline" data-confirm="Delete this pending {{ $kind }}?|{{ $money($e->amount) }} — {{ $e->description }}|Delete" style="flex:none">@csrf @method('delete')<button class="btn sm ghost">Delete</button></form>
                        @else
                            <form method="post" action="{{ route('corral.ledger.request-delete', $e) }}" class="inline" data-confirm="Ask a Lead to delete this pending {{ $kind }}?|{{ $money($e->amount) }} — {{ $e->description }}|Request" style="flex:none">@csrf<button class="btn sm ghost">Request Delete</button></form>
                        @endif
                    </div>
                @empty <p class="help">None</p> @endforelse
                </div>
            @endforeach
            </div>
        </div></div>

        @php $needsLead = $c->lockedActionsFor(auth()->user()); @endphp
        <div class="panel"><div class="panel-head"><h2>Actions</h2><a class="btn sm ghost" href="{{ route('corral.customers.panel-log', [$c, 'actions']) }}">Log</a></div><div class="panel-body" style="display:flex;flex-direction:column;gap:14px">
            @foreach (['status' => '-- Status --', 'service' => '-- Customer Service --'] as $group => $placeholder)
                <form method="get" class="form-row" data-action-form="{{ route('corral.customers.action', [$c, '__action__']) }}">
                    <select required aria-label="{{ $group === 'status' ? 'Status action' : 'Customer service action' }}"><option value="">{{ $placeholder }}</option>
                        @foreach (config('corral.actions.'.$group) as $key => $def)
                            @if (! isset($def[2]) || auth()->user()->hasPerm($def[2]))<option value="{{ $key }}" @if (in_array($key, $needsLead, true)) data-approval @endif>{{ $def[0] }}</option>@endif
                        @endforeach
                    </select>
                    <button class="btn sm" data-go>Go</button>
                </form>
            @endforeach
            @if ($needsLead)
                {{-- Changes a Lead approves on this account: the button says so as soon as one is picked --}}
                <script>document.querySelectorAll('form[data-action-form]').forEach(function (f) { var s = f.querySelector('select'), b = f.querySelector('[data-go]');
                    s.addEventListener('change', function () { var o = s.options[s.selectedIndex]; b.textContent = o && o.hasAttribute('data-approval') ? 'Request Lead Approval' : 'Go'; b.classList.toggle('cyan', !!(o && o.hasAttribute('data-approval'))); }); });</script>
            @endif
            @php $waiting = \App\Models\LeadApproval::pending()->where('customer_id', $c->id)->latest('id')->get(); @endphp
            @if ($waiting->isNotEmpty())
                <div><h3>Waiting for a Lead</h3>
                    @foreach ($waiting as $w)<div class="row-line"><span><a href="{{ route('corral.approvals.show', $w) }}"><b>#{{ $w->id }}</b></a> {{ $w->label() }}@if ($w->details())<br><span class="help">{{ $w->details() }}</span>@endif</span></div>@endforeach
                </div>
            @endif
            <div><h3>Last 10</h3>
                <div class="mini-scroll">
                @forelse (\App\Http\Controllers\Backend\Corral\PanelLogController::actionNotes($c)->limit(10)->get() as $n)
                    <div class="row-line"><span><b>{{ $n->action }}</b><br><span class="help">{{ $n->created_at->format('n/j/Y g:i A') }} · {{ $n->author ?? 'System' }}</span></span></div>
                @empty <p class="help">No actions run yet.</p> @endforelse
                </div></div>
        </div></div>
    </div>

    {{-- General Information --}}
    <div class="grid-2" id="general">
        <div class="panel" id="account-info"><div class="panel-head"><h2>Contact Information</h2><a class="btn sm ghost" href="{{ route('corral.customers.contact-log', $c) }}">Contact Log</a></div><div class="panel-body">
            <dl class="kv">
                <dt>IP</dt><dd class="mono">{{ $c->ip ?? '—' }}</dd>
                <dt>IP Location</dt><dd>{{ $c->ip_location ?? '—' }}</dd>
                <dt>First Name</dt><dd>{{ $c->first_name }}</dd>
                <dt>Last Name</dt><dd>{{ $c->last_name }}</dd>
                <dt>Email</dt><dd>{{ $c->email }}@if ($c->email_bounced_at) @include('backend.partials.pill', ['text' => 'Bouncing since '.$c->email_bounced_at->format('n/j'), 'tone' => 'bad'])@endif</dd>
                <dt>Phone</dt><dd>@include('backend.partials.phone-actions', ['phone' => $c->phone, 'c' => $c])
                    @if ($c->phone_bad_at)<div class="help">@include('backend.partials.pill', ['text' => 'Not working: '.$c->phone_bad_reason, 'tone' => 'bad']) since {{ $c->phone_bad_at->format('n/j') }} · My Account is asking for a new number</div>@endif
                    @if ($c->phone && \App\Models\DoNotCall::has($c->phone))
                        @php $dnc = \App\Models\DoNotCall::where('phone', \App\Models\DoNotCall::digits($c->phone))->first(); @endphp
                        <div class="help">@include('backend.partials.pill', ['text' => 'Do not call', 'tone' => 'bad']) {{ $dnc?->reason }}
                            <form method="post" action="{{ route('corral.dnc.destroy', $dnc) }}" class="inline" data-confirm="Take {{ $c->phone }} off Do Not Call?|Staff will see the call button for this number again.|Take Off">@csrf @method('delete')<button class="link-btn">[ take off ]</button></form></div>
                    @elseif ($c->phone)
                        <form method="post" action="{{ route('corral.dnc.store') }}" class="inline" data-confirm="Add {{ $c->phone }} to Do Not Call?|The call button is hidden for this number and call backs can't be booked to it. Texts and emails still go out.|Add">@csrf<input type="hidden" name="phone" value="{{ $c->phone }}"><input type="hidden" name="customer_id" value="{{ $c->id }}"><input type="hidden" name="reason" value="Customer asked"><button class="link-btn">[ do not call ]</button></form>
                    @endif</dd>
                <dt>Phone type</dt><dd>{{ $c->phone_type ?? '—' }}</dd>
                <dt>Texts</dt><dd>{{ \App\Support\TextHours::windowLabel($c) }} their time{{ $c->text_start_hour === null ? ' (usual)' : '' }} <a href="{{ route('corral.customers.action', [$c, 'text-hours']) }}">[ change ]</a></dd>
                <dt>TEC Score</dt><dd>{{ $c->tec_score ?? '—' }}</dd>
                <dt>Status Info</dt><dd>{{ $c->status_info ?? '—' }}</dd>
                <dt>Language</dt><dd>{{ $c->language }} <a href="{{ route('corral.customers.action', [$c, 'language']) }}">[ change ]</a></dd>
                <dt>Credit Check</dt><dd>{{ \App\Support\CreditCheck::label($c->credit_check) }}@if ($c->credit_checked_at)<div class="help">{{ $c->credit_checked_at->format('n/j/Y g:i A') }} · SSN used once, not kept</div>@endif</dd>
                @php $contactChanges = \App\Support\CustomerTimeline::contactChanges($c); @endphp
                <dt>Contact Changes</dt><dd>@if ($contactChanges->isEmpty())<span class="muted">(none)</span>@else
                    @foreach ($contactChanges->take(3) as $ch)<div>{{ $ch['label'] }}: {{ Str::limit($ch['old'] ?: '(blank)', 30) }} → <b>{{ Str::limit($ch['new'] ?: '(blank)', 30) }}</b><div class="help">{{ $ch['at']->format('n/j/Y g:i A') }} · {{ $ch['who'] }}</div></div>@endforeach
                    <a href="{{ route('corral.customers.timeline', [$c, 'type' => 'change']) }}">[ all {{ $contactChanges->count() }} ]</a>@endif</dd>
                <dt>Username</dt><dd>{{ $c->username ?? '—' }} <a href="{{ route('corral.customers.action', [$c, 'reset-login']) }}">[ reset ]</a>
                    @if ($c->login_locked_at)<div class="help"><span class="pill bad">Locked</span> after {{ $c->failed_logins }} wrong passwords, {{ $c->login_locked_at->format('n/j/Y g:i A') }}</div>
                        <form method="post" action="{{ route('corral.customers.unlock-login', $c) }}" class="inline">@csrf<button class="btn sm">Unlock Login</button></form>@endif</dd>
                <dt>Preferred Name</dt><dd><form method="post" action="{{ route('corral.customers.preferred-name', $c) }}" class="form-row">@csrf @method('patch')<input name="preferred_name" maxlength="60" value="{{ $c->preferred_name }}" aria-label="Preferred name" placeholder="What they like to be called"><button class="btn sm ghost">Save</button></form></dd>
                <dt>Linked Accounts</dt><dd>{{ collect($c->linked_accounts)->implode(', ') ?: '(none)' }}@if ($c->properties()->count() > 1) · <a href="{{ route('corral.customers.statement', $c) }}" target="_blank" rel="noopener">Combined statement</a>@endif</dd>
                <dt>Authorized Users</dt><dd>
                    @forelse ($c->authorized_users ?? [] as $u){{ $u['name'] }}@if (! empty($u['relationship'])) <span class="muted">({{ $u['relationship'] }})</span>@endif · {{ $u['phone'] }}<br>@empty <span class="muted">(none)</span> @endforelse
                    <a href="{{ route('corral.customers.action', [$c, 'add-authorized-user']) }}">[ add ]</a></dd>
            </dl>
        </div></div>

        <div class="panel" id="products"><div class="panel-head"><h2>Products</h2><a class="btn sm ghost" href="{{ route('corral.customers.log', [$c, 'products']) }}">Product Log</a></div><div class="panel-body">
            @forelse ($c->products as $p)
                <div class="row-line"><span><b>{{ $p->product }}</b> <span class="help">added {{ $p->created_at->format('n/j/Y') }}</span>
                        @if ($p->data)<br><span class="help">{{ collect($p->data)->map(fn ($v, $k) => str_replace('_', ' ', $k).': '.$v)->implode(' · ') }}</span>@endif</span>
                    <form method="post" action="{{ route('corral.products.remove', $p) }}" class="inline" data-confirm="Remove {{ $p->product }}?|It will no longer be on this account.|Remove">@csrf @method('delete')<button class="link-btn">[ remove ]</button></form></div>
            @empty <p class="muted">No products.</p> @endforelse
            <form method="post" action="{{ route('corral.customers.products.add', $c) }}" class="form-row" style="margin-top:12px">@csrf
                <select name="product" required aria-label="Add product"><option value="">-- Add Product --</option>
                    @foreach (array_keys(config('corral.products')) as $name)@unless ($c->products->contains('product', $name))<option>{{ $name }}</option>@endunless @endforeach
                </select><button class="btn sm">Add</button>
            </form>
        </div></div>

    </div>

    {{-- Service address · Billing address · Stars --}}
    <div class="grid-3" id="address">
        <div class="panel"><div class="panel-head"><h2>Service Address</h2></div><div class="panel-body">
            <dl class="kv">
                <dt>Street</dt><dd>{{ $c->address }}</dd><dt>Unit</dt><dd>{{ $c->unit ?? '—' }}</dd>
                <dt>City</dt><dd>{{ $c->city }}, TX {{ $c->zip }}</dd><dt>Utility</dt><dd>{{ $c->market?->description }}</dd>
                <dt>ESIID</dt><dd class="mono">{{ $c->esiid ?? '—' }}</dd><dt>Meter Number</dt><dd class="mono">{{ $c->meter_number ?? '—' }}</dd>
                <dt>Load Profile</dt><dd class="mono">{{ $c->load_profile ?? '—' }}</dd><dt>Load Zone</dt><dd>{{ $c->load_zone ?? '—' }}</dd>
                <dt>Customer Type</dt><dd>{{ $c->type === 'Residential' ? 'R' : 'C' }}</dd><dt>Meter Type</dt><dd>{{ $c->meter_type ?? '—' }}</dd>
            </dl>
            <div class="actions" style="margin-top:12px"><a class="btn sm ghost" href="{{ route('corral.customers.action', [$c, 'transfer-service']) }}">Transfer Service</a><a class="btn sm ghost" href="{{ route('corral.customers.action', [$c, 'move-out']) }}">Move Out</a></div>
        </div></div>
        <div class="panel"><div class="panel-head"><h2>Billing Address</h2></div><div class="panel-body">
            <dl class="kv"><dt>Street</dt><dd>{{ $c->billing_street ?? $c->address }}</dd><dt>Unit</dt><dd>{{ $c->billing_unit ?? '—' }}</dd>
                <dt>City</dt><dd>{{ $c->billing_city ?? $c->city }}, {{ $c->billing_state ?? 'TX' }} {{ $c->billing_zip ?? $c->zip }}</dd></dl>
        </div></div>
        <div class="panel" id="stars"><div class="panel-head"><h2>Current Stars</h2><b style="font-size:1.4rem">{{ number_format($c->stars) }}</b></div><div class="panel-body">
            <div class="actions" style="margin-bottom:12px">
                <form method="post" action="{{ route('corral.customers.stars.recalculate', $c) }}" class="inline">@csrf<button class="btn sm ghost">Recalculate</button></form>
                <a class="btn sm" href="{{ route('corral.customers.stars', $c) }}">Spend Stars</a>
            </div>
            @php $referrer = $c->referred_by ? \App\Models\Customer::where('referral_code', $c->referred_by)->first() : null; $friends = $c->referral_code ? \App\Models\Customer::where('referred_by', $c->referral_code)->count() : 0; @endphp
            <dl class="kv" style="margin-bottom:12px"><dt>Referral Code</dt><dd class="mono">{{ $c->referral_code ?? '—' }}</dd>
                <dt>Referred By</dt><dd>@if ($referrer)@include('backend.partials.account-link', ['c' => $referrer]) {{ $referrer->name }}@elseif ($c->referred_by)<span class="mono">{{ $c->referred_by }}</span>@else — @endif</dd>
                <dt>Friends Referred</dt><dd>{{ $friends }}</dd></dl>
            <h3>Rewards History</h3>
            <div class="table-wrap"><table><thead><tr><th>ID</th><th>Date</th><th>Reward</th><th class="num">Stars</th><th class="num">Net</th></tr></thead><tbody>
                @forelse ($rewards->take(12) as $r)
                    @php $u = \App\Support\Records::url('star_entry', $r['id']); @endphp<tr class="click" data-href="{{ $u }}"><td class="nowrap"><a href="{{ $u }}"><b>#{{ $r['id'] }}</b></a></td><td>{{ $r['date']->format('n/j/Y') }}</td><td>{{ $r['reason'] }}</td><td class="num">{{ $r['stars'] >= 0 ? '+' : '' }}{{ rtrim(rtrim(number_format($r['stars'], 1), '0'), '.') }}</td><td class="num">{{ number_format($r['net'], 1) }}</td></tr>
                @empty <tr><td colspan="5" class="empty">No stars yet.</td></tr> @endforelse
            </tbody></table></div>
        </div></div>
    </div>

    {{-- Status · Plan · Marketing details --}}
    <div class="grid-3" id="details">
        <div class="panel"><div class="panel-head"><h2>Status Details</h2></div><div class="panel-body">
            <dl class="kv">
                <dt>Internal ID</dt><dd class="mono">{{ $c->ticket }}</dd><dt>Confirmation #</dt><dd class="mono">{{ $c->account }}</dd>
                <dt>Internal Status</dt><dd>{{ $c->status }}</dd><dt>Status Info</dt><dd>{{ $c->status_info ?? '—' }}</dd>
                <dt>Order Date</dt><dd>{{ $c->created_at->format('n/j/Y g:i A') }}</dd><dt>Move/Switch</dt><dd>{{ $c->move_switch }}</dd>
                <dt>Requested Start</dt><dd>{{ $c->requested_start?->format('n/j/Y') ?? '—' }}</dd><dt>Actual Start</dt><dd>{{ $c->actual_start?->format('n/j/Y') ?? '—' }}</dd>
                @if ($c->exception)<dt>Exception</dt><dd>@include('backend.partials.pill', ['text' => $c->exception, 'tone' => 'bad'])</dd>@endif
            </dl>
            <form method="post" action="{{ route('corral.customers.status', $c) }}" class="form-row" style="margin-top:12px">@csrf @method('patch')
                <select name="status" aria-label="Status">@foreach (array_keys(config('admin.customer_statuses')) as $s)<option @selected($s === $c->status)>{{ $s }}</option>@endforeach</select>
                <button class="btn sm">Update</button>
            </form>
        </div></div>
        @php $term = $c->planTerms->firstWhere('status', 'current') ?? $c->planTerms->first(); @endphp
        <div class="panel"><div class="panel-head"><h2>Plan Details</h2></div><div class="panel-body">
            <dl class="kv">
                <dt>Plan Order Date</dt><dd>{{ $term?->ordered_at->format('n/j/Y g:i A') ?? '—' }}</dd>
                <dt>Plan Name</dt><dd>{{ $c->plan?->name ?? '—' }}</dd>
                <dt>Rate ID</dt><dd class="mono">{{ $c->rate_class ?? '—' }}</dd>
                <dt>Rate</dt><dd>{{ $term ? number_format($term->rate_2000, 5).'¢ @ 2000 kwh' : '—' }}</dd>
                <dt>Term</dt><dd>{{ $c->plan ? ($c->plan->term === 1 ? 'month-to-month' : $c->plan->term.' months') : '—' }}</dd>
                <dt>ETF</dt><dd>{{ $c->plan ? ($c->plan->etfAmount() ? '$'.number_format($c->plan->etfAmount(), 2) : 'none') : '—' }}</dd>
            </dl>
            <div class="actions" style="margin-top:12px"><a class="btn sm" href="{{ route('corral.orders.create', ['renew' => $c->account]) }}">Renew / Change Plan</a></div>
        </div></div>
        <div class="panel"><div class="panel-head"><h2>Marketing Details</h2></div><div class="panel-body">
            <form method="post" action="{{ route('corral.customers.marketing', $c) }}">@csrf @method('patch')
                <div class="form-grid" style="grid-template-columns:110px 1fr">
                    <label for="channel">Channel</label><input id="channel" name="channel" value="{{ $c->channel }}">
                    <label for="msid">MSID</label><input id="msid" name="msid" value="{{ $c->msid }}">
                    <label for="promo">Promo Code</label><input id="promo" name="promo_code" value="{{ $c->promo_code }}">
                </div>
                <button class="btn sm" style="margin-top:10px">Save</button>
            </form>
        </div></div>
    </div>

    {{-- Files --}}
    <div class="panel" id="files"><div class="panel-head"><h2>Files</h2><span class="muted">{{ $c->files->count() }}</span></div><div class="panel-body">
        <form method="post" action="{{ route('corral.customers.files.upload', $c) }}" enctype="multipart/form-data" class="form-row" style="margin-bottom:12px">@csrf
            <input type="file" name="file" required aria-label="File to upload"><input name="image_description" maxlength="300" placeholder="Picture description (for photos)" aria-label="Picture description"><button class="btn sm">Upload</button><span class="help">PDF, image, text or Word, up to 10 MB.</span>
        </form>
        <div class="table-wrap"><table data-page="10"><tbody>@foreach ($c->files->sortByDesc('created_at') as $f)
            <tr class="click" data-href="{{ route('corral.files.show', $f) }}"><td style="width:18ch">{{ $f->created_at->format('n/j/Y g:i A') }}</td>
                <td><a href="{{ route('corral.files.show', $f) }}">{{ $f->name }}</a></td>
                <td class="muted">{{ strtoupper($f->kind) }}@if ($f->uploaded_by)<div class="help">From {{ $f->uploaded_by === 'Customer' ? 'the customer (My Account)' : $f->uploaded_by }}{{ $f->upload_type ? ': '.$f->upload_type : '' }}</div>@endif</td></tr>
        @endforeach</tbody></table></div>
    </div></div>

    {{-- Notes (2/3: add a note and the notes table) and All Notes (1/3: every note in full) --}}
    <div class="grid-2-1" id="notes-row">
    <div class="panel" id="notes"><div class="panel-head"><h2>Notes ({{ $c->notes->count() }})</h2></div><div class="panel-body">
        <form method="post" action="{{ route('corral.customers.notes', $c) }}" style="display:flex;flex-direction:column;gap:10px;margin-bottom:16px">@csrf
            <div class="form-row">
                <select name="category" aria-label="Category" data-note-category><option value="">-- Category --</option>@foreach (array_keys(config('corral.note_categories')) as $cat)<option>{{ $cat }}</option>@endforeach</select>
                <select name="action" aria-label="Action" data-note-action><option value="">-- Action --</option>
                    @foreach (config('corral.note_categories') as $cat => $acts)<optgroup label="{{ $cat }}">@foreach ($acts as $a)<option>{{ $a }}</option>@endforeach</optgroup>@endforeach
                </select>
                <select name="priority" aria-label="Priority"><option value="">-- Priority --</option>@foreach (config('corral.priorities') as $p)<option>{{ $p }}</option>@endforeach</select>
            </div>
            @php $savedNotes = \App\Models\NoteTemplate::availableTo(auth()->user())->orderBy('name')->get(['id', 'name']); @endphp
            @if ($savedNotes->isNotEmpty())
                <select aria-label="Use a saved note" data-saved-note>@foreach ($savedNotes as $sn)@if ($loop->first)<option value="">-- Use a saved note --</option>@endif<option value="{{ route('corral.saved-notes.fill', [$sn->id, $c]) }}">{{ $sn->name }}</option>@endforeach</select>
            @endif
            <textarea name="body" required placeholder="New note (type @ and a coworker's name to tell them)" aria-label="New note" style="min-height:70px"></textarea>
            <div><button class="btn">Add Note</button></div>
        </form>
    </div>
        <div class="table-wrap"><table data-page="10">
            <thead><tr><th>ID</th><th>Date</th><th>By</th><th>Category / Action</th><th>Priority</th><th>Note</th></tr></thead>
            <tbody>@forelse ($c->notes as $n)
                @php $u = route('corral.items.show', ['id' => $n->id, 'model' => 'ItemNote_model']); @endphp<tr class="click" data-href="{{ $u }}"><td class="nowrap"><a href="{{ $u }}"><b>#{{ $n->id }}</b></a></td><td class="nowrap">{{ $n->created_at->format('n/j/Y g:i A') }}</td><td>{{ $n->author ?? 'System' }}</td>
                    <td>{{ $n->category ?? '—' }}@if ($n->action)<div class="help">{{ $n->action }}</div>@endif</td>
                    <td>@if ($n->priority)@include('backend.partials.pill', ['text' => $n->priority, 'tone' => ['High' => 'bad', 'Medium' => 'warn'][$n->priority] ?? ''])@else — @endif</td>
                    <td class="wrap" style="min-width:180px">{{ $n->body }}</td></tr>
            @empty <tr><td colspan="6" class="empty">No notes yet.</td></tr> @endforelse</tbody>
        </table></div>
    </div>
    <div class="panel" id="all-notes"><div class="panel-head"><h2>All Notes</h2><span class="muted">{{ $c->notes->count() }}</span></div>
        <div class="note-feed">@forelse ($c->notes->sortByDesc('created_at') as $n)
            @php $u = route('corral.items.show', ['id' => $n->id, 'model' => 'ItemNote_model']); @endphp
            <article><div class="note-meta"><a href="{{ $u }}"><b>#{{ $n->id }}</b></a><span>{{ $n->created_at->format('n/j/Y g:i A') }}</span><span>{{ $n->author ?? 'System' }}</span>@if ($n->category)<span>{{ $n->category }}@if ($n->action) · {{ $n->action }}@endif</span>@endif
                @if ($n->priority)@include('backend.partials.pill', ['text' => $n->priority, 'tone' => ['High' => 'bad', 'Medium' => 'warn'][$n->priority] ?? ''])@endif
                <form method="post" action="{{ route('corral.notes.pin', $n) }}" class="inline">@csrf<button class="link-btn">[ {{ $n->pinned_at ? 'unpin' : 'pin' }} ]</button></form></div>
                <p>{{ $n->body }}</p></article>
        @empty <p class="muted" style="padding:16px">No notes yet.</p> @endforelse</div>
    </div>
    </div>

    {{-- Contact attempts: each try to reach the customer and how it went; warns past the daily limit --}}
    @php $attempts = \App\Models\ContactAttempt::with('user')->where('customer_id', $c->id)->latest('created_at')->latest('id')->get(); $triesToday = \App\Models\ContactAttempt::today($c); $attemptCfg = config('corral.contact_attempts'); @endphp
    <div class="panel" id="attempts"><div class="panel-head"><h2>Contact Attempts</h2><span class="muted">{{ $triesToday }} today · limit {{ $attemptCfg['daily_limit'] }} a day</span></div>
        <div class="panel-body">
            @if ($triesToday >= $attemptCfg['daily_limit'])<div class="alert warn">This customer has been tried {{ $triesToday }} {{ Str::plural('time', $triesToday) }} today, counting outbound calls.</div>@endif
            <form method="post" action="{{ route('corral.customers.attempts', $c) }}" class="attempt-form">@csrf
                <div class="field"><label for="at-method">Method</label><select id="at-method" name="method" data-attempt-method required>@foreach (array_keys($attemptCfg['outcomes']) as $m)<option value="{{ $m }}" @selected(old('method') === $m)>{{ ucfirst($m) }}</option>@endforeach</select></div>
                <div class="field"><label for="at-outcome">How It Went</label><select id="at-outcome" name="outcome" data-attempt-outcome required>
                    @foreach ($attemptCfg['outcomes'] as $m => $outs)<optgroup label="{{ ucfirst($m) }}" data-method="{{ $m }}">@foreach ($outs as $o)<option @selected(old('outcome') === $o && old('method') === $m)>{{ $o }}</option>@endforeach</optgroup>@endforeach</select></div>
                <div class="field"><label for="at-note">Note (optional)</label><input id="at-note" name="note" maxlength="300" value="{{ old('note') }}"></div>
                @if ($triesToday >= $attemptCfg['daily_limit'])<label class="check"><input type="checkbox" name="over_limit" value="1"> Log it anyway</label>@endif
                <div><button class="btn">Log Attempt</button></div>
            </form>
            @error('over_limit')<div class="alert bad">{{ $message }}</div>@enderror
            @error('outcome')<div class="alert bad">{{ $message }}</div>@enderror
        </div>
        <div class="table-wrap"><table data-page="10">
            <thead><tr><th>Attempt #</th><th>Date</th><th>Method</th><th>How It Went</th><th>By</th><th>Note</th></tr></thead>
            <tbody>@forelse ($attempts as $a)<tr><td class="nowrap"><b>#{{ $a->id }}</b></td><td class="nowrap">{{ $a->created_at->setTimezone('America/Chicago')->format('n/j/Y g:i A') }}</td><td>{{ ucfirst($a->method) }}</td><td>{{ $a->outcome }}</td><td>{{ $a->user?->name ?? '—' }}</td><td class="wrap">{{ $a->note }}</td></tr>
            @empty <tr><td colspan="6" class="empty">No contact attempts logged.</td></tr> @endforelse</tbody>
        </table></div>
    </div>

    {{-- Phone calls and text messages with this customer --}}
    <div class="grid-2" id="calls" style="align-items:start">
        <div class="panel"><div class="panel-head"><h2>Phone Calls ({{ $calls->count() }})</h2><span class="actions"><a class="btn sm ghost" href="{{ route('corral.calls', ['account' => $c->account]) }}">All Calls</a><a class="btn sm cyan" href="{{ route('corral.contacts.create', ['account' => $c->account]) }}">New Contact</a></span></div>
            <div class="table-wrap"><table data-page="10">
                <thead><tr><th>ID</th><th>Called</th><th>Issue</th><th class="num">Duration</th><th>Answered By</th><th>Resolution</th></tr></thead>
                <tbody>@forelse ($calls as $p)
                    <tr class="click" data-href="{{ route('corral.calls.transcript', $p) }}"><td class="nowrap"><a href="{{ route('corral.calls.transcript', $p) }}"><b>#{{ $p->id }}</b></a></td><td class="nowrap">{{ $p->started_at->format('n/j/Y g:i A') }}<br><span class="help">{{ ucfirst($p->direction) }}</span></td><td>{{ $p->disposition ?? '—' }}</td>
                        <td class="num">{{ intdiv($p->duration_sec, 60) }}:{{ str_pad((string) ($p->duration_sec % 60), 2, '0', STR_PAD_LEFT) }}</td>
                        <td>{{ $p->user?->name ?? '—' }}@if ($p->agent_id)<br><span class="help mono">{{ $p->agent_id }}</span>@endif</td>
                        <td>@include('backend.partials.resolution-pill', ['value' => $p->resolution])</td></tr>
                @empty <tr><td colspan="6" class="empty">No calls yet.</td></tr> @endforelse</tbody>
            </table></div>
        </div>
        <div class="panel"><div class="panel-head"><h2>Texts ({{ $texts->count() }})</h2><span class="actions"><a class="btn sm ghost" href="{{ route('corral.sms', ['account' => $c->account]) }}">All Texts</a>@if ($c->phone)<a class="btn sm cyan" href="{{ route('corral.sms.create', ['account' => $c->account]) }}">Send a Text</a>@endif</span></div>
            <div class="table-wrap"><table data-page="10">
                <thead><tr><th>ID</th><th>Sent</th><th>Direction</th><th>Message</th><th>Resolution</th></tr></thead>
                <tbody>@forelse ($texts as $m)
                    <tr class="click" data-href="{{ route('corral.sms.show', $m) }}"><td class="nowrap"><a href="{{ route('corral.sms.show', $m) }}"><b>#{{ $m->id }}</b></a></td><td class="nowrap">{{ $m->created_at->format('n/j/Y g:i A') }}</td><td>{{ $m->direction === 'in' ? 'From customer' : 'To customer' }}</td><td class="wrap">{{ $m->body }}</td><td>@include('backend.partials.resolution-pill', ['value' => $m->resolution])</td></tr>
                @empty <tr><td colspan="5" class="empty">No texts yet.</td></tr> @endforelse</tbody>
            </table></div>
        </div>
    </div>

    {{-- Bills & Payments --}}
    <div id="bills" style="display:flex;flex-direction:column;gap:20px">
        <div class="grid-2">
            <div class="panel"><div class="panel-head"><h2>Billing Summary</h2></div><div class="table-wrap"><table data-page="10">
                <thead><tr><th>ID</th><th>Date</th><th class="num">Billed</th><th class="num">Paid</th><th>Notes</th></tr></thead>
                <tbody>@forelse ($summary as $s)@php $u = \App\Support\Records::url($s['type'], $s['id']); @endphp<tr class="click" data-href="{{ $u }}"><td class="nowrap"><a href="{{ $u }}"><b>#{{ $s['id'] }}</b></a><div class="help">{{ $s['type'] === 'bill' ? 'Bill' : 'Payment' }}</div></td><td>{{ $s['date']->format('n/j/Y') }}</td><td class="num">{{ $s['billed'] !== null ? $money($s['billed']) : '-' }}</td><td class="num">{{ $s['paid'] !== null ? $money($s['paid']) : '-' }}</td><td class="mono">{{ $s['note'] }}</td></tr>
                @empty <tr><td colspan="5" class="empty">No billing yet{{ $c->bills->isEmpty() ? ': service hasn\'t started, the first bill comes about 30 days after the switch' : '' }}.</td></tr> @endforelse</tbody>
            </table></div></div>
            <div class="panel"><div class="panel-head"><h2>Usage History</h2><span class="muted">kWh</span></div><div class="table-wrap"><table>
                <thead><tr><th>Year</th>@foreach (range(1, 12) as $m)<th class="num">{{ date('M', mktime(0, 0, 0, $m, 1)) }}</th>@endforeach</tr></thead>
                <tbody>@forelse ($usage as $year => $months)<tr><td><b>{{ $year }}</b></td>@foreach (range(1, 12) as $m)<td class="num">{{ isset($months[$m]) ? number_format($months[$m]) : '-' }}</td>@endforeach</tr>
                @empty <tr><td colspan="13" class="empty">No usage yet{{ $c->bills->isEmpty() ? ': usage shows after the first bill' : '' }}.</td></tr> @endforelse</tbody>
            </table></div></div>
        </div>

        <div class="panel"><div class="panel-head"><h2>Bill Details</h2></div><div class="table-wrap"><table data-page="10">
            <thead><tr><th>Item</th><th>Type</th><th>Period</th><th class="num">Usage</th><th>Invoice Date</th><th>Due Date</th><th>Paid Date</th><th class="num">Amount Billed</th><th class="num">Amount Paid</th><th class="num">Balance</th><th>Invoice</th><th>Ontime</th><th>Delivery</th></tr></thead>
            @php $billEmails = \App\Models\ContactLog::whereIn('bill_id', $c->bills->pluck('id'))->where('channel', 'Email')->where('template', \App\Support\BillDelivery::TEMPLATE)->orderByDesc('id')->get()->groupBy('bill_id'); @endphp
            <tbody>@forelse ($c->bills as $b)
                @php $bw = route('corral.customers.bill-why', [$c, $b]); @endphp
                <tr class="click" data-href="{{ $bw }}"><td class="mono"><a href="{{ $bw }}"><b>{{ $b->reference }}</b></a><div class="help">why it changed</div></td><td>{{ $b->bill_type }}</td><td>{{ $b->period_start?->format('n/j/Y') }} - {{ $b->period_end?->format('n/j/Y') }}</td><td class="num">{{ number_format($b->kwh) }}</td>
                    <td>{{ $b->billed_on->format('n/j/Y') }}</td><td>{{ $b->due_on?->format('n/j/Y') }}</td><td>{{ $b->paid_on?->format('n/j/Y') ?? '—' }}</td>
                    <td class="num">{{ $money($b->amount) }}</td><td class="num">{{ $money($b->amount_paid) }}</td><td class="num">{{ $money($b->balance_after) }}</td><td class="mono">{{ $b->invoice }}</td><td>{{ $b->ontime ? 'Yes' : 'No' }}</td>
                    @php $sent = $billEmails->get($b->id, collect()); [$dLabel, $dTone] = \App\Support\BillDelivery::status($b, $sent->first()); @endphp
                    <td class="nowrap">@include('backend.partials.pill', ['text' => $dLabel, 'tone' => $dTone])@if ($sent->count() > 1)<div class="help">sent {{ $sent->count() }} times</div>@endif
                        <form method="post" action="{{ route('corral.customers.bill-resend', [$c, $b]) }}" style="margin-top:4px">@csrf<button class="link-btn" title="Send the Bill Ready email again to {{ $c->email }}">Resend</button></form></td></tr>
            @empty <tr><td colspan="13" class="empty">No bills yet{{ $c->bills->isEmpty() ? ': service hasn\'t started' : '' }}.</td></tr> @endforelse</tbody>
        </table></div></div>

        {{-- Charges and fees in the last year, each with what to tell the customer (Corral → Fee Answers) --}}
        @php $feeAnswers = \App\Models\FeeAnswer::all(); $fees = \App\Models\LedgerEntry::where('customer_id', $c->id)->where('kind', 'debit')->where('created_at', '>=', now()->subYear())->latest('id')->get(); @endphp
        @if ($fees->isNotEmpty())
        <div class="panel" id="fees"><div class="panel-head"><h2>Charges and Fees</h2><a class="muted" href="{{ route('corral.fee-answers') }}">Fee Answers</a></div><div class="table-wrap"><table data-page="10">
            <thead><tr><th>Charge #</th><th>Date</th><th>Charge</th><th class="num">Amount</th><th>What to Tell the Customer</th></tr></thead>
            <tbody>@foreach ($fees as $f)
                @php $ans = \App\Models\FeeAnswer::match((string) $f->description, $feeAnswers); @endphp
                <tr><td class="nowrap"><b>#{{ $f->id }}</b></td><td class="nowrap">{{ $f->created_at->format('n/j/Y') }}</td><td>{{ $f->description }}</td><td class="num">${{ number_format(abs((float) $f->amount), 2) }}</td>
                    <td class="wrap">@if ($ans)<span class="fee-answer" id="fa-{{ $f->id }}">{{ $ans->answerFor($f) }}</span> <button type="button" class="link-btn" data-copy="fa-{{ $f->id }}">Copy</button>
                        @else<a href="{{ route('corral.fee-answers', ['fee' => $f->description]) }}#answer-form">No answer yet: write one</a>@endif</td></tr>
            @endforeach</tbody>
        </table></div></div>
        @endif

        <div class="panel" id="payments"><div class="panel-head"><h2>Payment Details</h2>
            <span class="actions"><a class="btn sm ghost" href="{{ request()->fullUrlWithQuery(['all_payments' => $showAllPayments ? null : 1]) }}#payments">{{ $showAllPayments ? 'Hide invalid transactions' : 'Show all transactions' }}</a>
                <a class="btn sm ghost" href="{{ route('corral.customers.action', [$c, 'transfer-payments']) }}">Transfer Payments</a></span></div>
            <div class="table-wrap"><table data-page="10">
                <thead><tr><th>Item</th><th>Date</th><th>Time</th><th>Source</th><th>Account</th><th>Type</th><th>Status</th><th class="num">Amount</th><th>Confirmation #</th></tr></thead>
                <tbody>@forelse ($payments as $p)
                    <tr><td class="mono">{{ $p->reference }}</td><td>{{ $p->paid_on->toDateString() }}</td><td>{{ $p->paid_time ? \Illuminate\Support\Carbon::parse($p->paid_time)->format('h:i:s A') : '' }}</td><td>{{ $p->source }}</td>
                        <td>{{ $p->paymentMethod?->nickname ?? $p->paymentMethod?->type ?? 'Unknown account' }}@if ($p->paymentMethod?->last4)<br><span class="help">ending {{ $p->paymentMethod->last4 }}</span>@endif</td>
                        <td>{{ $p->kind }}</td><td>@include('backend.partials.pill', ['text' => $p->status, 'tone' => ['Success' => 'ok', 'Failed' => 'bad', 'Reversed' => 'warn', 'Pending' => 'warn'][$p->status] ?? ''])</td>
                        <td class="num">{{ $money($p->amount) }}</td>
                        <td class="mono">{{ $p->confirmation }}@if ($p->status === 'Reversed') Reversed {{ $p->reversed_at?->format('n/j/Y') }}@endif
                            @if ($canRefund && $p->status === 'Success')
                                <form method="post" action="{{ route('corral.payments.reverse', $p) }}" class="inline" data-confirm="Reverse payment?|{{ $p->reference }} for {{ $money($p->amount) }} will be reversed and added back to the balance.|Reverse Payment">@csrf<button class="link-btn">[ reverse ]</button></form>
                            @endif</td></tr>
                @empty <tr><td colspan="9" class="empty">No payments yet{{ $c->bills->isEmpty() ? ': nothing is due until the first bill' : '' }}.</td></tr> @endforelse</tbody>
            </table></div>
        </div>

        <div class="panel" id="payment-methods"><div class="panel-head"><h2>Payment Methods</h2>@if ($c->paymentMethods->whereNull('removed_at')->contains('autopay', true))<span class="muted">AutoPay runs {{ $c->autopay_days_before ? $c->autopay_days_before.' '.Str::plural('day', $c->autopay_days_before).' before the due date' : 'on the due date' }}</span>@endif
            <a class="btn sm ghost" href="{{ request()->fullUrlWithQuery(['all_methods' => $showAllMethods ? null : 1]) }}#payment-methods">{{ $showAllMethods ? 'Hide deleted methods' : 'Show all methods' }}</a></div>
            <div class="table-wrap"><table data-page="10">
                <thead><tr><th>Item</th><th>Date</th><th>Type</th><th>Expires</th><th>Nickname</th><th>Vendor</th><th class="num">Total Paid</th><th>Autopay</th><th></th></tr></thead>
                <tbody>@forelse ($methods as $m)
                    <tr @class(['muted' => $m->removed_at])><td class="mono">{{ $m->id }}</td><td>{{ $m->created_at->toDateString() }}</td><td>{{ $m->type }} - {{ $m->last4 }}</td><td>{{ $m->expires ?? '—' }}</td><td>{{ $m->nickname }}</td><td>{{ $m->vendor }}</td>
                        <td class="num">{{ $money($methodTotals[$m->id] ?? 0) }}</td><td>{{ $m->autopay ? 'Yes' : '' }}</td>
                        <td>@unless ($m->removed_at)
                            <form method="post" action="{{ route('corral.methods.remove', $m) }}" class="inline" data-confirm="Remove payment method?|{{ $m->label() }}|Remove">@csrf @method('delete')<button class="link-btn">[ remove ]</button></form>
                            @unless ($m->autopay)<form method="post" action="{{ route('corral.methods.autopay', $m) }}" class="inline">@csrf<button class="link-btn">[ set autopay ]</button></form>@endunless
                        @else removed @endunless</td></tr>
                @empty <tr><td colspan="9" class="empty">No payment methods.</td></tr> @endforelse</tbody>
            </table></div>
        </div>
    </div>

    {{-- Plans & Addresses --}}
    <div class="panel" id="plans"><div class="panel-head"><h2>Plan Change Log</h2></div><div class="table-wrap"><table data-page="10">
        <thead><tr><th>ID</th><th>Date Ordered</th><th>Contract Start</th><th>Contract End</th><th>Actual Term</th><th>Rate</th><th>Energy Charge</th><th>Plan</th><th></th></tr></thead>
        <tbody>@forelse ($c->planTerms as $t)
            @php $u = \App\Support\Records::url('plan_term', $t->id); @endphp<tr><td class="nowrap"><a href="{{ $u }}"><b>#{{ $t->id }}</b></a></td><td>{{ $t->ordered_at->format('Y-m-d H:i:s') }}</td><td>{{ $t->contract_start?->format('n/j/Y') ?? '—' }}</td><td>{{ $t->contract_end?->format('n/j/Y') ?? '—' }}</td>
                <td>@include('backend.partials.pill', ['text' => $t->status === 'current' && $t->contract_start ? 'current - '.(int) $t->contract_start->diffInMonths(today()).' months in' : $t->status, 'tone' => ['current' => 'ok', 'ended' => ''][$t->status] ?? 'info'])</td>
                <td>{{ number_format($t->rate_2000, 1) }} ¢ @ 2,000</td><td class="mono">{{ number_format($t->energy_charge, 8) }}</td>
                <td>{{ $t->plan?->name }}<br><span class="mono help">{{ $t->rate_class }}</span>
                    @if ($t->signed_at)<div class="help">Signed {{ $t->signed_at->setTimezone('America/Chicago')->format('n/j/Y g:i A') }} by {{ $t->signed_name }} · IP {{ $t->signed_ip }}</div>@elseif (in_array($t->status, ['current', 'pending'], true))<div class="help">Not signed</div>@endif</td>
                <td><form method="post" action="{{ route('corral.plan-terms.action', $t) }}" class="form-row">@csrf
                    <select name="do" aria-label="Plan action" data-reveal-when="edit-rate"><option value="welcome">Send Welcome Packet</option><option value="new-welcome">Send New Welcome Packet</option>@if ($t->status !== 'current')<option value="activate">Activate</option>@endif<option value="edit-rate">Edit Rate</option></select>
                    <input name="energy_charge" type="number" step="0.00000001" min="0" value="{{ $t->energy_charge }}" aria-label="Energy charge" style="width:12ch" hidden>
                    <button class="btn sm">Go</button></form></td></tr>
        @empty <tr><td colspan="9" class="empty">No plans.</td></tr> @endforelse</tbody>
    </table></div></div>

    <div class="panel"><div class="panel-head"><h2>Address Change Log</h2></div><div class="table-wrap"><table data-page="10">
        <thead><tr><th>ID</th><th>Date Ordered</th><th>Service Start</th><th>Service End</th><th>Service Length</th><th>ESIID</th><th>Address</th><th><span class="sr-only">Change dates</span></th></tr></thead>
        <tbody>@foreach ($c->addresses as $a)
            @php $u = \App\Support\Records::url('service_address', $a->id); @endphp<tr><td class="nowrap"><a href="{{ $u }}"><b>#{{ $a->id }}</b></a></td><td class="nowrap">{{ $a->ordered_at->format('n/j/Y g:i A') }}</td><td>{{ $a->service_start?->format('n/j/Y') ?? '—' }}</td><td>{{ $a->service_end?->format('n/j/Y') ?? '—' }}</td>
                <td>{{ $a->service_start ? ($a->service_end ? (int) $a->service_start->diffInMonths($a->service_end).' months' : 'current - '.(int) $a->service_start->diffInMonths(today()).' months in') : 'not started' }}</td>
                <td class="mono">{{ $a->esiid }}</td><td>{{ strtoupper($a->street) }}<br>{{ $a->city }}, TX {{ $a->zip }}</td>
                <td class="actions"><button type="button" class="btn sm ghost" data-toggle-row aria-expanded="false">Change Dates</button></td></tr>
            <tr class="edit-row" data-attached hidden><td colspan="8">
                <form method="post" action="{{ route('corral.addresses.update', $a) }}" class="date-edit">@csrf @method('patch')
                    <div class="field"><label for="ms{{ $a->id }}">Service start (move-in)</label><input id="ms{{ $a->id }}" type="date" name="service_start" value="{{ $a->service_start?->toDateString() }}"></div>
                    <div class="field"><label for="me{{ $a->id }}">Service end (move-out)</label><input id="me{{ $a->id }}" type="date" name="service_end" value="{{ $a->service_end?->toDateString() }}"></div>
                    <div class="actions"><button class="btn sm cyan">Save Dates</button><button type="button" class="btn sm ghost" data-toggle-row>Cancel</button></div>
                </form></td></tr>
        @endforeach</tbody>
    </table></div></div>

    {{-- ERCOT --}}
    @if ($order = \App\Support\ServiceOrder::for($c))
    <div class="panel" id="service-order"><div class="panel-head"><h2>Service Order{{ $order['kind'] ? ': '.$order['kind'] : '' }}</h2>
        @if ($order['rejected'])@include('backend.partials.pill', ['text' => 'Rejected', 'tone' => 'bad'])@elseif ($order['stuck'])@include('backend.partials.pill', ['text' => 'Stuck: '.$order['stuck'], 'tone' => 'bad'])@elseif ($order['complete'])@include('backend.partials.pill', ['text' => 'Service on', 'tone' => 'ok'])@else @include('backend.partials.pill', ['text' => 'On track', 'tone' => 'ok'])@endif</div>
        <div class="panel-body">@include('backend.partials.order-steps', ['o' => $order])</div></div>
    @endif
    {{-- Rejected orders: why the utility turned the order down and how to fix it (Corral → Rejected Orders) --}}
    @php $rejects = $c->rejections()->with(['user', 'resolver'])->latest('id')->get(); @endphp
    @if ($rejects->isNotEmpty() || ($order['rejected'] ?? false))
    <div class="panel" id="rejections"><div class="panel-head"><h2>Rejected Orders</h2><a class="btn sm ghost" href="{{ route('corral.rejections') }}">All Rejected Orders</a></div><div class="panel-body">
        @foreach ($rejects as $r)
            <div class="rej-row"><div><b>#{{ $r->id }} {{ $r->reason }}</b> @include('backend.partials.pill', ['text' => \App\Models\OrderRejection::STATUSES[$r->status][0], 'tone' => \App\Models\OrderRejection::STATUSES[$r->status][1]])
                <div class="help">{{ $r->created_at->format('n/j/Y') }} · {{ $r->user?->name ?? 'System' }}@if ($r->note) · {{ $r->note }}@endif</div></div>
                @if ($r->status === 'open')<p class="rej-fix"><b>How to fix:</b> {{ $r->fix() }}</p>@endif</div>
        @endforeach
        @if (! $rejects->contains('status', 'open'))
        <form method="post" action="{{ route('corral.rejections.store', $c) }}" class="form-row">@csrf
            <div class="field"><label for="rej-reason">Why the utility rejected it</label><select id="rej-reason" name="reason" required>@foreach (config('corral.rejections') as $reason => $fix)<option>{{ $reason }}</option>@endforeach</select></div>
            <div class="field"><label for="rej-note">Note</label><input id="rej-note" name="note" maxlength="500"></div>
            <div><button class="btn sm">Save Reason</button></div>
        </form>
        @error('reason')<div class="err">{{ $message }}</div>@enderror
        @endif
    </div></div>
    @endif
    <div class="panel" id="ercot"><div class="panel-head"><h2>ERCOT Transactions</h2><span class="mono muted">{{ strtoupper($c->address) }}, {{ strtoupper($c->city) }} {{ $c->zip }} · {{ $c->esiid }}</span></div><div class="table-wrap"><table data-page="10">
        <thead><tr><th>ID</th><th>Date Saved</th><th>Trans Date</th><th>Purpose</th><th>Scheduled</th><th>Trans Type</th><th>Tracking</th><th>Status</th><th></th></tr></thead>
        <tbody>@forelse ($c->ercotTransactions as $t)
            @php $u = \App\Support\Records::url('ercot_transaction', $t->id); @endphp<tr><td class="nowrap"><a href="{{ $u }}"><b>#{{ $t->id }}</b></a></td><td>{{ $t->created_at->format('Y-m-d H:i:s') }}</td><td>{{ $t->trans_date->format('n/j/Y') }}</td><td>{{ $t->purpose }}</td><td>{{ $t->scheduled_on?->format('n/j/Y') ?? '—' }}</td>
                <td><span class="mono">{{ $t->trans_type }}</span> {{ $t->label }}</td><td class="mono">{{ $t->tracking ?? '—' }}</td><td>{{ $t->status }}</td>
                <td>@if ($t->status === 'linked')<form method="post" action="{{ route('corral.ercot.action', $t) }}" class="form-row">@csrf
                    <select name="do" aria-label="Transaction action"><option value="unlink">Unlink</option>@if ($t->purpose === 'request')<option value="cancel">Cancel</option>@endif</select><button class="btn sm">Go</button></form>@endif</td></tr>
        @empty <tr><td colspan="9" class="empty">No ERCOT transactions.</td></tr> @endforelse</tbody>
    </table></div></div>

    {{-- TECH --}}
    <div class="panel" id="tech"><div class="panel-head"><h2>TECH · Move Queues</h2></div><div class="panel-body" style="display:flex;flex-direction:column;gap:10px">
        @forelse ($currentQueues as $q)
            <form method="post" action="{{ route('corral.queues.move', $q) }}" class="form-row">@csrf @method('patch')
                <span class="pill info mono">{{ $q->queue }}</span>
                <select name="queue" aria-label="Move from {{ $q->queue }}"><option value="remove">- - Remove This Queue - -</option>@foreach (config('corral.queues') as $name)<option @selected($name === $q->queue)>{{ $name }}</option>@endforeach</select>
                <button class="btn sm">Save</button>
            </form>
        @empty <p class="muted">Not in any queue.</p> @endforelse
        <form method="post" action="{{ route('corral.customers.queues.add', $c) }}" class="form-row">@csrf
            <select name="queue" required aria-label="Add queue"><option value="">- - Add Queue - -</option>@foreach (config('corral.queues') as $name)<option>{{ $name }}</option>@endforeach</select>
            <button class="btn sm">Add</button>
        </form>
        <h3 style="margin-top:8px">Details</h3>
        <div class="table-wrap" style="max-height:300px;overflow-y:auto"><table><tbody>@foreach ($c->queueLogs as $q)
            <tr><td style="width:22ch">{{ $q->entered_at->format('n/j/Y h:i:s A') }}</td><td class="mono">queuelog_{{ \Illuminate\Support\Str::snake(\Illuminate\Support\Str::after($q->queue, 'Queue')) }}s</td><td>{{ $q->note }}</td></tr>
            @if ($q->exited_at)<tr><td>{{ $q->exited_at->format('n/j/Y h:i:s A') }}</td><td class="mono">queuelog_{{ \Illuminate\Support\Str::snake(\Illuminate\Support\Str::after($q->queue, 'Queue')) }}s_out</td><td></td></tr>@endif
        @endforeach</tbody></table></div>
    </div></div>

    {{-- Warehouse --}}
    <div class="panel" id="warehouse"><div class="panel-head"><h2>Warehouse</h2><span class="muted">updated {{ now()->format('n/j/Y \a\t g:i A') }}</span></div>
        <div class="panel-body"><dl class="kv warehouse">@foreach ($warehouse as $k => $v)<dt class="mono">{{ $k }}</dt><dd class="mono">{{ $v instanceof \DateTimeInterface ? $v->format('Y-m-d H:i:s') : $v }}</dd>@endforeach</dl></div>
    </div>

    {{-- Logs --}}
    <div class="panel" id="logs"><div class="panel-head"><h2>Logs</h2></div><div class="panel-body actions">
        <a class="btn ghost" href="{{ route('corral.customers.api-log', $c) }}">API Log</a>
        <a class="btn ghost" href="{{ route('corral.customers.view-log', $c) }}">View Log</a>
        <a class="btn ghost" href="{{ route('corral.customers.contact-log', $c) }}">Contact Log</a>
        <a class="btn ghost" href="{{ route('corral.customers.log', [$c, 'attributes']) }}">Attribute Log</a>
        <a class="btn ghost" href="{{ route('corral.customers.ticket', $c) }}">Child Items</a>
        @foreach ($logs as $l)<a class="btn ghost" href="{{ route('corral.customers.log', [$c, $l['key']]) }}">{{ $l['title'] }} <span class="count-pill">{{ $l['count'] }}</span></a>@endforeach
    </div></div>
    {{-- Shop orders, at the bottom of the account: every open one (placed or shipped), then the last few finished ones, and what's in the customer's cart --}}
    @php
        $shopOrders = \App\Models\ShopOrder::with('placedBy')->where('customer_id', $c->id)->whereIn('status', ['Placed', 'Shipped'])->latest('id')->get()
            ->concat(\App\Models\ShopOrder::with('placedBy')->where('customer_id', $c->id)->whereNotIn('status', ['Placed', 'Shipped'])->latest('id')->limit(3)->get());
        $openShop = $shopOrders->filter->isOpen()->count();
        $shopCart = \App\Models\ShopCart::where('customer_id', $c->id)->first();
        $inCart = $shopCart && $shopCart->items ? \App\Services\Cart::summarize($shopCart->items) : null;
    @endphp
    <div class="panel" id="shop"><div class="panel-head"><h2>Shop Orders @if ($openShop)<span class="count-pill">{{ $openShop }} open</span>@endif</h2><a class="btn sm cyan" href="{{ route('corral.customers.shop', $c) }}">Order Products</a></div>
        @if ($inCart && $inCart['lines']->isNotEmpty())<div class="panel-body"><p class="help" style="margin:0"><b>In their cart now:</b> {{ $inCart['lines']->map(fn ($l) => $l['qty'].'× '.$l['name'])->implode(', ') }}
            (${{ number_format($inCart['total'], 2) }}{{ $shopCart->filledBy ? ', filled by '.$shopCart->filledBy->name : '' }}, updated {{ $shopCart->updated_at->format('n/j/Y') }})</p></div>@endif
        <div class="table-wrap"><table>
        <thead><tr><th>ID</th><th>Placed</th><th>Items</th><th class="num">Total</th><th>Status</th></tr></thead>
        <tbody>@forelse ($shopOrders as $o)
            @php $u = route('corral.shop.orders.show', [$o, 'from' => 'account']); @endphp
            <tr class="click" data-href="{{ $u }}"><td class="nowrap"><a href="{{ $u }}"><b>#{{ $o->id }}</b></a><div class="help mono">{{ $o->number }}</div></td><td class="nowrap">{{ $o->created_at->format('n/j/Y') }}<div class="help">{{ $o->placedBy ? 'by '.$o->placedBy->name : 'My Account' }}</div></td>
                <td class="wrap">{{ \Illuminate\Support\Str::limit(collect($o->items)->map(fn ($i) => $i['qty'].'× '.$i['name'])->implode(', '), 60) }}</td>
                <td class="num">${{ number_format($o->total, 2) }}@if ($o->monthly > 0)<div class="help">+${{ number_format($o->monthly, 2) }}/mo</div>@endif</td>
                <td>@include('backend.partials.pill', ['text' => $o->status, 'tone' => ['Delivered' => 'ok', 'Canceled' => 'bad', 'Shipped' => 'info'][$o->status] ?? 'warn'])@if ($o->shipped_at && $o->isOpen())<div class="help">shipped {{ $o->shipped_at->format('n/j') }}</div>@endif</td></tr>
        @empty <tr><td colspan="5" class="empty">No shop orders yet.</td></tr> @endforelse</tbody>
    </table></div></div>
@endsection

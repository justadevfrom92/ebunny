@extends('backend.layouts.app')

@section('crumb', $c->account.' › Contact Log')

@section('content')
    @include('backend.partials.page-head', [
        'title' => 'Contact Log',
        'sub' => e($c->name).' · Account <span class="mono">'.e($c->account).'</span> · '.e($c->email).' · '.e($c->phone),
        'actions' => '<a class="btn ghost" href="'.route('corral.customers.show', $c).'#general">Back to account</a><a class="btn cyan" href="'.route('corral.contacts.create', ['account' => $c->account]).'">New Contact</a>',
    ])

    <div class="panel"><div class="panel-head"><h2>Marketing Emails</h2>
        @unless ($c->marketing_opt_in)<form method="post" action="{{ route('corral.customers.marketing-toggle', $c) }}" class="inline">@csrf<button class="btn sm">Opt In</button></form>@endunless</div>
        <div class="panel-body form-stack">
            <p style="margin:0">Customer is opted <b>{{ $c->marketing_opt_in ? 'IN' : 'OUT' }}</b> of marketing emails. Billing and service messages are always sent.
                @if (! $c->marketing_opt_in && ($last = \App\Models\OptOut::where('customer_id', $c->id)->latest('id')->first())) Opted out {{ $last->created_at->format('n/j/Y') }}: <b>{{ $last->label() }}</b>{{ $last->comment ? ' · “'.$last->comment.'”' : '' }}.@endif</p>
            @if ($c->marketing_opt_in)
                <form method="post" action="{{ route('corral.customers.marketing-toggle', $c) }}" class="form-stack">@csrf
                    <div class="field"><label for="oo-reason">Why is the customer opting out?</label><select id="oo-reason" name="reason" required><option value="">Choose…</option>
                        @foreach (config('corral.opt_out_reasons') as $k => $l)<option value="{{ $k }}" @selected(old('reason') === $k)>{{ $l }}</option>@endforeach</select>
                        @error('reason')<div class="help" style="color:var(--red)">{{ $message }}</div>@enderror</div>
                    <div class="field"><label for="oo-comment">Their words (optional)</label><input id="oo-comment" name="comment" maxlength="500" value="{{ old('comment') }}"></div>
                    <button class="btn sm ghost">Opt Out</button>
                </form>
            @endif
        </div>
    </div>

    <div class="panel"><div class="panel-head"><h2>Emails &amp; Texts ({{ $logs->count() }})</h2>
        <span class="actions"><a class="btn sm ghost" href="{{ route('corral.customers.action', [$c, 'send-email']) }}">Send Email</a><a class="btn sm ghost" href="{{ route('corral.customers.action', [$c, 'send-text']) }}">Send Text</a></span></div>
        <div class="table-wrap"><table>
            <thead><tr><th>ID</th><th>Created</th><th>Template</th><th>Status</th><th>Sent</th><th>Opened</th><th>Clicked</th><th>Dropped</th><th>Resolution</th></tr></thead>
            <tbody>@forelse ($logs as $l)
                <tr class="click" data-href="{{ $l->corralUrl() }}"><td class="nowrap"><a href="{{ $l->corralUrl() }}"><b>#{{ $l->id }}</b></a></td><td>{{ $l->created_at->format('n/j/y g:i A') }}<br><span class="help">{{ $l->channel === 'SMS' ? 'Text '.($l->direction === 'in' ? 'from customer' : 'to customer') : 'Email' }}</span></td><td class="wrap">{{ $l->template }}@if ($l->body)<br><span class="help">{{ \Illuminate\Support\Str::limit($l->body, 120) }}</span>@endif</td>
                    <td>@include('backend.partials.pill', ['text' => $l->status, 'tone' => ['sent' => 'ok', 'queued' => 'info', 'received' => 'ok', 'logged' => 'info'][$l->status] ?? 'bad'])</td>
                    @foreach (['sent_at', 'opened_at', 'clicked_at', 'dropped_at'] as $f)<td class="nowrap">{{ $l->$f?->format('n/j g:i A') ?? '—' }}</td>@endforeach
                    <td>@include('backend.partials.resolution-pill', ['value' => $l->resolution])</td></tr>
            @empty <tr><td colspan="9" class="empty">No emails or texts sent.</td></tr> @endforelse</tbody>
        </table></div>
    </div>

    <div class="panel"><div class="panel-head"><h2>Phone Calls ({{ $calls->count() }})</h2></div><div class="table-wrap"><table>
        <thead><tr><th>ID</th><th>Started</th><th>Direction</th><th>Phone</th><th>Agent</th><th class="num">Duration</th><th>Disposition</th><th>Resolution</th></tr></thead>
        <tbody>@forelse ($calls as $p)
            <tr class="click" data-href="{{ route('corral.calls.transcript', $p) }}"><td class="nowrap"><a href="{{ route('corral.calls.transcript', $p) }}"><b>#{{ $p->id }}</b></a></td><td>{{ $p->started_at->format('n/j/Y g:i A') }}</td><td>{{ ucfirst($p->direction) }}</td><td class="mono">{{ $p->phone }}</td>
                <td>{{ $p->user?->name ?? $p->agent_id ?? '—' }}</td><td class="num">{{ gmdate('i:s', $p->duration_sec) }}</td><td>{{ $p->disposition ?? '—' }}</td><td>@include('backend.partials.resolution-pill', ['value' => $p->resolution])</td></tr>
        @empty <tr><td colspan="8" class="empty">No phone calls.</td></tr> @endforelse</tbody>
    </table></div></div>
@endsection

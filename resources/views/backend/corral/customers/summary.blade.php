{{-- One printable page with an account's key details (opens in a new tab; Print from there) --}}
@php $money = fn ($v) => ($v < 0 ? '-' : '').'$'.number_format(abs((float) $v), 2); @endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Account #{{ $c->account }} Summary · {{ config('brand.name') }}</title>
    <style>
        body { font: 14px/1.45 system-ui, -apple-system, "Segoe UI", sans-serif; color: #111; margin: 0; padding: 24px; max-width: 900px; }
        h1 { font-size: 22px; margin: 0 0 4px; } h2 { font-size: 15px; margin: 22px 0 8px; border-bottom: 2px solid #0e2148; padding-bottom: 4px; }
        .sub { color: #555; margin: 0 0 12px; } .grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 0 28px; }
        dl { display: grid; grid-template-columns: 140px 1fr; gap: 4px 10px; margin: 0; } dt { color: #555; } dd { margin: 0; overflow-wrap: anywhere; }
        table { width: 100%; border-collapse: collapse; } th, td { text-align: left; padding: 5px 6px; border-bottom: 1px solid #ddd; } th { font-size: 12px; color: #555; } .num { text-align: right; }
        .bar { display: flex; justify-content: space-between; align-items: center; gap: 12px; margin-bottom: 16px; }
        button { background: #00AEEF; color: #fff; border: 0; border-radius: 6px; padding: 8px 16px; font: inherit; cursor: pointer; }
        .foot { color: #777; font-size: 12px; margin-top: 24px; }
        @media (max-width: 640px) { .grid { grid-template-columns: 1fr; } dl { grid-template-columns: 110px 1fr; } body { padding: 14px; } }
        @media print { .bar button { display: none; } body { padding: 0; } }
    </style>
</head>
<body>
    <div class="bar"><strong>{{ config('brand.name') }}</strong><button type="button" onclick="window.print()">Print</button></div>
    <h1>{{ $c->name }}@if ($c->preferred_name) ({{ $c->preferred_name }})@endif</h1>
    <p class="sub">Account #{{ $c->account }} · {{ $c->status }}</p>
    <div class="grid">
        <div>
            <h2>Contact</h2>
            <dl><dt>Email</dt><dd>{{ $c->email ?? '—' }}</dd><dt>Phone</dt><dd>{{ $c->phone ?? '—' }}</dd><dt>Language</dt><dd>{{ $c->language }}</dd>
                <dt>Mailing</dt><dd>{{ trim(($c->billing_street ?? '').', '.($c->billing_city ?? '').' '.($c->billing_state ?? '').' '.($c->billing_zip ?? ''), ', ') ?: '—' }}</dd></dl>
        </div>
        <div>
            <h2>Plan and Balance</h2>
            <dl><dt>Plan</dt><dd>{{ $c->plan?->name ?? '—' }}</dd><dt>Balance</dt><dd><b>{{ $money($c->balance) }}</b></dd>
                <dt>Due Date</dt><dd>{{ $c->due_date?->format('n/j/Y') ?? '—' }}</dd><dt>AutoPay</dt><dd>{{ $c->autopay ? 'On' : 'Off' }}</dd></dl>
        </div>
    </div>
    <h2>Last Bills</h2>
    <table><thead><tr><th>Bill #</th><th>Billed</th><th class="num">kWh</th><th class="num">Amount</th></tr></thead><tbody>
        @forelse ($bills as $b)<tr><td>{{ $b->reference ?? $b->id }}</td><td>{{ $b->billed_on?->format('n/j/Y') }}</td><td class="num">{{ number_format((float) $b->kwh) }}</td><td class="num">{{ $money($b->amount) }}</td></tr>
        @empty<tr><td colspan="4">No bills yet.</td></tr>@endforelse
    </tbody></table>
    <h2>Last Payments</h2>
    <table><thead><tr><th>Payment #</th><th>Paid</th><th>How</th><th class="num">Amount</th></tr></thead><tbody>
        @forelse ($payments as $p)<tr><td>{{ $p->id }}</td><td>{{ $p->paid_on?->format('n/j/Y') }}</td><td>{{ $p->method ?? '—' }}</td><td class="num">{{ $money($p->amount) }}</td></tr>
        @empty<tr><td colspan="4">No payments yet.</td></tr>@endforelse
    </tbody></table>
    <h2>Latest Notes</h2>
    <table><thead><tr><th>Note #</th><th>Date</th><th>By</th><th>Note</th></tr></thead><tbody>
        @forelse ($c->notes as $n)<tr><td>{{ $n->id }}</td><td>{{ $n->created_at?->format('n/j/Y') }}</td><td>{{ $n->author }}</td><td>{{ \Illuminate\Support\Str::limit($n->body, 160) }}</td></tr>
        @empty<tr><td colspan="4">No notes.</td></tr>@endforelse
    </tbody></table>
    <p class="foot">Printed by {{ auth()->user()->name }} on {{ now()->format('n/j/Y g:i A') }}</p>
</body>
</html>

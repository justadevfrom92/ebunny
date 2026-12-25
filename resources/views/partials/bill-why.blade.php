{{--
  "Why is my bill different?" from BillExplainer::explain(): the parts of the difference (they add up to it exactly),
  the two bills' charges side by side, and usage facts. Shared by My Account and Corral; $x is the explanation.
--}}
@php
    $m = fn ($v) => '$'.number_format(abs($v), 2);
    $signed = fn ($v) => abs($v) < 0.005 ? '$0.00' : ($v > 0 ? '+' : '−').'$'.number_format(abs($v), 2);
    $b = $x['bill']; $p = $x['prev'];
@endphp
<div class="bill-why">
    <p class="bw-summary">{{ $x['summary'] }}</p>

    @if ($p)
        <div class="bw-totals">
            <div><span>Last bill · {{ $p->billed_on->format('M j, Y') }}</span><b>{{ $m($p->amount) }}</b><small>{{ number_format($p->kwh) }} kWh · {{ $p->days() }} days</small></div>
            <div class="bw-arrow" aria-hidden="true">→</div>
            <div><span>This bill · {{ $b->billed_on->format('M j, Y') }}</span><b>{{ $m($b->amount) }}</b><small>{{ number_format($b->kwh) }} kWh · {{ $b->days() }} days</small></div>
            <div @class(['bw-change', 'up' => $x['change'] > 0, 'down' => $x['change'] < 0])><span>Difference</span><b>{{ $signed($x['change']) }}</b></div>
        </div>

        @if ($x['reasons']->isNotEmpty())
            <h3>What changed</h3>
            @php $max = max(0.01, $x['reasons']->max(fn ($r) => abs($r['amount']))); @endphp
            <ol class="bw-reasons">
                @foreach ($x['reasons'] as $r)
                    <li @class(['up' => $r['amount'] > 0, 'down' => $r['amount'] < 0])>
                        <div class="bw-head"><b>{{ $r['title'] }}</b><span class="bw-amt">{{ $signed($r['amount']) }}</span></div>
                        <div class="bw-bar"><i style="width:{{ max(2, round(abs($r['amount']) / $max * 100)) }}%"></i></div>
                        <p>{{ $r['detail'] }}</p>
                    </li>
                @endforeach
            </ol>
            <p class="bw-check">{{ $m($p->amount) }} last bill {{ $x['reasons']->map(fn ($r) => ($r['amount'] >= 0 ? '+ ' : '− ').$m($r['amount']))->implode(' ') }} = <b>{{ $m($b->amount) }}</b> this bill.</p>
        @endif
    @endif

    <h3>Charges{{ $p ? ', side by side' : '' }}</h3>
    @php
        $key = fn ($l) => $l['kind'].'|'.$l['label'];
        $rows = collect($x['lines'])->keyBy($key)->map(fn ($l) => ['label' => $l['label'], 'now' => $l, 'was' => null]);
        foreach ($x['prevLines'] ?? [] as $l) {
            $rows[$key($l)] = ['label' => $l['label'], 'now' => $rows[$key($l)]['now'] ?? null, 'was' => $l];
        }
        $note = fn ($l) => $l && $l['quantity'] !== null && $l['rate'] !== null && $l['kind'] !== 'tax' ? number_format($l['quantity']).' kWh × '.rtrim(rtrim(number_format($l['rate'] * 100, 4), '0'), '.').'¢' : ($l && $l['kind'] === 'tax' && $l['rate'] ? rtrim(rtrim(number_format($l['rate'] * 100, 4), '0'), '.').'%' : '');
    @endphp
    <div class="bw-table"><table>
        <thead><tr><th>Charge</th>@if ($p)<th class="num">Last bill</th>@endif<th class="num">This bill</th>@if ($p)<th class="num">Change</th>@endif</tr></thead>
        <tbody>@foreach ($rows as $r)
            @php $now = (float) ($r['now']['amount'] ?? 0); $was = (float) ($r['was']['amount'] ?? 0); @endphp
            <tr><td>{{ $r['label'] }}@if ($note($r['now'] ?? $r['was']))<small>{{ $p && $r['was'] && $r['now'] && abs(($r['was']['rate'] ?? 0) - ($r['now']['rate'] ?? 0)) > 0.0000001 ? $note($r['was']).' → '.$note($r['now']) : $note($r['now'] ?? $r['was']) }}</small>@endif</td>
                @if ($p)<td class="num" data-l="Last bill">{{ $r['was'] ? ($was < 0 ? '−' : '').$m($was) : '—' }}</td>@endif
                <td class="num" data-l="This bill">{{ $r['now'] ? ($now < 0 ? '−' : '').$m($now) : '—' }}</td>
                @if ($p)<td class="num" data-l="Change">{{ $signed($now - $was) }}</td>@endif</tr>
        @endforeach</tbody>
        <tfoot><tr><th>Total</th>@if ($p)<th class="num" data-l="Last bill">{{ $m($p->amount) }}</th>@endif<th class="num" data-l="This bill">{{ $m($b->amount) }}</th>@if ($p)<th class="num" data-l="Change">{{ $signed($x['change']) }}</th>@endif</tr></tfoot>
    </table></div>

    @if ($x['facts'])
        <h3>Your usage</h3>
        <ul class="bw-facts">@foreach ($x['facts'] as $f)<li>{{ $f }}</li>@endforeach</ul>
    @endif
</div>

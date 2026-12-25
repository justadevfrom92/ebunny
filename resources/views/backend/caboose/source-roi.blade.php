@extends('backend.layouts.app')

@section('crumb', 'Source ROI')

{{-- What each MSID brought in, against what was spent on it --}}
@section('content')
    @include('backend.partials.page-head', ['title' => 'Source ROI', 'sub' => 'Accounts that signed up in the period by MSID, how many are still with us, what they\'ve been billed, and the marketing spend entered below for those months. Return = billed ÷ spend.'])
    <form method="get" class="filters"><label for="roi-m">Signed up in</label><select id="roi-m" name="months" data-autosubmit>
        @foreach ([3 => 'Last 3 months', 6 => 'Last 6 months', 12 => 'Last 12 months', 24 => 'Last 24 months'] as $m => $l)<option value="{{ $m }}" @selected($months === $m)>{{ $l }}</option>@endforeach
    </select></form>
    <div class="panel"><div class="panel-head"><h2>By Source</h2></div><div class="table-wrap"><table>
        <thead><tr><th>MSID</th><th>Source</th><th class="num">Accounts</th><th class="num">Still Active</th><th class="num">Billed</th><th class="num">Spend</th><th class="num">Cost per Account</th><th class="num">Return</th></tr></thead>
        <tbody>@forelse ($rows as $r)
            <tr><td class="nowrap mono"><b>{{ $r['msid'] }}</b></td><td>{{ $r['name'] }}@if ($r['type'])<div class="help">{{ $r['type'] }}</div>@endif</td><td class="num">{{ $r['accounts'] }}</td>
                <td class="num">{{ $r['active'] }}@if ($r['accounts'])<div class="help">{{ round($r['active'] / $r['accounts'] * 100) }}%</div>@endif</td>
                <td class="num">${{ number_format($r['revenue'], 2) }}</td><td class="num">{{ $r['spend'] ? '$'.number_format($r['spend'], 2) : '—' }}</td>
                <td class="num">{{ $r['per_account'] !== null ? '$'.number_format($r['per_account'], 2) : '—' }}</td>
                <td class="num">@if ($r['roi'] !== null)<b class="approval {{ $r['roi'] >= 3 ? 'ok' : ($r['roi'] >= 1 ? 'warn' : 'bad') }}">{{ number_format($r['roi'], 2) }}×</b>@else — @endif</td></tr>
        @empty <tr><td colspan="8" class="empty">No sign-ups or spend in this period.</td></tr> @endforelse</tbody>
    </table></div></div>
    <form method="post" action="{{ route('caboose.source-roi.spend') }}" class="panel simple-form">@csrf
        <div class="panel-head"><h2>Enter Spend</h2><span class="help">one amount per MSID per month; saving again replaces it</span></div>
        <div class="panel-body form-row">
            <div class="field"><label for="sp-msid">MSID</label><select id="sp-msid" name="msid" required><option value="">-- MSID --</option>@foreach ($channels as $ch)<option value="{{ $ch->msid }}" @selected(old('msid') === $ch->msid)>{{ $ch->msid }} · {{ $ch->name }}</option>@endforeach</select>@error('msid')<div class="err">{{ $message }}</div>@enderror</div>
            <div class="field"><label for="sp-month">Month</label><input id="sp-month" name="month" type="month" required max="{{ now()->format('Y-m') }}" value="{{ old('month', now()->subMonth()->format('Y-m')) }}">@error('month')<div class="err">{{ $message }}</div>@enderror</div>
            <div class="field"><label for="sp-amt">Amount ($)</label><input id="sp-amt" name="amount" type="number" step="0.01" min="0" required value="{{ old('amount') }}">@error('amount')<div class="err">{{ $message }}</div>@enderror</div>
            <div class="field" style="align-self:end"><button class="btn cyan">Save Spend</button></div>
        </div>
    </form>
    <div class="panel"><div class="panel-head"><h2>Spend Entered</h2><span class="muted">{{ number_format($spend->total()) }}</span></div><div class="table-wrap"><table>
        <thead><tr><th>MSID</th><th>For</th><th class="num">Amount</th><th>Entered By</th></tr></thead>
        <tbody>@forelse ($spend as $s)
            <tr><td class="nowrap mono"><b>{{ $s->msid }}</b></td><td class="nowrap">{{ \Illuminate\Support\Carbon::parse($s->month.'-01')->format('F Y') }}</td><td class="num">${{ number_format($s->amount, 2) }}</td><td>{{ $s->by ?? '—' }}<div class="help">{{ \Illuminate\Support\Carbon::parse($s->updated_at)->format('n/j/Y') }}</div></td></tr>
        @empty <tr><td colspan="4" class="empty">No spend entered yet.</td></tr> @endforelse</tbody>
    </table></div>
    @include('backend.partials.pager', ['p' => $spend])
    </div>
@endsection

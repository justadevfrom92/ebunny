@extends('backend.layouts.app')

@section('crumb', 'Money Audit')

{{-- Every change to account money made by staff --}}
@section('content')
    @include('backend.partials.page-head', ['title' => 'Money Audit', 'sub' => 'Credits and debits added, approved or denied; refunds asked for and decided; payments reversed; Lead approvals. Who did it and when.',
        'actions' => '<a class="btn ghost" href="'.route('caboose.money-audit', array_filter($f) + ['download' => 1]).'">Download CSV</a>'])
    <form method="get" class="panel"><div class="panel-body form-row">
        <div class="field"><label for="ma-staff">Staff</label><select id="ma-staff" name="staff"><option value="">Everyone</option>@foreach ($staff as $s)<option value="{{ $s->id }}" @selected(($f['staff'] ?? '') == $s->id)>{{ $s->name }}</option>@endforeach</select></div>
        <div class="field"><label for="ma-kind">What</label><select id="ma-kind" name="kind"><option value="">Everything</option>@foreach (\App\Support\MoneyAudit::KINDS as $k => $l)<option value="{{ $k }}" @selected(($f['kind'] ?? '') === $k)>{{ $l }}</option>@endforeach</select></div>
        <div class="field"><label for="ma-from">From</label><input id="ma-from" type="date" name="from" value="{{ $from->toDateString() }}"></div>
        <div class="field"><label for="ma-to">To</label><input id="ma-to" type="date" name="to" value="{{ $to->toDateString() }}">@error('to')<div class="err">{{ $message }}</div>@enderror</div>
        <div class="field" style="align-self:end"><button class="btn">Show</button></div>
    </div></form>
    <div class="panel"><div class="panel-head"><h2>By Staff</h2></div><div class="table-wrap"><table>
        <thead><tr><th>Staff</th><th class="num">Changes</th><th class="num">Credits Added</th><th class="num">Refunds Requested</th></tr></thead>
        <tbody>@forelse ($byStaff as $s)
            @php $u = route('caboose.money-audit', ['staff' => $s['user_id']] + array_filter(['from' => $f['from'] ?? null, 'to' => $f['to'] ?? null, 'kind' => $f['kind'] ?? null])); @endphp
            <tr class="click" data-href="{{ $u }}"><td><a href="{{ $u }}"><b>{{ $s['name'] }}</b></a></td><td class="num">{{ number_format($s['n']) }}</td><td class="num">${{ number_format($s['credits'], 2) }}</td><td class="num">${{ number_format($s['refunds'], 2) }}</td></tr>
        @empty <tr><td colspan="4" class="empty">No money changes in these dates.</td></tr> @endforelse</tbody>
    </table></div></div>
    <div class="panel"><div class="panel-head"><h2>Changes</h2><span class="muted">{{ number_format($rows->total()) }}</span></div><div class="table-wrap"><table>
        <thead><tr><th>Record</th><th>Account</th><th>Date</th><th>Staff</th><th>What</th><th class="num">Amount</th><th>Detail</th></tr></thead>
        <tbody>@forelse ($rows as $r)
            <tr><td class="nowrap mono">{{ $r['ref'] }}</td><td class="nowrap">@include('backend.partials.account-link', ['c' => $r['customer']])</td><td class="nowrap">{{ \Illuminate\Support\Carbon::parse($r['at'])->format('n/j/Y g:i A') }}</td>
                <td>{{ $r['staff'] }}</td><td>{{ $r['what'] }}</td><td class="num nowrap">{{ $r['amount'] === null ? '—' : ($r['amount'] < 0 ? '−$'.number_format(-$r['amount'], 2) : '$'.number_format($r['amount'], 2)) }}</td>
                <td class="wrap">{{ \Illuminate\Support\Str::limit($r['detail'], 120) }}</td></tr>
        @empty <tr><td colspan="7" class="empty">No money changes in these dates.</td></tr> @endforelse</tbody>
    </table></div>
    @include('backend.partials.pager', ['p' => $rows])
    </div>
@endsection

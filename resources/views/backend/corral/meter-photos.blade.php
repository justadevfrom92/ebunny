@extends('backend.layouts.app')

@section('crumb', 'Meter Photos')

@section('content')
    @include('backend.partials.page-head', ['title' => 'Meter Photos', 'sub' => 'Photos of the meter customers sent from My Account (Energy Insights), with the reading they saw. Compare each with our reads.'])
    <form method="get" class="filters"><label for="mp-status">Status</label><select id="mp-status" name="status" data-autosubmit>
        @foreach (['new' => 'To review ('.$waiting.')'] + \App\Models\MeterPhoto::OUTCOMES + ['all' => 'All'] as $k => $l)<option value="{{ $k }}" @selected($status === $k)>{{ $l }}</option>@endforeach
    </select></form>
    <div class="panel"><div class="panel-head"><h2>Photos</h2><span class="muted">{{ number_format($photos->total()) }}</span></div><div class="table-wrap"><table>
        <thead><tr><th>Photo #</th><th>Account</th><th>Sent</th><th class="num">Reading</th><th>Taken</th><th>Status</th></tr></thead>
        <tbody>@forelse ($photos as $p)
            @php $u = route('corral.meter-photos.show', $p); @endphp
            <tr class="click" data-href="{{ $u }}"><td class="nowrap"><a href="{{ $u }}"><b>#{{ $p->id }}</b></a></td><td class="nowrap">{{ $p->customer->account }}<div class="help">{{ $p->customer->name }}</div></td>
                <td class="nowrap">{{ $p->created_at->format('n/j/Y g:i A') }}</td><td class="num">{{ number_format($p->reading) }} kWh</td><td class="nowrap">{{ $p->taken_on->format('n/j/Y') }}</td>
                <td>@include('backend.partials.pill', ['text' => $p->status === 'new' ? 'To review' : \App\Models\MeterPhoto::OUTCOMES[$p->status], 'tone' => $p->status === 'new' ? 'warn' : ($p->status === 'matches' ? 'ok' : 'info')])</td></tr>
        @empty <tr><td colspan="6" class="empty">No meter photos.</td></tr> @endforelse</tbody>
    </table></div>
    @include('backend.partials.pager', ['p' => $photos])
    </div>
@endsection

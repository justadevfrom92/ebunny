{{-- One ticket in a list: the whole row opens it --}}
@php [$sLabel, $sTone] = \App\Models\SupportTicket::STATUSES[$t->status]; [$pLabel, $pTone] = \App\Models\SupportTicket::PRIORITIES[$t->priority]; @endphp
<tr class="click" data-href="{{ route('ranger.tickets.show', $t) }}">
    <td class="nowrap"><a class="mono" href="{{ route('ranger.tickets.show', $t) }}">{{ $t->number() }}</a><div class="help">{{ \App\Models\SupportTicket::CHANNELS[$t->channel] ?? '' }} {{ $t->channel }} · {{ $t->created_at->diffForHumans() }}</div></td>
    <td class="wrap"><b>{{ $t->subject }}</b><div class="help">{{ \App\Models\SupportTicket::TOPICS[$t->topic] ?? $t->topic }}@foreach ($t->tags ?? [] as $tg) <span class="pill">{{ $tg }}</span>@endforeach</div></td>
    <td>{{ $t->name }}@if ($t->customer)<div class="help">@include('backend.partials.account-link', ['c' => $t->customer])</div>@endif</td>
    <td>@include('backend.partials.pill', ['text' => $sLabel, 'tone' => $sTone])@if ($t->priority !== 'normal') @include('backend.partials.pill', ['text' => $pLabel, 'tone' => $pTone])@endif
        @if ($late = $t->overdueHours()) @include('backend.partials.pill', ['text' => 'Waiting '.$late.'h', 'tone' => 'bad'])@endif
        @if ($t->site_notice_id) @include('backend.partials.pill', ['text' => 'Outage', 'tone' => 'bad'])@endif</td>
    @unless ($compact ?? false)
    <td>@if ($t->assignee)<a href="{{ route('ranger.people.show', $t->assignee) }}">{{ $t->assignee->name }}</a>@else — @endif</td>
    <td class="nowrap">@if ($t->rating){{ $t->rating === 'good' ? '👍' : '👎' }}@else<span class="muted">—</span>@endif</td>
    @endunless
</tr>

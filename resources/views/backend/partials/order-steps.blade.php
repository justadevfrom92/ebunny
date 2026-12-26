{{-- Service order steps (App\Support\ServiceOrder::for). $o = the order --}}
<ol class="order-steps">@foreach ($o['steps'] as $st)
    <li @class(['done' => $st['done'], 'now' => $o['current'] === $st['key'], 'bad' => ($st['bad'] ?? false) || ($o['current'] === $st['key'] && $o['stuck'])])>
        <b>{{ $st['label'] }}</b>
        <span>{{ $st['note'] ? $st['note'].($st['date'] ? ' · ' : '') : '' }}{{ $st['date']?->format('M j, Y') }}</span></li>
@endforeach</ol>

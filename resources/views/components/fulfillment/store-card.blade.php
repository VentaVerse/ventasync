{{-- One store on the Fulfillment page: its channel's color across the head, the stage counts in
     the channel's own words (to pack on the left, the last stage on the right, any middle stage
     on a line of its own), then today's orders and takings. The open store carries the outline;
     the band above points at it. --}}
@props(['card', 'returns' => false, 'style' => null])
@php
    $stages = $card['stagesShown'];
    $first = $stages[0] ?? null;
    $last = $stages !== null && count($stages) > 1 ? $stages[count($stages) - 1] : null;
    $middle = $stages !== null && count($stages) > 2 ? array_slice($stages, 1, -1) : [];
    $setup = $card['stalled'] && $card['state'] === 'setup';
@endphp
<a href="{{ $card['href'] }}" @class(['fqh-store', 'is-open' => $card['isOpen'], 'is-stalled' => $card['stalled']])
   style="{{ $style }}" data-store-card="{{ $card['id'] }}" data-store-waiting="{{ $card['waitingNow'] }}"
   @if($card['isOpen']) aria-current="page" @endif>
    <span class="fqh-store__top">
        <span class="fqh-store__mark" aria-hidden="true">
            @if($card['mark'])<img src="{{ $card['mark'] }}" alt="">@else{{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($card['label'], 0, 1)) }}@endif
        </span>
        <span class="fqh-store__name">{{ $card['name'] }}</span>
        @if($card['name'] !== $card['label'])<span class="sr-only">, {{ $card['channelName'] }}</span>@endif
    </span>

    @if($returns)
        @if($card['returns'] === null)
            <span class="fqh-store__lead is-untracked">No returns list</span>
        @else
            <span @class(['fqh-store__lead', 'is-clear' => $card['returns'] === 0])>{{ number_format($card['returns']) }}</span>
        @endif
    @elseif($card['waiting'] === null)
        <span class="fqh-store__lead is-untracked">Not tracked</span>
    @elseif($first !== null)
        <span class="fqh-store__figures">
            <span class="fqh-store__fig">
                <span class="fqh-store__fig-l">{{ $first['count'] === 0 ? 'nothing to pack' : $first['label'] }}</span>
                <span @class(['fqh-store__fig-n', 'is-clear' => $first['count'] === 0, 'is-due' => $first['count'] > 0, 'is-stale' => $card['orphan']])>{{ number_format($first['count']) }}</span>
            </span>
            @if($last)
                <span class="fqh-store__fig fqh-store__fig--end">
                    <span class="fqh-store__fig-l">{{ $last['label'] }}</span>
                    <span @class(['fqh-store__fig-n', 'is-clear' => $last['count'] === 0])>{{ number_format($last['count']) }}</span>
                </span>
            @endif
        </span>
        @foreach($middle as $stage)
            <span class="fqh-store__mid"><span @class(['fqh-store__mid-n', 'is-clear' => $stage['count'] === 0])>{{ number_format($stage['count']) }}</span> {{ $stage['label'] }}</span>
        @endforeach
    @else
        <span @class(['fqh-store__lead', 'is-clear' => (int) $card['waiting'] === 0, 'is-stale' => $card['orphan']])>{{ number_format((int) $card['waiting']) }}</span>
    @endif

    @if($card['stalled'])
        <span @class(['fqh-store__label', 'is-bad' => $setup, 'is-attn' => ! $setup])>{{ $card['orphan'] ? 'not connected, last known' : ($setup ? 'not connected' : 'not syncing') }}</span>
    @elseif($returns)
        <span class="fqh-store__label">{{ $card['returns'] === null ? 'not offered here' : ($card['returns'] === 1 ? 'return' : 'returns') }}</span>
    @elseif($card['waiting'] === null)
        <span class="fqh-store__label">orders waiting</span>
    @elseif($first === null)
        <span class="fqh-store__label">{{ (int) $card['waiting'] === 0 ? 'clear' : 'waiting' }}</span>
    @endif

    @if(! $returns && $card['todayOrders'] !== null)
        <span class="fqh-store__today">
            <span class="fqh-store__count"><span>{{ number_format($card['todayOrders']) }}</span> today</span>
            @if($card['todayRevenue'] !== null)
                <span class="fqh-store__money">{{ \App\Support\Money::base((float) $card['todayRevenue']) }}</span>
            @endif
        </span>
    @endif
</a>

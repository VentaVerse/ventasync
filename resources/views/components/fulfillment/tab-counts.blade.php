@props(['pairs' => [], 'empty' => null])
@if($pairs !== [] || $empty !== null)
    <span class="fq-tab__counts">
        @forelse($pairs as $pair)
            <span class="fq-tab__n"><span @class(['tab__count', 'tab__count--bad' => $pair['overdue'] > 0, 'is-zero' => $pair['count'] === 0])@if($pair['overdue'] > 0) title="{{ number_format($pair['overdue']) }} past the ship-by time"@endif>{{ number_format($pair['count']) }}</span><span class="fq-tab__label">{{ $pair['label'] }}</span></span>
        @empty
            <span class="fq-tab__n"><span class="fq-tab__label">{{ $empty }}</span></span>
        @endforelse
    </span>
@endif

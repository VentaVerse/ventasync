{{-- One figure on a dashboard: the label, the value in mono, and the change beside it. delta is
     the change as written ("+12.4%"); direction (up or down) draws its arrow; tone (good, bad or
     neutral) colors it, apart from direction, since a rise can be bad. note says what the change
     is against ("vs the last 30 days"). href makes the whole tile a link. loading draws the
     tile's shape while the figure is fetched; a null value reads "No data yet". size wide lets
     the tile span two columns of a stat grid. --}}
@props([
    'label',
    'value' => null,
    'delta' => null,
    'direction' => null,
    'tone' => 'neutral',
    'note' => null,
    'href' => null,
    'loading' => false,
    'size' => null,
])
@php
    $tone = in_array($tone, ['good', 'bad', 'neutral'], true) ? $tone : 'neutral';
    $classes = ['stat', 'stat--wide' => $size === 'wide', 'stat--link' => $href !== null && ! $loading, 'is-loading' => $loading];
    $tag = $href !== null && ! $loading ? 'a' : 'div';
@endphp
<{{ $tag }} {{ $attributes->class($classes)->merge(['href' => $tag === 'a' ? $href : null, 'aria-busy' => $loading ? 'true' : null]) }}>
    <span class="stat__label">{{ $label }}</span>
    @if ($loading)
        <span class="stat__value stat__value--wait" aria-hidden="true"></span>
        <span class="sr-only">Loading</span>
    @elseif ($value === null || $value === '')
        <span class="stat__value stat__value--none">No data yet</span>
    @else
        <span class="stat__value mono">{{ $value }}</span>
    @endif
    @if (! $loading && ($delta !== null || $note !== null))
        <span class="stat__foot">
            @if ($delta !== null)
                <span class="stat__delta stat__delta--{{ $tone }} mono">@if ($direction === 'up' || $direction === 'down')<x-ui.icon :name="'arrow-'.$direction" /><span class="sr-only">{{ $direction === 'up' ? 'Up' : 'Down' }}</span>@endif{{ $delta }}</span>
            @endif
            @if ($note !== null)<span class="stat__note">{{ $note }}</span>@endif
        </span>
    @endif
    @if ($tag === 'a')<x-ui.icon name="chevron-right" class="icon stat__go" />@endif
</{{ $tag }}>

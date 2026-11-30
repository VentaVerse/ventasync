@php $st = $state ?? null; @endphp
@if($st === null)
    <x-blotter.badge tone="neutral">Not listed</x-blotter.badge>
@elseif($st->state === \App\Channels\Listings\ListingState::UNKNOWN)
    <x-blotter.badge tone="neutral" title="Press Refresh from the store to read its status">{{ $st->label() }}</x-blotter.badge>
@elseif($st->state === \App\Channels\Listings\ListingState::NOT_LISTED)
    <x-blotter.badge :tone="$st->tone()">{{ $st->label() }}</x-blotter.badge>
    @if($st->reasons)
        <x-blotter.hint label="What the store said">{{ implode(' ', $st->reasons) }}</x-blotter.hint>
    @endif
@else
    <span @if($st->checkedAt) title="Checked {{ $st->checkedAt->diffForHumans() }}" @endif>
        <x-blotter.badge :tone="$st->tone()">{{ $st->label() }}</x-blotter.badge>
    </span>
    @if($st->reasons)
        <x-blotter.hint label="What the store says">{{ implode(' ', $st->reasons) }}</x-blotter.hint>
    @endif
@endif
@if($st?->driftLabel() && !empty($listingUrl) && ($canCompare ?? true))
    @include('partials.catalog-change-button', ['href' => $listingUrl . (str_contains($listingUrl, '?') ? '&' : '?') . 'compare=1'])
@endif

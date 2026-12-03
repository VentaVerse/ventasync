@php
    $st = $state ?? null;
    $kit = ['success' => 'good', 'warning' => 'warn', 'danger' => 'bad', 'info' => 'info', 'neutral' => 'neutral'];
@endphp
@if($st === null)
    <x-ui.badge state="neutral">Not listed</x-ui.badge>
@elseif($st->state === \App\Channels\Listings\ListingState::UNKNOWN)
    <x-ui.badge state="neutral" title="Press Refresh from the store to read its status">{{ $st->label() }}</x-ui.badge>
@elseif($st->state === \App\Channels\Listings\ListingState::NOT_LISTED)
    <x-ui.badge :state="$kit[$st->tone()] ?? 'neutral'">{{ $st->label() }}</x-ui.badge>
    @if($st->reasons)
        <x-channel.help label="What the store said">{{ implode(' ', $st->reasons) }}</x-channel.help>
    @endif
@else
    <x-ui.badge :state="$kit[$st->tone()] ?? 'neutral'" :title="$st->checkedAt ? 'Checked ' . $st->checkedAt->diffForHumans() : null">{{ $st->label() }}</x-ui.badge>
    @if($st->reasons)
        <x-channel.help label="What the store says">{{ implode(' ', $st->reasons) }}</x-channel.help>
    @endif
@endif
@if($st?->driftLabel() && !empty($listingUrl) && ($canCompare ?? true))
    @include('partials.catalog-change-button', ['href' => $listingUrl . (str_contains($listingUrl, '?') ? '&' : '?') . 'compare=1'])
@endif

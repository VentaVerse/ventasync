{{-- The products of one return, stacked in its row: the picture (it zooms), name, SKU, the
     Variation, how many of how many ordered or the item's own note, and the quantity sent back.
     items: name, sku, variation, image, quantity, note, price, price_of. --}}
@props(['items' => [], 'order' => null, 'currency' => ''])
@php $fqrMoney = fn ($v, $code) => $code !== '' ? \App\Support\Money::foreign((float) $v, $code) : \App\Support\Money::base((float) $v); @endphp
<div class="fqr-items">
    @forelse(array_values($items) as $it)
        @php
            $itOwn = empty($it['image']);
            $itImg = $itOwn ? \App\Support\CatalogImages::urlFor($it['sku'] ?? '') : $it['image'];
            $itZoom = $itOwn && $itImg ? \App\Support\CatalogImages::urlFor($it['sku'] ?? '', \App\Services\Media\ImageCache::PREVIEW) : null;
            $itName = ($it['name'] ?? '') !== '' ? (string) $it['name'] : 'Unnamed product';
            $itSku = trim((string) ($it['sku'] ?? ''));
            $itNote = trim((string) ($it['note'] ?? ''));
            $itPrice = $it['price'] ?? null;
            $itOf = $it['price_of'] ?? null;
            $itCode = (string) ($it['currency'] ?? $currency);
        @endphp
        <div class="fqr-item">
            @if($itImg)
                <button type="button" class="thumb-zoom fq-pic" aria-label="Show a larger picture of {{ $itName }}" data-zoom-name="{{ $itName }}"@if($itZoom && $itZoom !== $itImg) data-zoom-src="{{ $itZoom }}"@endif><img class="thumb" src="{{ $itImg }}" alt="" loading="lazy" decoding="async" width="86" height="86"></button>
            @else
                <span class="thumb thumb--none"><x-ui.icon name="box" /></span>
            @endif
            <span class="fqr-item__text">
                <span class="fqr-item__name">{{ $itName }}</span>
                <span class="fqr-item__meta">
                    @if($itSku !== '')<span class="mono fqr-item__sku">{{ $itSku }}</span>@endif
                    <x-fulfillment.variation :sku="$it['sku'] ?? null" :fallback="$it['variation'] ?? null" :order="$order" :name="$it['name'] ?? null" />
                    @if($itNote !== '')<span class="fqr-item__note">{{ $itNote }}</span>@endif
                </span>
                @if($itPrice !== null && $itPrice !== '' && is_numeric($itPrice))
                    <span class="fqr-item__note">Refund <span class="mono">{{ $fqrMoney($itPrice, $itCode) }}</span>@if($itOf !== null && is_numeric($itOf)) of <span class="mono">{{ $fqrMoney($itOf, $itCode) }}</span>@endif</span>
                @endif
            </span>
            <span class="mono fqr-item__qty">&times;{{ max(1, (int) ($it['quantity'] ?? 1)) }}</span>
        </div>
    @empty
        <span class="rowsub">No items recorded</span>
    @endforelse
</div>

@props(['items' => [], 'order' => null, 'currency' => ''])
@if($items === [])
    <span class="rowsub">No items recorded</span>
@else
    <ul class="fq-items">
        @foreach($items as $it)
            @php
                $itImg = ! empty($it['image']) ? $it['image'] : \App\Support\CatalogImages::urlFor($it['sku'] ?? '');
                $itPrice = $it['price'] ?? $it['item_price'] ?? null;
                $itCode = (string) ($it['currency'] ?? $currency);
                $itSku = trim((string) ($it['sku'] ?? ''));
            @endphp
            <li class="fq-item">
                @if($itImg)
                    <img class="thumb" src="{{ $itImg }}" alt="" loading="lazy" decoding="async" width="48" height="48">
                @else
                    <span class="thumb thumb--none"><x-ui.icon name="box" /></span>
                @endif
                <span class="fq-item__text">
                    <span class="fq-item__name">{{ ($it['name'] ?? '') !== '' ? $it['name'] : 'Unnamed product' }}</span>
                    <span class="fq-item__meta">
                        @if($itSku !== '')
                            <span class="fq-fact"><span class="fq-fact__key">SKU:</span> <span class="mono">{{ $itSku }}</span></span>
                        @endif
                        <x-fulfillment.variation :sku="$it['sku'] ?? null" :fallback="$it['variation'] ?? null" :order="$order" :name="$it['name'] ?? null" />
                    </span>
                </span>
                <span class="fq-item__qty">
                    <span class="mono">&times;{{ max(1, (int) ($it['quantity'] ?? 1)) }}</span>
                    @if($itPrice !== null && $itPrice !== '' && is_numeric($itPrice))
                        <span class="fq-item__price mono">{{ $itCode !== '' ? \App\Support\Money::foreign((float) $itPrice, $itCode) : \App\Support\Money::base((float) $itPrice) }}</span>
                    @endif
                </span>
            </li>
        @endforeach
    </ul>
@endif

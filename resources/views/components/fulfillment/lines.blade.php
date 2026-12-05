@props(['items' => [], 'order' => null, 'currency' => '', 'price' => true])
@php
    $fqLines = $items !== [] ? array_values($items) : [null];
    $fqLast = count($fqLines) - 1;
    $fqMoney = fn ($v, $code) => $code !== '' ? \App\Support\Money::foreign((float) $v, $code) : \App\Support\Money::base((float) $v);
@endphp
@foreach($fqLines as $fqI => $it)
    @php
        $itOwn = $it && empty($it['image']);
        $itImg = $it ? ($itOwn ? \App\Support\CatalogImages::urlFor($it['sku'] ?? '') : $it['image']) : null;
        $itZoom = $itOwn && $itImg ? \App\Support\CatalogImages::urlFor($it['sku'] ?? '', \App\Services\Media\ImageCache::PREVIEW) : null;
        $itName = ($it['name'] ?? '') !== '' ? (string) $it['name'] : 'Unnamed product';
        $itPrice = $it['price'] ?? $it['item_price'] ?? null;
        $itOf = $it['price_of'] ?? null;
        $itCode = (string) ($it['currency'] ?? $currency);
        $itSku = trim((string) ($it['sku'] ?? ''));
        $itNote = trim((string) ($it['note'] ?? ''));
    @endphp
    <tr @class(['fq-line', 'is-last' => $fqI === $fqLast])>
        <td class="fq-col-items">
            @if($it === null)
                <span class="rowsub">No items recorded</span>
            @else
                <div class="fq-item">
                    @if($itImg)
                        <button type="button" class="thumb-zoom fq-pic" aria-label="Show a larger picture of {{ $itName }}" data-zoom-name="{{ $itName }}"@if($itZoom && $itZoom !== $itImg) data-zoom-src="{{ $itZoom }}"@endif><img class="thumb" src="{{ $itImg }}" alt="" loading="lazy" decoding="async" width="86" height="86"></button>
                    @else
                        <span class="thumb thumb--none"><x-ui.icon name="box" /></span>
                    @endif
                    <span class="fq-item__text">
                        <span class="fq-item__name">{{ $itName }}</span>
                        <span class="fq-item__meta">
                            @if($itSku !== '')
                                <span class="fq-fact"><span class="fq-fact__key">SKU:</span> <span class="mono">{{ $itSku }}</span></span>
                            @endif
                            <x-fulfillment.variation :sku="$it['sku'] ?? null" :fallback="$it['variation'] ?? null" :order="$order" :name="$it['name'] ?? null" />
                        </span>
                        @if($itNote !== '')<span class="rowsub">{{ $itNote }}</span>@endif
                    </span>
                </div>
            @endif
        </td>
        <td class="num fq-col-qty">@if($it)<span class="mono fq-qty">&times;{{ max(1, (int) ($it['quantity'] ?? 1)) }}</span>@endif</td>
        @if($price)
            <td class="num fq-col-price">
                @if($itPrice !== null && $itPrice !== '' && is_numeric($itPrice))
                    <span class="mono">{{ $fqMoney($itPrice, $itCode) }}</span>
                    @if($itOf !== null && is_numeric($itOf))<span class="rowsub">of <span class="mono">{{ $fqMoney($itOf, $itCode) }}</span></span>@endif
                @endif
            </td>
        @endif
        @if($fqI === 0){{ $slot }}@endif
    </tr>
@endforeach

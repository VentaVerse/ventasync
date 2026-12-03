@props(['rows' => [], 'check' => false, 'trail' => ['chp-chanid', 'chp-sync', 'col-menu']])

@foreach($rows as $vr)
    @php
        $vrName = trim((string) ($vr->variation_value_name ?? ''));
        $vrSku = trim((string) ($vr->sku ?? ''));
        $vrQty = $vr->quantity ?? null;
        $vrPrice = (float) ($vr->absolute_price ?? 0);
        $vrImg = trim((string) ($vr->option_image ?? ''));
        $vrSrc = $vrImg !== '' ? \App\Services\Media\ImageCache::url($vrImg) : '';
        $vrSold = isset($vr->sold_here) ? (bool) $vr->sold_here : null;
        $vrDotLabel = $vrSold ? 'Sold on this store' : (($vr->missing_here ?? false) ? 'Not on this store' : 'Switched off on this store');
    @endphp
    <tr class="is-child cc-var-row">
        @if($check)
            <td class="col-check"></td>
        @endif
        <td class="chp-id hide-phone"></td>

        <td data-label="Variation">
            <div class="pname pname--child">
                <span class="pname__tree" aria-hidden="true"></span>
                @if($vrSrc)<img class="thumb" src="{{ $vrSrc }}" alt="" loading="lazy" decoding="async" width="36" height="36" data-thumb>@endif
                <span class="pname__text">
                    <span class="pname__name">{{ $vrName !== '' ? $vrName : 'Unnamed variation' }}</span>
                    @if($vrSku !== '')<span class="pname__sub"><span class="mono">{{ $vrSku }}</span></span>@endif
                </span>
            </div>
        </td>

        <td class="num chp-qty" data-label="Stock">
            @if(!is_null($vrQty))<span class="mono">{{ (int) $vrQty }}</span>@endif
        </td>

        <td class="num chp-price hide-phone" data-label="Price">
            @if($vrPrice > 0)<span class="mono"><x-money :php="$vrPrice" /></span>@endif
        </td>

        @foreach($trail as $vrClass)
            <td class="{{ $vrClass }}">@if(str_contains($vrClass, 'sync') && ! is_null($vrSold))<span class="chp-dot chp-dot--{{ $vrSold ? 'on' : 'off' }}" role="img" aria-label="{{ $vrDotLabel }}"></span>@endif</td>
        @endforeach
    </tr>
@endforeach

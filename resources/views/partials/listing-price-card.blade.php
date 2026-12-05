@php
    $ownPrice = old('price', $price ?? '');
@endphp
<section class="sheet card" data-filled-scope="markup_percent markup_fixed" aria-labelledby="{{ $id }}-price-title">
    <div class="sheet__head">
        <h2 class="sheet__title" id="{{ $id }}-price-title">Price rule</h2>
        <x-channel.filled-mark :listing="$listing ?? null" key="markup" />
    </div>
    <div class="stack">
        @unless($hasVariations)
            <x-ui.input name="price" id="{{ $id }}-price" label="Price" mono num type="number" step="0.01" min="0" data-own-price :value="$ownPrice" placeholder="{{ number_format((float) $corePrice, 2, '.', '') }}" :disabled="! $canManage" />
        @endunless
        <div class="chp-grid2">
            <x-ui.input name="markup_percent" id="{{ $id }}-markup-pct" label="Percent added" mono num type="number" step="0.01" min="0" data-markup-percent :value="old('markup_percent', $markupPercent ?? '')" placeholder="0" :disabled="! $canManage" />
            <x-ui.input name="markup_fixed" id="{{ $id }}-markup-fixed" label="Fixed amount added" mono num type="number" step="0.01" min="0" data-markup-fixed :value="old('markup_fixed', $markupFixed ?? '')" placeholder="0" :disabled="! $canManage" />
        </div>
        <div class="kvs chp-total" data-running-total data-base-price="{{ (float) $corePrice }}">
            <div class="kv"><span>Price on {{ $storeName }} after push</span><span class="mono chp-total__v" data-total-value><x-money :php="(float) $pushPrice" /></span></div>
            <div class="kv"><span class="ink-3">Catalog price</span><span class="mono ink-3"><x-money :php="(float) $corePrice" /></span></div>
        </div>
    </div>
</section>

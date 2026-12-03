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
            <x-channel.field label="Price" for="{{ $id }}-price" name="price">
                <x-channel.input id="{{ $id }}-price" name="price" type="number" step="0.01" min="0"
                            class="mono num" data-own-price
                            :value="$ownPrice"
                            placeholder="{{ number_format((float) $corePrice, 2, '.', '') }}"
                            :disabled="! $canManage" />
            </x-channel.field>
        @endunless
        <div class="chp-grid2">
            <x-channel.field label="Percent added" for="{{ $id }}-markup-pct" name="markup_percent">
                <x-channel.input id="{{ $id }}-markup-pct" name="markup_percent" type="number" step="0.01" min="0"
                            class="mono num" data-markup-percent
                            :value="old('markup_percent', $markupPercent ?? '')"
                            placeholder="0"
                            :disabled="! $canManage" />
            </x-channel.field>
            <x-channel.field label="Fixed amount added" for="{{ $id }}-markup-fixed" name="markup_fixed">
                <x-channel.input id="{{ $id }}-markup-fixed" name="markup_fixed" type="number" step="0.01" min="0"
                            class="mono num" data-markup-fixed
                            :value="old('markup_fixed', $markupFixed ?? '')"
                            placeholder="0"
                            :disabled="! $canManage" />
            </x-channel.field>
        </div>
        <div class="kvs chp-total" data-running-total data-base-price="{{ (float) $corePrice }}">
            <div class="kv"><span>Price on {{ $storeName }} after push</span><span class="mono chp-total__v" data-total-value><x-money :php="(float) $pushPrice" /></span></div>
            <div class="kv"><span class="ink-3">Catalog price</span><span class="mono ink-3"><x-money :php="(float) $corePrice" /></span></div>
        </div>
    </div>
</section>

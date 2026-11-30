@php
    $ownPrice = old('price', $price ?? '');
@endphp
<section class="fm-section" data-filled-scope="markup_percent markup_fixed">
    <div class="fm-section__head">
        <h2 class="fm-section__title">Price rule</h2>
        <x-channel.filled-mark :listing="$listing ?? null" key="markup" />
    </div>
    @unless($hasVariations)
        <div class="fm-fields">
            <x-blotter.field label="Price" for="{{ $id }}-price" name="price">
                <x-blotter.input id="{{ $id }}-price" name="price" type="number" step="0.01" min="0"
                            class="fm-input--num" data-own-price
                            :value="$ownPrice"
                            placeholder="{{ number_format((float) $corePrice, 2, '.', '') }}"
                            :disabled="! $canManage" />
            </x-blotter.field>
        </div>
    @endunless
    <div class="fm-fields fm-fields--2">
        <x-blotter.field label="Percent added" for="{{ $id }}-markup-pct" name="markup_percent">
            <x-blotter.input id="{{ $id }}-markup-pct" name="markup_percent" type="number" step="0.01" min="0"
                        class="fm-input--num" data-markup-percent
                        :value="old('markup_percent', $markupPercent ?? '')"
                        placeholder="0"
                        :disabled="! $canManage" />
        </x-blotter.field>
        <x-blotter.field label="Fixed amount added" for="{{ $id }}-markup-fixed" name="markup_fixed">
            <x-blotter.input id="{{ $id }}-markup-fixed" name="markup_fixed" type="number" step="0.01" min="0"
                        class="fm-input--num" data-markup-fixed
                        :value="old('markup_fixed', $markupFixed ?? '')"
                        placeholder="0"
                        :disabled="! $canManage" />
        </x-blotter.field>
    </div>
    <div class="cl-total" data-running-total data-base-price="{{ (float) $corePrice }}">
        <span class="cl-total__k">Price on {{ $storeName }} after push</span>
        <span class="cl-total__v" data-total-value><x-money :php="(float) $pushPrice" /></span>
        <span class="cl-total__note">Catalog price <x-money :php="(float) $corePrice" /></span>
    </div>
</section>

{{-- The General tab: brand, name, SKU and the description. The brand box searches the brands
     and offers to add one it does not find; its pick goes in brand_id. --}}
@php
    $brandError = $errors->first('brand_name') ?: ($errors->first('brand_id') ?: null);
    $descError = $errors->first('description') ?: null;
@endphp
<section class="sheet" aria-labelledby="product-main-title">
    <div class="sheet__head"><h2 class="sheet__title" id="product-main-title">Product</h2></div>
    <div class="grid grid--2">
        <x-ui.field for="brand_search" label="Brand" help="Type to search, then pick from the list. Used on listings." :error="$brandError" error-id="brand_search-error">
            <div class="fm-ta">
                <input class="input" id="brand_search" name="brand_name" autocomplete="off" placeholder="Search brands"
                    value="{{ old('brand_name', $creating ? '' : ($brandName ?? '')) }}"
                    @if ($brandError) aria-invalid="true" aria-describedby="brand_search-error" @endif>
                <input type="hidden" name="brand_id" id="brand_id" value="{{ old('brand_id', $creating ? 0 : $product->brand_id) }}">
                <div class="fm-ta__list" id="brand_list"></div>
            </div>
        </x-ui.field>
        <div></div>
        <div class="span-all">
            <x-ui.input name="name" id="product_name" label="Name" required
                :value="$creating ? null : html_entity_decode($product->name ?? '')" />
        </div>
        <x-ui.input name="sku" id="f-sku" label="SKU" mono required
            help="How imports, stock pushes and link repair recognize this product."
            :value="$creating ? null : $product->sku" />
        <x-ui.field class="span-all" for="f-description" label="Description"
            help="Optional here. A marketplace with a minimum of its own says so when the listing is pushed."
            :error="$descError" error-id="f-description-error">
            <textarea class="input textarea wysiwyg" id="f-description" name="description" rows="8"
                @if ($descError) aria-invalid="true" aria-describedby="f-description-error" @endif>{{ old('description', $creating ? '' : $product->description) }}</textarea>
        </x-ui.field>
    </div>
</section>

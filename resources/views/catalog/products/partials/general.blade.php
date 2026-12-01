{{-- The General tab: Product (brand, name, SKU, description), then Price with the cost. The brand
     box searches the brands and offers to add one it does not find; its pick goes in brand_id. On a
     saved product the cost opens read only, as a purchase order sets it; Edit by hand unlocks it. --}}
@php
    $brandError = $errors->first('brand_name') ?: ($errors->first('brand_id') ?: null);
    $descError = $errors->first('description') ?: null;
    $symbol = \App\Support\Money::defaultSymbol();
    $costLocked = ! $creating;
    $costValue = fn (string $field) => $creating ? '0' : $trim($product->{$field} ?? 0);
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

<section class="sheet" aria-labelledby="product-price-title">
    <div class="sheet__head">
        <h2 class="sheet__title" id="product-price-title">Price</h2>
        @if ($costLocked)
            <div class="sheet__tools">
                <x-ui.button size="row" id="cost-override-btn">Edit by hand</x-ui.button>
            </div>
        @endif
    </div>
    @if ($costLocked)
        <p class="note pcost__lock" id="cost-lock-note">Cost is set when a purchase order is received.</p>
    @endif
    <div class="grid grid--4 pcost">
        <x-ui.input name="price" id="product_price" label="Selling price" inputmode="decimal" mono num required :prefix="$symbol"
            :value="$creating ? '0' : $trim($product->price)" />
        <x-ui.input name="cost_amount" id="cost_amount" label="Cost" help="A fixed amount per unit." inputmode="decimal" mono num :prefix="$symbol"
            :value="$costValue('cost_amount')" :readonly="$costLocked" :tabindex="$costLocked ? '-1' : null" />
        <x-ui.input name="cost_percentage" id="cost_percentage" label="Cost %" help="Share of the selling price." inputmode="decimal" mono num suffix="%"
            :value="$costValue('cost_percentage')" :readonly="$costLocked" :tabindex="$costLocked ? '-1' : null" />
        <x-ui.input name="cost_additional" id="cost_additional" label="Additional cost" help="Supplier shipping and the like." inputmode="decimal" mono num :prefix="$symbol"
            :value="$costValue('cost_additional')" :readonly="$costLocked" :tabindex="$costLocked ? '-1' : null" />
    </div>
    <input type="hidden" name="cost" id="product_cost" value="{{ old('cost', $costValue('cost')) }}">
    <dl class="figs">
        <div><dt>Unit cost</dt><dd class="mono" id="calc_unit">{{ number_format((float) $costValue('cost'), 2, '.', '') }}</dd></div>
        <div><dt>Profit</dt><dd class="mono" id="calc_profit">0.00</dd></div>
        <div><dt>Margin</dt><dd class="mono" id="calc_margin">0.00%</dd></div>
        <div><dt>Markup</dt><dd class="mono" id="calc_markup">0.00%</dd></div>
    </dl>
</section>

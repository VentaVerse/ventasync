{{-- The side panel: Status, Stock and Shipping, the same on every tab. With Variations the
     quantity is their total, worked out by the Variations grid and shown read only. --}}
@php
    $parcelIncomplete = ! $creating && (
        (float) ($product->weight ?? 0) <= 0 || (float) ($product->length ?? 0) <= 0
        || (float) ($product->width ?? 0) <= 0 || (float) ($product->height ?? 0) <= 0
    );
@endphp
<aside class="pform__side" aria-label="Status, stock and shipping">
    <section class="sheet card" aria-labelledby="product-status-title">
        <div class="sheet__head"><h2 class="sheet__title" id="product-status-title">Status</h2></div>
        <x-ui.switch name="status" label="Enabled" :checked="$creating ? true : (string) $product->status === '1'" />
        @error('status')<p class="field__error"><x-ui.icon name="alert" />{{ $message }}</p>@enderror
    </section>

    <section class="sheet card" aria-labelledby="product-stock-title">
        <div class="sheet__head">
            <h2 class="sheet__title" id="product-stock-title">Stock</h2>
            @unless ($creating)
                <a class="rowlink" href="{{ route('products.stock_history', $product->product_id) }}" data-stock-history>History</a>
            @endunless
        </div>
        <div class="stack">
            <div class="grid grid--2 grid--keep">
                <x-ui.input name="quantity" id="product_quantity" label="Quantity" inputmode="numeric" mono num
                    :value="$creating ? '0' : (string) $product->quantity" />
                <x-ui.input name="reorder_level" id="f-reorder-level" type="number" min="0" label="Reorder level" mono num
                    :value="$creating ? '0' : (string) ($product->reorder_level ?? 0)" />
            </div>
            @if ($stockBreakdown !== null)
                <p class="note note--under">{{ $stockBreakdown }}</p>
            @endif
        </div>
    </section>

    <section class="sheet card" aria-labelledby="product-shipping-title">
        <div class="sheet__head"><h2 class="sheet__title" id="product-shipping-title">Shipping</h2></div>
        @if ($parcelIncomplete)
            <p class="note pside__warn" role="status">This product is missing its weight or size.</p>
        @endif
        <div class="grid grid--2 grid--keep">
            @foreach (['weight' => ['Weight', '0.5'], 'length' => ['Length', '10'], 'width' => ['Width', '5'], 'height' => ['Height', '3']] as $field => [$label, $hint])
                <x-ui.input :name="$field" :id="'f-'.$field" :label="$label" inputmode="decimal" mono num required :placeholder="$hint"
                    :value="$creating ? '' : $trim($product->{$field} ?? '0')" />
            @endforeach
        </div>
    </section>
</aside>

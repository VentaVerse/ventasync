{{-- The Pricing tab: the selling price, then the cost as cost plus a share of the price plus an
     additional cost, with the unit cost, profit, margin and markup worked out as you type. On a
     saved product the cost opens read only, as a purchase order sets it; Edit by hand unlocks it. --}}
@php
    $symbol = \App\Support\Money::defaultSymbol();
    $costLocked = ! $creating;
    $costValue = fn (string $field) => $creating ? '0' : $trim($product->{$field} ?? 0);
@endphp
<section class="sheet" aria-labelledby="product-price-title">
    <div class="sheet__head"><h2 class="sheet__title" id="product-price-title">Price</h2></div>
    <div class="grid grid--4 price-grid">
        <x-ui.input name="price" id="product_price" label="Selling price" inputmode="decimal" mono num required :prefix="$symbol"
            :value="$creating ? '0' : $trim($product->price)" />
    </div>
</section>

<section class="sheet" aria-labelledby="product-cost-title">
    <div class="sheet__head">
        <h2 class="sheet__title" id="product-cost-title">Cost</h2>
        @if ($costLocked)
            <div class="sheet__tools">
                <x-ui.button size="row" id="cost-override-btn">Edit by hand</x-ui.button>
            </div>
        @endif
    </div>
    @if ($costLocked)
        <p class="note pcost__lock" id="cost-lock-note">Set when a purchase order is received.</p>
    @endif
    <div class="grid grid--4 pcost">
        <x-ui.input name="cost_amount" id="cost_amount" label="Cost" help="A fixed amount per unit." inputmode="decimal" mono num :prefix="$symbol"
            :value="$costValue('cost_amount')" :readonly="$costLocked" :tabindex="$costLocked ? '-1' : null" />
        <x-ui.input name="cost_percentage" id="cost_percentage" label="Cost %" help="Share of the selling price." inputmode="decimal" mono num suffix="%"
            :value="$costValue('cost_percentage')" :readonly="$costLocked" :tabindex="$costLocked ? '-1' : null" />
        <x-ui.input name="cost_additional" id="cost_additional" label="Additional cost" help="Supplier shipping and the like." inputmode="decimal" mono num :prefix="$symbol"
            :value="$costValue('cost_additional')" :readonly="$costLocked" :tabindex="$costLocked ? '-1' : null" />
        <x-ui.input name="cost" id="product_cost" label="Unit cost" help="Worked out for you when you save." mono num :prefix="$symbol"
            :value="$costValue('cost')" readonly tabindex="-1" />
    </div>
    <dl class="figs">
        <div><dt>Profit</dt><dd class="mono" id="calc_profit">0.00</dd></div>
        <div><dt>Margin</dt><dd class="mono" id="calc_margin">0.00%</dd></div>
        <div><dt>Markup</dt><dd class="mono" id="calc_markup">0.00%</dd></div>
    </dl>
</section>

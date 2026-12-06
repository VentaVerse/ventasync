{{-- The order's products with their cost, profit and margin, the sale totals as the table's foot,
     and the customer's note under them. The unit cost is edited in place by the manage tier. --}}
@php
    $lineImages = \App\Support\CatalogImages::forSkus($products->pluck('sku')->map(fn ($m) => trim((string) $m))->filter()->all());
    $feeCodes = array_column(\App\Services\Orders\ChannelFeeNormalizer::CODES, 0);
    $notSale = array_merge($feeCodes, ['total', 'escrow_amount', 'total_amount', 'partial_payment_total']);
    $totalRow = $orderTotals->firstWhere('code', 'total');
    $saleTotal = $totalRow ? (float) $totalRow->value : (float) $order->total;
    $saleTotalForeign = $dual
        ? ($totalRow ? \App\Services\OrderCurrencyService::toForeign($saleTotal, $orderRate) : $order->foreign_total)
        : null;
    $saleRows = $orderTotals->reject(fn ($ot) => in_array($ot->code, $notSale, true));
@endphp
<section class="sheet sheet--flush" aria-labelledby="order-products-title" data-panel="lines">
    <div class="sheet__head">
        <h2 class="sheet__title" id="order-products-title">Products</h2>
        @if ($canManageOrders && $products->contains(fn ($p) => ! $p->cost || (float) $p->cost == 0))
            <form method="POST" action="{{ route('orders.backfill_costs', $id) }}" class="sheet__tools">
                @csrf
                <x-ui.button size="row" type="submit">Fill missing costs from the catalog</x-ui.button>
            </form>
        @endif
    </div>
    @if ($products->isEmpty())
        <p class="note oview__none">No products on this order.</p>
    @endif
    <div class="tscroll">
        <table class="table otable">
            <caption class="sr-only">Products</caption>
            <thead>
                <tr>
                    <th>Product</th>
                    <th class="num">Price</th>
                    <th class="num">Quantity</th>
                    <th class="num">Total</th>
                    <th class="num" data-cost>Cost</th>
                    <th class="num" data-cost>Profit</th>
                    <th class="num" data-cost>Margin</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($products as $p)
                    @php
                        $catalogProduct = $catalogProducts[$p->order_product_id] ?? null;
                        $img = $lineImages[trim((string) $p->sku)] ?? ($catalogProduct ? trim((string) ($catalogProduct->image ?? '')) : '');
                        $imgSrc = $img !== '' ? \App\Services\Media\ImageCache::url($img) : '';
                        if ($imgSrc === '') {
                            $channelImg = trim($orderLineImages[$p->order_product_id] ?? '');
                            if ($channelImg !== '') { $imgSrc = $channelImg; }
                        }
                        $unitCost = (float) ($p->cost ?? 0);
                        $cogs = $unitCost * (int) $p->quantity;
                        $lineTotal = (float) $p->total;
                        $profit = $lineTotal - $cogs;
                        $margin = $lineTotal > 0 ? ($profit / $lineTotal * 100) : 0;
                        $markup = $cogs > 0 ? ($profit / $cogs * 100) : 0;
                        $costText = $unitCost > 0 ? \App\Support\Money::base($unitCost) : '-';
                    @endphp
                    <tr class="oline-ro">
                        <td>
                            <div class="pname">
                                @if ($imgSrc)
                                    <img class="thumb order-img" src="{{ $imgSrc }}" alt="" loading="lazy" decoding="async" width="36" height="36">
                                @else
                                    <span class="thumb thumb--none" aria-hidden="true"><x-ui.icon name="image" /></span>
                                @endif
                                <span class="pname__text">
                                    @if ($catalogProduct)
                                        <a class="oname" href="{{ route('products.edit', $catalogProduct->product_id) }}">{{ $p->name }}</a>
                                    @else
                                        <span class="oname">{{ $p->name }}</span>
                                    @endif
                                    <span class="osub">
                                        @foreach ($p->variations as $variation)
                                            <span class="note">{{ $variation->name }}: {{ $variation->value }}</span>
                                        @endforeach
                                        @if (trim((string) $p->sku) !== '')<span class="note mono">{{ $p->sku }}</span>@endif
                                    </span>
                                </span>
                            </div>
                        </td>
                        <td class="num" data-label="Price"><span class="mono"><x-money :php="$p->price" :foreign="$dual ? $p->foreign_price : null" :foreign-code="$order->currency_code" /></span></td>
                        <td class="num" data-label="Quantity"><span class="mono">{{ $p->quantity }}</span></td>
                        <td class="num" data-label="Total"><span class="mono"><x-money :php="$p->total" :foreign="$dual ? $p->foreign_total : null" :foreign-code="$order->currency_code" /></span></td>
                        <td class="num" data-cost data-label="Cost">
                            @if ($canManageOrders)
                                <button type="button" class="od-edit mono" data-edit="cost" data-op-id="{{ $p->order_product_id }}" data-cost="{{ $unitCost }}"
                                    aria-label="Edit unit cost, now {{ $unitCost > 0 ? \App\Support\Money::base($unitCost) : 'not set' }}">{{ $costText }}</button>
                            @else
                                <span class="mono">{{ $costText }}</span>
                            @endif
                            @if ($dual && $unitCost > 0)
                                <span class="money-secondary">{{ \App\Support\Money::foreign(\App\Services\OrderCurrencyService::toForeign($unitCost, $orderRate), $order->currency_code) }}</span>
                            @endif
                        </td>
                        <td class="num" data-cost data-label="Profit"><span @class(['mono', 'is-neg' => $unitCost > 0 && $profit < 0])>{{ $unitCost > 0 ? \App\Support\Money::base($profit) : '-' }}</span></td>
                        <td class="num" data-cost data-label="Margin">
                            <span @class(['mono', $unitCost > 0 ? $marginTone($margin) : null])>{{ $unitCost > 0 ? number_format($margin, 1).'%' : '-' }}</span>
                            @if ($unitCost > 0)<span class="note mono">{{ number_format($markup, 1) }}% markup</span>@endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot class="otot" data-panel="totals">
                @foreach ($saleRows as $ot)
                    <tr data-total="{{ $ot->code }}">
                        <th scope="row" colspan="3">{{ $ot->title }}</th>
                        <td class="num"><span class="mono"><x-money :php="$ot->value" :foreign="$dual ? \App\Services\OrderCurrencyService::toForeign((float) $ot->value, $orderRate) : null" :foreign-code="$order->currency_code" /></span></td>
                        <td class="otot__pad" colspan="3"></td>
                    </tr>
                @endforeach
                <tr data-total="total">
                    <th scope="row" colspan="3">{{ $totalRow->title ?? 'Total' }}</th>
                    <td class="num"><span class="mono"><x-money :php="$saleTotal" :foreign="$saleTotalForeign" :foreign-code="$order->currency_code" /></span></td>
                    <td class="otot__pad" colspan="3"></td>
                </tr>
            </tfoot>
        </table>
    </div>
    @if ($order->customer_note)
        <div class="onotes" data-panel="note">
            <p class="label">Customer note</p>
            <p class="note prewrap">{{ $order->customer_note }}</p>
        </div>
    @endif
</section>

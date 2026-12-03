@php
    $raw = is_array($order->raw ?? null) ? $order->raw : [];
    $status = $order->status ?? '';
    $orderId = $order->order_id ?? '';

    $created = $order->order_created_at ? $order->order_created_at->format('Y-m-d H:i') : null;
    $updated = $order->order_updated_at ? $order->order_updated_at->format('Y-m-d H:i') : null;

    $customer = (string)($raw['buyer_name'] ?? $raw['recipient_address']['name'] ?? $order->customer_name ?? '');
    $phone = (string)($raw['recipient_address']['phone_number'] ?? $raw['recipient_address']['phone'] ?? '');
    $receiverName = (string)($raw['recipient_address']['name'] ?? $raw['recipient_address']['full_name'] ?? $customer);
    $address = (string)($raw['recipient_address']['full_address'] ?? '');
    $city = (string)($raw['recipient_address']['city'] ?? '');
    $state = (string)($raw['recipient_address']['state'] ?? '');
    $zipcode = (string)($raw['recipient_address']['zipcode'] ?? $raw['recipient_address']['postal_code'] ?? '');
    $region = (string)($raw['recipient_address']['region_code'] ?? $raw['recipient_address']['region'] ?? '');
    $addrLine2 = trim(trim(trim($city . ' ' . $state) . ' ' . $zipcode) . ' ' . $region);

    $shipping = (string)($raw['shipping_provider'] ?? $raw['shipping_provider_name'] ?? '');
    $trackingNo = (string)($raw['tracking_number'] ?? '');
    if (!$shipping && !empty($raw['line_items'])) {
        $firstLi = $raw['line_items'][0] ?? [];
        $shipping = $firstLi['shipping_provider_name'] ?? '';
        $trackingNo = $firstLi['tracking_number'] ?? $trackingNo;
    }

    $payment = $raw['payment'] ?? [];
    $totalAmount = $payment['total_amount'] ?? $payment['product_total_amount'] ?? null;
    $shippingFee = $payment['shipping_fee'] ?? null;
    $sellerDiscount = $payment['seller_discount'] ?? $payment['seller_discount_total'] ?? null;
    $platformDiscount = $payment['platform_discount'] ?? $payment['platform_discount_total'] ?? null;

    $items = $order->products ?? collect();

    $hasParcel = in_array($status, ['AWAITING_COLLECTION', 'IN_TRANSIT', 'DELIVERED', 'COMPLETED'], true);

    $states = ['success' => 'good', 'warning' => 'warn', 'info' => 'info', 'danger' => 'bad', 'neutral' => 'neutral'];
    $statusState = $states[\App\Support\ChannelStatusTone::toneFor('tiktok.orders', $status)] ?? 'neutral';
    $statusLabel = \App\Support\ChannelStatusTone::labelFor('tiktok.orders', $status);

    $canManageTiktokOrders = auth()->user()?->hasPermission('manage_tiktok/order') ?? false;

    $currencyCode = (string) ($payment['currency'] ?? '');
    $money = fn ($amount) => $currencyCode !== ''
        ? \App\Support\Money::foreign((float) $amount, $currencyCode)
        : \App\Support\Money::base((float) $amount);

    $consolidated = [];
    foreach ($items as $it) {
        $cName = (string)($it->name ?? '');
        $cSku = (string)($it->sku ?? '');
        $cVariation = (string)($it->variation ?? '');
        $cVarNorm = mb_strtolower(trim($cVariation));
        if (in_array($cVarNorm, ['', 'blank', 'null', 'n/a', 'na', 'none', '-', '--', 'default'], true)) {
            $cVariation = '';
        }
        $cQty = (int)($it->quantity ?? 1);
        if ($cQty < 1) $cQty = 1;
        $key = mb_strtolower(trim($cSku)) . '|' . mb_strtolower(trim($cName)) . '|' . mb_strtolower(trim($cVariation));
        if (!isset($consolidated[$key])) {
            $consolidated[$key] = [
                'image' => (string)($it->image ?? ''),
                'name' => $cName,
                'sku' => $cSku,
                'variation' => $cVariation,
                'quantity' => $cQty,
                'item_price' => (float)($it->item_price ?? 0),
                'sale_price' => (float)($it->sale_price ?? 0),
            ];
        } else {
            $consolidated[$key]['quantity'] += $cQty;
            if (empty($consolidated[$key]['image']) && !empty($it->image)) {
                $consolidated[$key]['image'] = (string)$it->image;
            }
        }
    }

    $stamp = new \Illuminate\Support\HtmlString(
        ($status !== '' ? '<span class="badge badge--'.e($statusState).'">'.e($statusLabel).'</span>' : '')
        .($status !== '' && $created ? '<span aria-hidden="true">&middot;</span>' : '')
        .($created ? '<span>Created <span class="mono">'.e($created).'</span></span>' : '')
    );
@endphp
<x-channel.page :title="$orderId" :stamp="$stamp" :trail="[['Orders', route('ext.tiktok.orders.index')]]">
    @if($canManageTiktokOrders)
        <x-slot:actions>
            <x-ui.row-menu :label="'More actions for order '.$orderId" id="order-more">
                <x-ui.menu-item icon="history" :href="route('ext.tiktok.orders.show', ['id' => $order->id, 'refresh' => 1])">Refresh from TikTok</x-ui.menu-item>
            </x-ui.row-menu>
        </x-slot:actions>
    @endif
    @if($api_error ?? false)
        <x-slot:banners>
            <x-ui.banner state="warn"><strong>Could not refresh from TikTok.</strong> The figures below are the last ones synced.</x-ui.banner>
        </x-slot:banners>
    @endif

    <div id="tiktok-order-detail-page" class="pform pform--record pform--main-first pform--order oview cho">
        <div class="pform__main">
            <section class="sheet sheet--flush" aria-labelledby="cho-items-title" data-panel="items">
                <div class="sheet__head">
                    <h2 class="sheet__title" id="cho-items-title">Items</h2>
                    @if(!empty($consolidated))<span class="sheet__meta mono">{{ count($consolidated) }}</span>@endif
                </div>
                @if(empty($consolidated))
                    <p class="note oview__none">No items synced yet.</p>
                @else
                    <div class="tscroll">
                        <table class="table otable">
                            <caption class="sr-only">Items</caption>
                            <thead>
                                <tr>
                                    <th>Product</th>
                                    <th class="num">Quantity</th>
                                    <th class="num">Unit price</th>
                                    <th class="num">Sale price</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($consolidated as $ci)
                                    @php $itImg = $ci['image'] !== '' ? $ci['image'] : (string) (\App\Support\CatalogImages::urlFor($ci['sku'] ?? '') ?? ''); @endphp
                                    <tr>
                                        <td>
                                            <div class="pname">
                                                @if($itImg !== '')
                                                    <img class="thumb order-img" src="{{ $itImg }}" alt="" loading="lazy" decoding="async" width="36" height="36">
                                                @else
                                                    <span class="thumb thumb--none" aria-hidden="true"><x-ui.icon name="image" /></span>
                                                @endif
                                                <span class="pname__text">
                                                    <span class="oname">{{ $ci['name'] !== '' ? $ci['name'] : 'Unnamed product' }}</span>
                                                    <span class="osub">
                                                        @if(trim($ci['sku']) !== '')<span class="note mono">{{ $ci['sku'] }}</span>@endif
                                                        <x-fulfillment.variation :sku="$ci['sku']" :fallback="$ci['variation']" :order="$order->sales_order_id" />
                                                    </span>
                                                </span>
                                            </div>
                                        </td>
                                        <td class="num" data-label="Quantity"><span class="mono">{{ $ci['quantity'] }}</span></td>
                                        <td class="num" data-label="Unit price">@if($ci['item_price'] > 0)<span class="mono">{{ $money($ci['item_price']) }}</span>@else<span class="ink-3">-</span>@endif</td>
                                        <td class="num" data-label="Sale price">@if($ci['sale_price'] > 0)<span class="mono">{{ $money($ci['sale_price']) }}</span>@else<span class="ink-3">-</span>@endif</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>

            <section class="sheet" aria-labelledby="cho-income-title" data-panel="income">
                <div class="sheet__head">
                    <h2 class="sheet__title" id="cho-income-title">{{ $breakdown?->title ?? 'Order income' }}</h2>
                    @if($order->payout_status)
                        <div class="sheet__tools">
                            @if($order->paid_at)<span class="sheet__meta">Paid out {{ $order->paid_at->format('M d, Y') }}</span>@endif
                            <x-ui.badge :state="$order->payout_status === 'Paid' ? 'good' : 'warn'">{{ $order->payout_status }}</x-ui.badge>
                        </div>
                    @endif
                </div>
                @if($breakdown)
                    @include('partials.order-breakdown', ['breakdown' => $breakdown, 'currency' => $breakdownCurrency])
                @else
                    <p class="note">TikTok has not settled this order yet.</p>
                @endif
            </section>

            <section class="sheet" aria-label="What TikTok returned">
                <details class="ch-fold cho-json">
                    <summary>Show the JSON TikTok returned</summary>
                    <pre class="ch-pre">{{ json_encode($raw, JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE) }}</pre>
                </details>
            </section>
        </div>

        <aside class="pform__side" aria-label="Order details">
            <section class="sheet card" aria-labelledby="cho-customer-title" data-panel="customer">
                <div class="sheet__head"><h2 class="sheet__title" id="cho-customer-title">Customer</h2></div>
                <p class="note note--ink">{{ $customer !== '' ? $customer : 'Not recorded' }}</p>
                <div class="cho-addr">
                    <span class="label">Delivery address</span>
                    @if($receiverName !== '')<p class="note note--ink">{{ $receiverName }}</p>@endif
                    @if($phone !== '')<p class="note mono">{{ $phone }}</p>@endif
                    <p class="note">{{ $address !== '' ? $address : 'Not recorded' }}</p>
                    @if($addrLine2 !== '')<p class="note">{{ $addrLine2 }}</p>@endif
                </div>
            </section>

            <section class="sheet card" aria-labelledby="cho-payment-title" data-panel="payment">
                <div class="sheet__head"><h2 class="sheet__title" id="cho-payment-title">Payment</h2></div>
                @if(!$totalAmount && !$shippingFee && !$sellerDiscount && !$platformDiscount)
                    <p class="note">No payment figures from TikTok yet.</p>
                @else
                    <div class="kvs">
                        @if($totalAmount)
                            <div class="kv cho-strong"><span>Order total</span><span class="mono">{{ $money($totalAmount) }}</span></div>
                        @endif
                        @if($shippingFee)
                            <div class="kv"><span>Shipping fee</span><span class="mono">{{ $money($shippingFee) }}</span></div>
                        @endif
                        @if($sellerDiscount)
                            <div class="kv"><span>Seller discount</span><span class="mono is-neg">-{{ $money(abs((float) $sellerDiscount)) }}</span></div>
                        @endif
                        @if($platformDiscount)
                            <div class="kv"><span>Platform discount</span><span class="mono is-neg">-{{ $money(abs((float) $platformDiscount)) }}</span></div>
                        @endif
                    </div>
                @endif
            </section>

            <section class="sheet card" aria-labelledby="cho-shipping-title" data-panel="shipping">
                <div class="sheet__head"><h2 class="sheet__title" id="cho-shipping-title">Shipping</h2></div>
                <div class="kvs">
                    <div class="kv"><span>Courier</span><span>{{ $shipping !== '' ? $shipping : 'Not recorded' }}</span></div>
                    <div class="kv"><span>Tracking</span><span @class(['mono' => $trackingNo !== ''])>{{ $trackingNo !== '' ? $trackingNo : 'Not recorded' }}</span></div>
                </div>
                @if($hasParcel)
                    <div class="cho-acts">
                        <x-ui.button size="row" icon="receipt" :href="route('ext.tiktok.orders.awb', $order->id)" target="_blank" rel="noopener">Print waybill</x-ui.button>
                        <x-ui.button size="row" icon="truck" class="btnTtTracking" data-url="{{ route('ext.tiktok.orders.tracking', $order->id) }}">Tracking</x-ui.button>
                    </div>
                @endif
            </section>

            <section class="sheet card" aria-labelledby="cho-order-title" data-panel="order">
                <div class="sheet__head"><h2 class="sheet__title" id="cho-order-title">Order</h2></div>
                <div class="kvs">
                    <div class="kv"><span>Created</span><span @class(['mono' => $created])>{{ $created ?? 'Not recorded' }}</span></div>
                    <div class="kv"><span>Updated</span><span @class(['mono' => $updated])>{{ $updated ?? 'Not recorded' }}</span></div>
                    <div class="kv"><span>Sales order</span><span>@if($order->sales_order_id)<a class="ocard__link mono" href="{{ url('/sales/orders/' . $order->sales_order_id) }}">{{ $order->sales_order_id }}</a>@else<span class="ink-3">Not created</span>@endif</span></div>
                </div>
            </section>
        </aside>
    </div>

    @include('ext-tiktok::orders._modals')
</x-channel.page>

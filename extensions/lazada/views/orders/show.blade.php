@php
    $raw = is_array($order->raw ?? null) ? $order->raw : [];
    $detail = is_array($detail ?? null) ? $detail : [];

    $status = $order->status ?? ($detail['statuses'] ?? $detail['status'] ?? $raw['statuses'] ?? $raw['status'] ?? '');
    if (is_array($status)) { $status = implode(', ', $status); }
    $status = is_string($status) ? $status : '';

    $created = $order->order_created_at ? $order->order_created_at->format('Y-m-d H:i') : ($detail['created_at'] ?? $raw['created_at'] ?? $raw['createdAt'] ?? $raw['created_time'] ?? null);
    $updated = $order->order_updated_at ? $order->order_updated_at->format('Y-m-d H:i') : ($detail['updated_at'] ?? $raw['updated_at'] ?? $raw['updatedAt'] ?? $raw['update_time'] ?? null);

    $customer = (string)($detail['customer_name'] ?? $detail['customer_first_name'] ?? $detail['buyer_name'] ?? $raw['customer_name'] ?? $raw['customer_first_name'] ?? $raw['buyer_name'] ?? '');

    $addr = $detail['address_shipping'] ?? $raw['address_shipping'] ?? $detail['shipping_address'] ?? $raw['shipping_address'] ?? [];
    if (!is_array($addr)) $addr = [];

    $receiverName = (string)($addr['first_name'] ?? $addr['customer_name'] ?? $detail['receiver_name'] ?? '');
    if ($receiverName === '') { $receiverName = $customer; }

    $phone = (string)($addr['phone'] ?? $addr['phone2'] ?? '');
    $address1 = (string)($addr['address1'] ?? $addr['address'] ?? '');
    $address2 = (string)($addr['address2'] ?? '');
    $city = (string)($addr['city'] ?? '');
    $province = (string)($addr['province'] ?? $addr['state'] ?? '');
    $postcode = (string)($addr['post_code'] ?? $addr['postcode'] ?? '');
    $country = (string)($addr['country'] ?? '');
    $addrLine3 = trim(trim($city . ' ' . $province) . ' ' . $postcode . ' ' . $country);

    $courier = $detail['shipping_provider'] ?? $detail['shipping_provider_type'] ?? $detail['shipping_provider_name'] ?? $raw['shipping_provider'] ?? $raw['shipping_provider_type'] ?? $raw['shipping_provider_name'] ?? null;
    if (is_array($courier)) $courier = implode(', ', $courier);
    $courier = is_string($courier) ? trim($courier) : '';

    $tracking = $detail['tracking_code'] ?? $detail['tracking_number'] ?? $raw['tracking_code'] ?? $raw['tracking_number'] ?? null;
    if (is_array($tracking)) $tracking = implode(', ', $tracking);
    $tracking = is_string($tracking) ? trim($tracking) : '';

    $items = $order->products ?? collect();

    $fees = is_array($order->fees ?? null) ? $order->fees : [];
    $hasFees = !empty($fees) && !empty(array_filter($fees, fn($v) => !is_array($v) && $v != 0));

    if (($courier === '' || $tracking === '') && $items->count() > 0) {
        foreach ($items as $_it) {
            $_ir = is_array($_it->raw ?? null) ? $_it->raw : [];
            if ($courier === '') {
                $_c = $_ir['shipping_provider'] ?? ($_ir['shipment_provider'] ?? '');
                if (is_string($_c) && trim($_c) !== '') $courier = trim($_c);
            }
            if ($tracking === '') {
                $_t = $_ir['tracking_code'] ?? ($_ir['tracking_code_pre'] ?? '');
                if (is_string($_t) && trim($_t) !== '') $tracking = trim($_t);
            }
            if ($courier !== '' && $tracking !== '') break;
        }
    }

    $states = ['success' => 'good', 'warning' => 'warn', 'info' => 'info', 'danger' => 'bad', 'neutral' => 'neutral'];
    $statusState = $states[\App\Support\ChannelStatusTone::toneFor('lazada.orders', $status)] ?? 'neutral';
    $statusLabel = \App\Support\ChannelStatusTone::labelFor('lazada.orders', $status);

    $canManageLazadaOrders = auth()->user()?->hasPermission('manage_lazada/order') ?? false;

    $currencyCode = (string) ($raw['currency'] ?? ($detail['currency'] ?? ''));
    $money = fn ($amount) => $currencyCode !== ''
        ? \App\Support\Money::foreign((float) $amount, $currencyCode)
        : \App\Support\Money::base((float) $amount);

    $consolidated = [];
    foreach ($items as $it) {
        $ir = is_array($it->raw ?? null) ? $it->raw : [];
        $img = (string)($it->image ?? ($ir['product_main_image'] ?? $ir['image'] ?? ''));
        $name = (string)($it->name ?? ($ir['name'] ?? $ir['product_name'] ?? ''));
        $sku = (string)($it->sku ?? ($ir['seller_sku'] ?? $ir['SellerSku'] ?? $ir['Sku'] ?? ''));
        $variation = (string)($it->variation ?? ($ir['variation'] ?? ''));
        $qty = (int)($it->quantity ?? ($ir['quantity'] ?? 1));
        if ($qty < 1) $qty = 1;
        $orderItemId = (string)($it->order_item_id ?? ($ir['order_item_id'] ?? $ir['orderItemId'] ?? ''));
        $itemPrice = (float)($it->item_price ?? ($ir['item_price'] ?? ($ir['price'] ?? 0)));
        $paidPrice = (float)($it->paid_price ?? ($ir['paid_price'] ?? $itemPrice));

        $groupKey = $sku . '||' . $name . '||' . $variation;

        if (isset($consolidated[$groupKey])) {
            $consolidated[$groupKey]['qty'] += $qty;
            $consolidated[$groupKey]['paid_total'] += $paidPrice;
            $consolidated[$groupKey]['order_item_ids'][] = $orderItemId;
        } else {
            $consolidated[$groupKey] = [
                'img' => $img,
                'name' => $name,
                'sku' => $sku,
                'variation' => $variation,
                'qty' => $qty,
                'unit_price' => $itemPrice,
                'paid_total' => $paidPrice,
                'order_item_ids' => [$orderItemId],
            ];
        }
    }

    $itemFees = [];
    foreach ($items as $it) {
        $ir = is_array($it->raw ?? null) ? $it->raw : [];
        $iName = (string)($it->name ?? ($ir['name'] ?? ($ir['product_name'] ?? '')));
        $iSku = (string)($it->sku ?? ($ir['seller_sku'] ?? ($ir['SellerSku'] ?? '')));
        $iItemPrice = (float)($ir['item_price'] ?? ($ir['price'] ?? 0));
        $iPaidPrice = (float)($ir['paid_price'] ?? 0);
        $iShipping = (float)($ir['shipping_amount'] ?? ($ir['shipping_fee_original'] ?? 0));
        $iVoucherSeller = (float)($ir['voucher_seller'] ?? 0);
        $iVoucherPlatform = (float)($ir['voucher_platform'] ?? 0);
        $iShipDiscSeller = (float)($ir['shipping_fee_discount_seller'] ?? 0);
        $iShipDiscPlatform = (float)($ir['shipping_fee_discount_platform'] ?? 0);
        $iWallet = (float)($ir['wallet_credits'] ?? 0);
        $iShipService = (float)($ir['shipping_service_cost'] ?? 0);
        $iStatus = (string)($ir['status'] ?? ($it->status ?? ''));
        $iOrderItemId = (string)($it->order_item_id ?? ($ir['order_item_id'] ?? ''));

        $hasData = ($iItemPrice != 0 || $iPaidPrice != 0 || $iVoucherSeller != 0 || $iVoucherPlatform != 0 || $iShipService != 0);
        if ($hasData) {
            $itemFees[] = [
                'name' => $iName,
                'sku' => $iSku,
                'order_item_id' => $iOrderItemId,
                'item_price' => $iItemPrice,
                'paid_price' => $iPaidPrice,
                'shipping' => $iShipping,
                'voucher_seller' => $iVoucherSeller,
                'voucher_platform' => $iVoucherPlatform,
                'ship_disc_seller' => $iShipDiscSeller,
                'ship_disc_platform' => $iShipDiscPlatform,
                'wallet' => $iWallet,
                'ship_service' => $iShipService,
                'status' => $iStatus,
            ];
        }
    }

    $trxLines = $fees['transaction_lines'] ?? [];

    $stamp = new \Illuminate\Support\HtmlString(
        ($status !== '' ? '<span class="badge badge--'.e($statusState).'">'.e($statusLabel).'</span>' : '')
        .($status !== '' && $created ? '<span aria-hidden="true">&middot;</span>' : '')
        .($created ? '<span>Created <span class="mono">'.e($created).'</span></span>' : '')
    );
@endphp
<x-channel.page :title="$order->order_id" :stamp="$stamp" :trail="[['Orders', route('ext.lazada.orders.index')]]">
    @if($canManageLazadaOrders)
        <x-slot:actions>
            <x-ui.row-menu :label="'More actions for order '.$order->order_id" id="order-more">
                <x-ui.menu-item icon="history" :href="route('ext.lazada.orders.show', ['orderId' => $order->order_id, 'refresh' => 1])">Refresh from Lazada</x-ui.menu-item>
            </x-ui.row-menu>
        </x-slot:actions>
    @endif
    @if($api_error || $api_items_synced)
        <x-slot:banners>
            @if($api_error)
                <x-ui.banner state="warn"><strong>Could not refresh from Lazada.</strong> The figures below are the last ones synced.</x-ui.banner>
            @endif
            @if($api_items_synced)
                <x-ui.banner state="good">Order items refreshed.</x-ui.banner>
            @endif
        </x-slot:banners>
    @endif

    <div id="lazada-order-detail-page" class="pform pform--record pform--main-first pform--order oview cho">
        <div class="pform__main">
            <section class="sheet sheet--flush" aria-labelledby="cho-items-title" data-panel="items">
                <div class="sheet__head">
                    <h2 class="sheet__title" id="cho-items-title">Items</h2>
                    @if($items->count())<span class="sheet__meta mono">{{ count($consolidated) }}</span>@endif
                </div>
                @if($items->count() === 0)
                    <p class="note oview__none">No items synced yet. Items will be fetched on the next order sync.</p>
                @else
                    <div class="tscroll">
                        <table class="table otable">
                            <caption class="sr-only">Items</caption>
                            <thead>
                                <tr>
                                    <th>Product</th>
                                    <th class="num">Quantity</th>
                                    <th class="num">Unit price</th>
                                    <th class="num">Paid</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($consolidated as $ci)
                                    @php
                                        $ciIds = array_filter($ci['order_item_ids']);
                                        $itImg = $ci['img'] !== '' ? $ci['img'] : (string) (\App\Support\CatalogImages::urlFor($ci['sku'] ?? '') ?? '');
                                    @endphp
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
                                                    @if(!empty($ciIds))
                                                        <span class="note">Order item {{ count($ciIds) === 1 ? 'id' : 'ids' }} <span class="mono">{{ implode(', ', $ciIds) }}</span></span>
                                                    @endif
                                                </span>
                                            </div>
                                        </td>
                                        <td class="num" data-label="Quantity"><span class="mono">{{ $ci['qty'] }}</span></td>
                                        <td class="num" data-label="Unit price">@if($ci['unit_price'] > 0)<span class="mono">{{ $money($ci['unit_price']) }}</span>@else<span class="ink-3">-</span>@endif</td>
                                        <td class="num" data-label="Paid">@if($ci['paid_total'] > 0)<span class="mono">{{ $money($ci['paid_total']) }}</span>@else<span class="ink-3">-</span>@endif</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif

                @if(!empty($itemFees) && $hasFees)
                    <div class="cho-pad">
                        <details class="odisc">
                            <summary><x-ui.icon name="chevron-down" />Price breakdown by order item ({{ count($itemFees) }})</summary>
                            @foreach($itemFees as $if)
                                <div class="cho-break">
                                    <div class="cho-break__head">
                                        <strong>{{ $if['name'] !== '' ? $if['name'] : 'Unnamed product' }}</strong>
                                        @if($if['sku'] !== '')<span class="note mono">{{ $if['sku'] }}</span>@endif
                                        @if($if['order_item_id'] !== '')<span class="note mono">{{ $if['order_item_id'] }}</span>@endif
                                        @if($if['status'] !== '')
                                            <x-ui.badge :state="$states[\App\Support\ChannelStatusTone::toneFor('lazada.orders', $if['status'])] ?? 'neutral'">{{ \App\Support\ChannelStatusTone::labelFor('lazada.orders', $if['status']) }}</x-ui.badge>
                                        @endif
                                    </div>
                                    <div class="kvs cho-grid">
                                        <div class="kv"><span>Item price</span><span @class(['mono' => $if['item_price']])>{{ $if['item_price'] ? $money($if['item_price']) : 'Not recorded' }}</span></div>
                                        <div class="kv"><span>Paid price</span><span @class(['mono' => $if['paid_price']])>{{ $if['paid_price'] ? $money($if['paid_price']) : 'Not recorded' }}</span></div>
                                        <div class="kv"><span>Voucher (seller)</span><span @class(['mono is-neg' => $if['voucher_seller']])>{{ $if['voucher_seller'] ? '-' . $money(abs($if['voucher_seller'])) : 'None' }}</span></div>
                                        <div class="kv"><span>Voucher (platform)</span><span @class(['mono is-neg' => $if['voucher_platform']])>{{ $if['voucher_platform'] ? '-' . $money(abs($if['voucher_platform'])) : 'None' }}</span></div>
                                        <div class="kv"><span>Shipping</span><span @class(['mono' => $if['shipping']])>{{ $if['shipping'] ? $money($if['shipping']) : 'None' }}</span></div>
                                        <div class="kv"><span>Shipping service cost</span><span @class(['mono is-neg' => $if['ship_service']])>{{ $if['ship_service'] ? '-' . $money(abs($if['ship_service'])) : 'None' }}</span></div>
                                    </div>
                                </div>
                            @endforeach
                        </details>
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
                    <p class="note">Lazada has not settled this order yet.</p>
                @endif
            </section>

            @if(!empty($trxLines) && $hasFees)
                <section class="sheet sheet--flush" aria-labelledby="cho-fees-title" data-panel="fees">
                    <div class="sheet__head">
                        <h2 class="sheet__title" id="cho-fees-title">Lazada platform fees</h2>
                        <span class="sheet__meta mono">{{ count($trxLines) }}</span>
                    </div>
                    <div class="tscroll">
                        <table class="table">
                            <caption class="sr-only">Lazada platform fees</caption>
                            <thead><tr><th>Fee</th><th>SKU</th><th class="num">Amount</th><th>Date</th></tr></thead>
                            <tbody>
                                @foreach($trxLines as $tl)
                                    <tr>
                                        <td>
                                            {{ $tl['fee_name'] ?: ('Fee type ' . $tl['fee_type']) }}
                                            @if($tl['fee_type'] && $tl['fee_name'])<span class="note mono cho-sub-line">Type {{ $tl['fee_type'] }}</span>@endif
                                        </td>
                                        <td><span class="mono">{{ $tl['sku'] ?: ($tl['order_item_id'] ?: 'Not recorded') }}</span></td>
                                        <td class="num"><span @class(['mono', 'is-neg' => $tl['amount'] < 0])>{{ $tl['amount'] < 0 ? '-' : '' }}{{ $money(abs($tl['amount'])) }}</span></td>
                                        <td><span class="mono">{{ $tl['transaction_date'] ?: 'Not recorded' }}</span></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </section>
            @endif

            <section class="sheet" aria-label="What Lazada returned">
                <details class="ch-fold cho-json">
                    <summary>Show the JSON Lazada returned</summary>
                    <pre class="ch-pre">{{ json_encode(['order' => $raw, 'detail' => $detail, 'fees' => $fees], JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE) }}</pre>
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
                    <p class="note">{{ $address1 !== '' ? $address1 : 'Not recorded' }}</p>
                    @if($address2 !== '')<p class="note">{{ $address2 }}</p>@endif
                    @if($addrLine3 !== '')<p class="note">{{ $addrLine3 }}</p>@endif
                </div>
            </section>

            <section class="sheet card" aria-labelledby="cho-shipping-title" data-panel="shipping">
                <div class="sheet__head"><h2 class="sheet__title" id="cho-shipping-title">Shipping</h2></div>
                <div class="kvs">
                    <div class="kv"><span>Courier</span><span>{{ $courier !== '' ? $courier : 'Not recorded' }}</span></div>
                    <div class="kv"><span>Tracking</span><span @class(['mono' => $tracking !== ''])>{{ $tracking !== '' ? $tracking : 'Not recorded' }}</span></div>
                </div>
                <div class="cho-acts">
                    <x-ui.button size="row" icon="receipt" :href="route('ext.lazada.orders.awb', ['orderId' => $order->order_id])" target="_blank" rel="noopener">Print waybill</x-ui.button>
                    <x-ui.button size="row" icon="truck" class="btnLzLogistics" data-url="{{ route('ext.lazada.orders.logistics_trace', ['orderId' => $order->order_id]) }}">Tracking</x-ui.button>
                </div>
            </section>

            <section class="sheet card" aria-labelledby="cho-order-title" data-panel="order">
                <div class="sheet__head"><h2 class="sheet__title" id="cho-order-title">Order</h2></div>
                <div class="kvs">
                    <div class="kv"><span>Created</span><span @class(['mono' => $created])>{{ $created ?: 'Not recorded' }}</span></div>
                    <div class="kv"><span>Updated</span><span @class(['mono' => $updated])>{{ $updated ?: 'Not recorded' }}</span></div>
                    <div class="kv"><span>Sales order</span><span>@if($order->sales_order_id)<a class="ocard__link mono" href="{{ url('/sales/orders/' . $order->sales_order_id) }}">{{ $order->sales_order_id }}</a>@else<span class="ink-3">Not created</span>@endif</span></div>
                </div>
            </section>
        </aside>
    </div>

    @include('ext-lazada::orders._modals')
</x-channel.page>

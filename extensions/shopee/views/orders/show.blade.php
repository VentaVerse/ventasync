@php
    $raw = is_array($order->raw ?? null) ? $order->raw : [];

    $status = $order->status ?? ($raw['order_status'] ?? '');
    $statusStr = is_string($status) ? $status : '';
    $statusNorm = strtoupper(trim($statusStr));

    $created = $order->order_created_at ? $order->order_created_at->format('Y-m-d H:i') : null;
    $updated = $order->order_updated_at ? $order->order_updated_at->format('Y-m-d H:i') : null;

    $customer = (string)($raw['buyer_username'] ?? ($raw['buyer_user_name'] ?? ''));

    $addr = $raw['recipient_address'] ?? $raw['shipping_address'] ?? [];
    if (!is_array($addr)) $addr = [];

    $receiverName = (string)($addr['name'] ?? $customer);
    $phone = (string)($addr['phone'] ?? '');
    $address1 = (string)($addr['full_address'] ?? ($addr['address1'] ?? ''));
    $city = (string)($addr['city'] ?? ($addr['town'] ?? ''));
    $state = (string)($addr['state'] ?? ($addr['region'] ?? ''));
    $zipcode = (string)($addr['zipcode'] ?? ($addr['zip_code'] ?? ''));
    $country = (string)($addr['country'] ?? '');
    $addrLine2 = trim(trim($city . ' ' . $state) . ' ' . $zipcode . ' ' . $country);

    $courier = (string)($raw['shipping_carrier'] ?? ($raw['checkout_shipping_carrier'] ?? ''));
    $tracking = (string)($raw['tracking_no'] ?? ($raw['tracking_number'] ?? ''));

    $items = $order->products ?? collect();

    $isToPack = ($statusNorm === 'READY_TO_SHIP');
    $hasParcel = in_array($statusNorm, ['PROCESSED', 'RETRY_SHIP', 'SHIPPED', 'TO_CONFIRM_RECEIVE', 'COMPLETED'], true);

    $canManageShopeeOrders = auth()->user()?->hasPermission('manage_shopee/order') ?? false;

    $states = ['success' => 'good', 'warning' => 'warn', 'info' => 'info', 'danger' => 'bad', 'neutral' => 'neutral'];
    $statusState = $states[\App\Support\ChannelStatusTone::toneFor('shopee.orders', $statusStr)] ?? 'neutral';
    $statusLabel = \App\Support\ChannelStatusTone::labelFor('shopee.orders', $statusStr);

    $currencyCode = (string) ($raw['currency'] ?? '');
    $money = fn ($amount) => $currencyCode !== ''
        ? \App\Support\Money::foreign((float) $amount, $currencyCode)
        : \App\Support\Money::base((float) $amount);

    $orderTotal = $raw['total_amount'] ?? $raw['escrow_amount'] ?? null;
    $paymentMethod = (string) ($raw['payment_method'] ?? '');

    $returns = $returns ?? collect();

    $inv = is_array($order->customer_invoice ?? null) ? $order->customer_invoice : null;
    $invState = 'unavailable';
    if (is_array($inv)) {
        if (($inv['is_requested'] ?? null) === true) $invState = 'requested';
        elseif (($inv['is_requested'] ?? null) === false) $invState = 'declined';
    }
    $invName = $inv ? (string) ($inv['name'] ?? '') : '';
    $invType = $inv ? (string) ($inv['type'] ?? '') : '';
    $invTin = $inv ? (string) ($inv['tin'] ?? '') : '';
    $invEmail = $inv ? (string) ($inv['email'] ?? '') : '';
    $invPhone = $inv ? (string) ($inv['phone'] ?? '') : '';
    $invAddress = $inv && is_array($inv['address'] ?? null) ? $inv['address'] : [];
    $invFull = (string) ($invAddress['full'] ?? '');

    $stamp = new \Illuminate\Support\HtmlString(
        ($statusStr !== '' ? '<span class="badge badge--'.e($statusState).'">'.e($statusLabel).'</span>' : '')
        .($statusStr !== '' && $created ? '<span aria-hidden="true">&middot;</span>' : '')
        .($created ? '<span>Created <span class="mono">'.e($created).'</span></span>' : '')
    );
@endphp
<x-channel.page :title="$order->order_sn" :stamp="$stamp" :trail="[['Orders', route('ext.shopee.orders.index')]]">
    @if($canManageShopeeOrders)
        <x-slot:actions>
            <x-ui.row-menu :label="'More actions for order '.$order->order_sn" id="order-more">
                <x-ui.menu-item icon="history" :href="route('ext.shopee.orders.show', ['orderSn' => $order->order_sn, 'refresh' => 1])">Refresh from Shopee</x-ui.menu-item>
            </x-ui.row-menu>
            @if($isToPack)
                <x-ui.button variant="primary" icon="truck" class="btnArrangeShipment" data-order-sn="{{ $order->order_sn }}" data-pc-channel="shopee" data-pc-order="{{ $order->id }}">Arrange shipment</x-ui.button>
            @endif
        </x-slot:actions>
    @endif
    @if($api_error)
        <x-slot:banners>
            <x-ui.banner state="warn"><strong>Could not refresh from Shopee.</strong> This is normal for older or completed orders. The figures below are the last ones synced.</x-ui.banner>
        </x-slot:banners>
    @endif

    <div id="shopee-order-detail-page" class="pform pform--record pform--main-first pform--order oview cho">
        <div class="pform__main">
            <section class="sheet sheet--flush" aria-labelledby="cho-items-title" data-panel="items">
                <div class="sheet__head">
                    <h2 class="sheet__title" id="cho-items-title">Items</h2>
                    @if($items->count())<span class="sheet__meta mono">{{ $items->count() }}</span>@endif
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
                                    <th class="num">Price</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($items as $it)
                                    @php
                                        $ir = is_array($it->raw ?? null) ? $it->raw : [];
                                        $img = (string)($it->image ?? ($ir['image_info']['image_url'] ?? ''));
                                        $name = (string)($it->name ?? ($ir['item_name'] ?? ''));
                                        $sku = (string)($it->sku ?? ($ir['item_sku'] ?? ($ir['model_sku'] ?? '')));
                                        $variation = (string)($it->variation ?? ($ir['model_name'] ?? ''));
                                        $qty = max(1, (int)($it->quantity ?? 1));
                                        $price = (float)($it->price ?? 0);
                                        $itImg = $img !== '' ? $img : (string) (\App\Support\CatalogImages::urlFor($sku) ?? '');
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
                                                    <span class="oname">{{ $name !== '' ? $name : 'Unnamed product' }}</span>
                                                    <span class="osub">
                                                        @if(trim($sku) !== '')<span class="note mono">{{ $sku }}</span>@endif
                                                        <x-fulfillment.variation :sku="$sku" :fallback="$variation" :order="$order->sales_order_id" />
                                                    </span>
                                                </span>
                                            </div>
                                        </td>
                                        <td class="num" data-label="Quantity"><span class="mono">{{ $qty }}</span></td>
                                        <td class="num" data-label="Price"><span class="mono">{{ $money($price) }}</span></td>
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
                    <p class="note">Shopee has not settled this order yet.</p>
                @endif
            </section>

            @if($invState === 'requested')
                <section class="sheet" aria-labelledby="cho-invoice-title" data-panel="invoice">
                    <div class="sheet__head">
                        <h2 class="sheet__title" id="cho-invoice-title">Invoice request</h2>
                        <div class="sheet__tools"><x-ui.badge state="warn">Requested by customer</x-ui.badge></div>
                    </div>
                    <div class="kvs">
                        <div class="kv"><span>Customer</span><span>{{ $invName !== '' ? $invName : 'Not recorded' }}</span></div>
                        @if($invType !== '')
                            <div class="kv"><span>Type</span><span>{{ ucfirst($invType) }}</span></div>
                        @endif
                        <div class="kv"><span>TIN</span><span class="cho-copy">
                            <span id="cho-invoice-tin" @class(['mono' => $invTin !== ''])>{{ $invTin !== '' ? $invTin : 'Not recorded' }}</span>
                            @if($invTin !== '')<button type="button" class="btn btn--ghost btn--row" data-copy="cho-invoice-tin">Copy</button>@endif
                        </span></div>
                        <div class="kv"><span>Email</span><span class="cho-copy">
                            <span id="cho-invoice-email">{{ $invEmail !== '' ? $invEmail : 'Not recorded' }}</span>
                            @if($invEmail !== '')<button type="button" class="btn btn--ghost btn--row" data-copy="cho-invoice-email">Copy</button>@endif
                        </span></div>
                        <div class="kv"><span>Telephone</span><span>{{ $invPhone !== '' ? $invPhone : 'Not recorded' }}</span></div>
                        <div class="kv"><span>Address</span><span class="cho-copy">
                            <span id="cho-invoice-address">{{ $invFull !== '' ? $invFull : 'Not recorded' }}</span>
                            @if($invFull !== '')<button type="button" class="btn btn--ghost btn--row" data-copy="cho-invoice-address">Copy</button>@endif
                        </span></div>
                    </div>
                </section>
            @endif

            @if($returns->count() > 0)
                <section class="sheet" aria-labelledby="cho-returns-title" data-panel="returns">
                    <div class="sheet__head">
                        <h2 class="sheet__title" id="cho-returns-title">Returns and refunds</h2>
                        <span class="sheet__meta mono">{{ $returns->count() }}</span>
                    </div>
                    @foreach($returns as $ret)
                        <div class="cho-ret">
                            <div class="kvs cho-grid">
                                <div class="kv"><span>Return SN</span><span class="mono">{{ $ret->return_sn }}</span></div>
                                <div class="kv"><span>Status</span><span>
                                    @if($ret->status)
                                        <x-ui.badge :state="$states[\App\Support\ChannelStatusTone::toneFor('shopee.returns', $ret->status)] ?? 'neutral'">{{ \App\Support\ChannelStatusTone::labelFor('shopee.returns', $ret->status) }}</x-ui.badge>
                                    @else
                                        <span class="ink-3">Not recorded</span>
                                    @endif
                                </span></div>
                                <div class="kv"><span>Refund amount</span><span class="mono is-neg">{{ $ret->currency
                                    ? \App\Support\Money::foreign((float) $ret->refund_amount, (string) $ret->currency)
                                    : \App\Support\Money::base((float) $ret->refund_amount) }}</span></div>
                                <div class="kv"><span>Created</span><span @class(['mono' => $ret->return_created_at])>{{ $ret->return_created_at ? $ret->return_created_at->format('Y-m-d H:i') : 'Not recorded' }}</span></div>
                                <div class="kv"><span>Updated</span><span @class(['mono' => $ret->return_updated_at])>{{ $ret->return_updated_at ? $ret->return_updated_at->format('Y-m-d H:i') : 'Not recorded' }}</span></div>
                                <div class="kv"><span>Reason</span><span>{{ $ret->reason ?: 'Not recorded' }}</span></div>
                            </div>
                            @if($ret->reason_text)<p class="note cho-quote">{{ $ret->reason_text }}</p>@endif

                            @php $retItems = is_array($ret->items) ? $ret->items : []; @endphp
                            @if(!empty($retItems))
                                <div class="tscroll cho-sub">
                                    <table class="table">
                                        <caption class="sr-only">Items on return {{ $ret->return_sn }}</caption>
                                        <thead><tr><th>Item</th><th class="num">Quantity</th><th class="num">Price</th></tr></thead>
                                        <tbody>
                                            @foreach($retItems as $ri)
                                                @php
                                                    $ri = is_array($ri) ? $ri : [];
                                                    $riName = $ri['name'] ?? ($ri['item_name'] ?? ($ri['model_name'] ?? 'Not recorded'));
                                                    $riQty = $ri['quantity'] ?? ($ri['amount'] ?? 1);
                                                    $riPrice = $ri['item_price'] ?? ($ri['price'] ?? 0);
                                                @endphp
                                                <tr>
                                                    <td>{{ $riName }}</td>
                                                    <td class="num"><span class="mono">{{ $riQty }}</span></td>
                                                    <td class="num"><span class="mono">{{ is_numeric($riPrice) ? $money($riPrice) : $riPrice }}</span></td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            @endif

                            @php $nego = is_array($ret->negotiation) ? $ret->negotiation : []; @endphp
                            @if(!empty($nego))
                                <details class="odisc">
                                    <summary><x-ui.icon name="chevron-down" />Negotiation history ({{ count($nego) }})</summary>
                                    <ol class="hist" aria-label="Negotiation history">
                                        @foreach($nego as $n)
                                            @php $n = is_array($n) ? $n : []; @endphp
                                            <li class="hist__item">
                                                <div class="hist__head">
                                                    <strong>{{ $n['role'] ?? ($n['offer_by'] ?? 'Unknown') }}</strong>
                                                    @if(!empty($n['create_time']))
                                                        <span class="mono hist__date">{{ date('Y-m-d H:i', is_numeric($n['create_time']) ? $n['create_time'] : strtotime($n['create_time'])) }}</span>
                                                    @endif
                                                </div>
                                                @if(!empty($n['offer_amount']))<span class="note">Offer <span class="mono">{{ $money($n['offer_amount']) }}</span></span>@endif
                                                @if(!empty($n['reason']))<p class="hist__note">{{ $n['reason'] }}</p>@endif
                                            </li>
                                        @endforeach
                                    </ol>
                                </details>
                            @endif
                        </div>
                    @endforeach
                </section>
            @endif

            <section class="sheet" aria-label="What Shopee returned">
                <details class="ch-fold cho-json">
                    <summary>Show the JSON Shopee returned</summary>
                    <pre class="ch-pre">{{ json_encode($raw, JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE) }}</pre>
                </details>
            </section>
        </div>

        <aside class="pform__side" aria-label="Order details">
            <section class="sheet card" aria-labelledby="cho-customer-title" data-panel="customer">
                <div class="sheet__head"><h2 class="sheet__title" id="cho-customer-title">Customer</h2></div>
                <p class="note note--ink">{{ $customer !== '' ? $customer : 'Not recorded' }}</p>
                @if($invState !== 'requested')
                    <p class="note">Invoice: {{ $invState === 'declined' ? 'Not requested' : 'Not available from Shopee' }}</p>
                @endif
                <div class="cho-addr">
                    <span class="label">Delivery address</span>
                    @if($receiverName !== '')<p class="note note--ink">{{ $receiverName }}</p>@endif
                    @if($phone !== '')<p class="note mono">{{ $phone }}</p>@endif
                    <p class="note">{{ $address1 !== '' ? $address1 : 'Not recorded' }}</p>
                    @if($addrLine2 !== '')<p class="note">{{ $addrLine2 }}</p>@endif
                </div>
            </section>

            @if(($orderTotal !== null && $orderTotal !== '') || $paymentMethod !== '')
                <section class="sheet card" aria-labelledby="cho-payment-title" data-panel="payment">
                    <div class="sheet__head"><h2 class="sheet__title" id="cho-payment-title">Payment</h2></div>
                    <div class="kvs">
                        @if($orderTotal !== null && $orderTotal !== '')
                            <div class="kv cho-strong"><span>Order total</span><span class="mono">{{ is_numeric($orderTotal) ? $money($orderTotal) : $orderTotal }}</span></div>
                        @endif
                        @if($paymentMethod !== '')
                            <div class="kv"><span>Method</span><span>{{ $paymentMethod }}</span></div>
                        @endif
                    </div>
                </section>
            @endif

            <section class="sheet card" aria-labelledby="cho-shipping-title" data-panel="shipping">
                <div class="sheet__head"><h2 class="sheet__title" id="cho-shipping-title">Shipping</h2></div>
                <div class="kvs">
                    <div class="kv"><span>Courier</span><span>{{ $courier !== '' ? $courier : 'Not recorded' }}</span></div>
                    <div class="kv"><span>Tracking</span><span @class(['mono' => $tracking !== ''])>{{ $tracking !== '' ? $tracking : 'Not recorded' }}</span></div>
                </div>
                @if($hasParcel)
                    <div class="cho-acts">
                        <x-ui.button size="row" icon="receipt" :href="route('ext.shopee.orders.awb', ['orderSn' => $order->order_sn])" target="_blank" rel="noopener">Print waybill</x-ui.button>
                        <x-ui.button size="row" icon="truck" class="btnShopeeTracking" data-url="{{ route('ext.shopee.orders.tracking_info', ['orderSn' => $order->order_sn]) }}">Tracking</x-ui.button>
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

    @include('ext-shopee::orders._modals')
</x-channel.page>

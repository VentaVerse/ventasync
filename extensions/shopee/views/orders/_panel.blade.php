@php
    $panelHiddenParams = $panelHiddenParams ?? [];

    $panelSelfUrl = function (array $params = [], array $except = []) use ($panelBaseUrl, $panelHiddenParams) {
        $query = array_merge(request()->except($except), $params, $panelHiddenParams);

        return $query === [] ? $panelBaseUrl : $panelBaseUrl . '?' . \Illuminate\Support\Arr::query($query);
    };

    $panelUrl = function (array $params = []) use ($panelBaseUrl, $panelHiddenParams) {
        $query = array_merge($panelHiddenParams, $params);

        return $query === [] ? $panelBaseUrl : $panelBaseUrl . '?' . \Illuminate\Support\Arr::query($query);
    };

    $tabs = $tabs ?? [];
    $active_tab = strtoupper((string) ($active_tab ?? 'ALL'));
    $tab_counts = $tab_counts ?? [];
    $pending_sub_counts = $pending_sub_counts ?? [];
    $perPage = (int) ($per_page ?? request()->query('per_page', 10));
    $findFilter = (string) ($filters['q'] ?? '');
    $placedFromFilter = (string) ($filters['placed_from'] ?? '');
    $placedToFilter = (string) ($filters['placed_to'] ?? '');
    $hasSearch = $findFilter !== '' || $placedFromFilter !== '' || $placedToFilter !== '';
    $pendingSub = $pending_subtab ?? request()->query('pending_sub', 'to_pack');
    $fqStates = ['success' => 'good', 'warning' => 'warn', 'info' => 'info', 'danger' => 'bad', 'neutral' => 'neutral'];

    $spSortLabels = $spSortLabels ?? [
        'created_desc'          => 'Created, newest first',
        'created_asc'           => 'Created, oldest first',
        'confirmed_pay_desc'    => 'Payment time, newest first',
        'confirmed_pay_asc'     => 'Payment time, oldest first',
        'confirmed_update_desc' => 'Last update, newest first',
        'confirmed_update_asc'  => 'Last update, oldest first',
        'confirmed_create_desc' => 'Shopee create time, newest first',
        'confirmed_create_asc'  => 'Shopee create time, oldest first',
        'ship_by_asc'           => 'Ship-by time, soonest first',
        'ship_by_desc'          => 'Ship-by time, latest first',
    ];

    $spTabLinks = [];
    foreach ($tabs as $key => $label) {
        $spTabLinks[] = [
            'label' => $label,
            'count' => $tab_counts[$key] ?? null,
            'url' => $panelSelfUrl(['tab' => $key], ['page', 'pending_sub', 'courier']),
            'current' => $active_tab === strtoupper((string) $key),
            'alarm' => $key === \App\Support\OrderAttention::TAB,
        ];
    }
    $spStepLinks = [];
    foreach (['to_pack' => 'To Pack', 'to_handover' => 'To Handover'] as $k => $lbl) {
        $spStepLinks[] = [
            'label' => $lbl,
            'count' => $pending_sub_counts[$k] ?? null,
            'url' => $panelSelfUrl(['tab' => 'PENDING', 'pending_sub' => $k], ['page', 'courier']),
            'current' => $pendingSub === $k || ($pendingSub === '' && $k === 'to_pack'),
        ];
    }
@endphp
<div class="fq-queue">
@if($last_result)
    <x-ui.banner :state="$last_result['ok'] ? 'good' : 'bad'">
        <strong>{{ $last_result['ok'] ? 'Done' : 'Failed' }}</strong>@if(!empty($last_result['message'])) {{ $last_result['message'] }}@endif
    </x-ui.banner>
@endif

<x-fulfillment.pills :links="$spTabLinks" label="Order status" :aside-url="$panelReturnsUrl ?? route('ext.shopee.orders.returns')" aside-label="Returns and refunds" />

@include('partials.order-attention-note', ['activeTab' => $active_tab, 'attention' => $attention ?? [], 'mappingUrl' => $attention_mapping_url ?? null])

@if($active_tab === 'PENDING')
    <x-fulfillment.pills :links="$spStepLinks" label="To Ship step" size="step" />
    @if($pendingSub !== '')
        <x-fulfillment.courier-strip :tally="$courier_tally ?? []" :self-url="$panelSelfUrl" />
    @endif
@endif
<x-fulfillment.search-line :action="$panelBaseUrl" label="Shopee orders" :value="$findFilter" placeholder="Order no, customer, product or tracking" find-label="Find an order by order number, customer, product or tracking"
    :filtered="(string) request()->query('placed_from', '') !== '' || (string) request()->query('placed_to', '') !== ''"
    :clear-url="($hasSearch) ? $panelUrl(['tab' => $active_tab, 'per_page' => $perPage]) : null">
    <x-slot:hidden>
        @foreach($panelHiddenParams as $panelHiddenKey => $panelHiddenValue)
            <input type="hidden" name="{{ $panelHiddenKey }}" value="{{ $panelHiddenValue }}">
        @endforeach
        <input type="hidden" name="tab" value="{{ $active_tab }}">
        @if($active_tab === 'PENDING')
            <input type="hidden" name="pending_sub" value="{{ $pendingSub }}">
            @if(($filters['courier'] ?? '') !== '')
                <input type="hidden" name="courier" value="{{ $filters['courier'] }}">
            @endif
        @endif
        @if($perPage !== 10)
            <input type="hidden" name="per_page" value="{{ $perPage }}">
        @endif
    </x-slot:hidden>
    <x-slot:filters>
        <label class="fqt-field">
            <span class="fqt-field__label">Placed from</span>
            <input class="input mono" type="date" name="placed_from" value="{{ $placedFromFilter }}">
        </label>
        <label class="fqt-field">
            <span class="fqt-field__label">Placed to</span>
            <input class="input mono" type="date" name="placed_to" value="{{ $placedToFilter }}">
        </label>
        <label class="fqt-field">
            <span class="fqt-field__label">Sort</span>
            <select class="select" name="sort">
                @foreach($spSortLabels as $value => $label)
                    <option value="{{ $value }}" @selected(($sort ?? '') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
    </x-slot:filters>
    <x-slot:end>
        <x-ui.button data-open="shopee-sync">Sync</x-ui.button>
    </x-slot:end>
</x-fulfillment.search-line>

@if($orders->count() === 0)
    @php
        if ($hasSearch) {
            $spEmptyDesc = 'Nothing matches that search.';
        } elseif ($active_tab !== 'ALL') {
            $spScopeLabel = $tabs[$active_tab] ?? $active_tab;
            if ($active_tab === 'PENDING') {
                $spScopeLabel = ['to_pack' => 'To Pack', 'to_handover' => 'To Handover'][$pendingSub] ?? $spScopeLabel;
            }
            $spEmptyDesc = 'No orders in ' . $spScopeLabel . ' right now.';
        } else {
            $spEmptyDesc = 'Nothing has been synced yet.';
        }

        $emptyFiltered = (isset($active_tab) && strtoupper((string) $active_tab) !== 'ALL')
            || collect(request()->except(array_merge(array_keys($panelHiddenParams ?? []), ['page'])))
            ->filter(fn ($v, $k) => $v !== null && $v !== '' && !($k === 'tab' && $v === 'ALL'))
            ->isNotEmpty();
    @endphp
    <section class="sheet" aria-label="Shopee orders">
        <x-ui.empty :icon="$hasSearch ? 'search' : 'inbox'" title="No orders here" :line="$spEmptyDesc">
            @if($emptyFiltered)
                <x-ui.button :href="isset($active_tab) ? $panelUrl(['tab' => 'ALL']) : $panelUrl()">Show all orders</x-ui.button>
            @endif
        </x-ui.empty>
    </section>
@else
    @php \App\Support\Fulfillment\BuyerNotes::prime(collect($orders)->pluck('sales_order_id')); @endphp
    <x-ui.table grouped :caption="'Shopee orders' . ($active_tab !== 'ALL' && isset($tabs[$active_tab]) ? ' in ' . $tabs[$active_tab] : '')" phone="cards" class="fq-table" data-order-selection>
        <x-slot:bulk>
            <x-fulfillment.select-bar :step="$tabs[$active_tab] ?? null" />
            <x-ui.bulk-bar>
                <form method="POST" action="{{ route('fulfillment.print.pick', ['channel' => 'shopee']) }}" id="shopee-print-pick" class="fq-bulk" target="_blank">
                    @csrf
                    <x-ui.button size="row" type="submit">Print pick list</x-ui.button>
                    <x-ui.button size="row" type="submit" formaction="{{ route('fulfillment.print.packing', ['channel' => 'shopee']) }}">Print packing lists</x-ui.button>
                    <x-ui.button size="row" variant="danger" type="submit" formtarget="_self"
                        formaction="{{ route('ext.shopee.orders.bulk_delete') }}"
                        data-confirm="Delete the selected orders from this store?"
                        data-confirm-count="Delete :n selected orders from this store?"
                        data-confirm-text="The sales orders they created are not affected. A later fetch from Shopee brings them back."
                        data-confirm-label="Delete">Delete selected</x-ui.button>
                </form>
            </x-ui.bulk-bar>
        </x-slot:bulk>
        <x-slot:head>
            <tr>
                <th class="fq-col-items">Products</th>
                <th class="num fq-col-qty">Qty</th>
                <th class="num fq-col-price">Price</th>
                <th class="num fq-col-total">Total</th>
                <th class="fq-col-courier">Courier</th>
                <th class="fq-col-status">Status</th>
                <th class="fq-col-act"><span class="sr-only">Actions</span></th>
            </tr>
        </x-slot:head>
        @foreach($orders as $o)
            @php
                $raw = $o->raw ?? [];

                $orderSn = $o->order_sn ?? ($raw['order_sn'] ?? '');
                $status = $o->status ?? ($raw['order_status'] ?? '');
                $statusStr = is_string($status) ? $status : '';
                $statusNorm = strtoupper(trim($statusStr));

                $isUnpaid = ($statusNorm === 'UNPAID');
                $isToPack = ($statusNorm === 'READY_TO_SHIP');
                $isToHandover = in_array($statusNorm, ['PROCESSED', 'RETRY_SHIP'], true);
                $isShipped = ($statusNorm === 'SHIPPED');
                $showsWaybill = ! $isToPack && ! $isUnpaid && $statusNorm !== 'CANCELLED';

                $awaitingShip = in_array($statusNorm, ['UNPAID', 'READY_TO_SHIP', 'PROCESSED', 'RETRY_SHIP'], true);
                $shipBy = $awaitingShip ? $o->shipBy() : 0;

                $created = $o->order_created_at ? $o->order_created_at->format('Y-m-d H:i') : null;
                $customer = (string) ($raw['buyer_username'] ?? ($raw['buyer_user_name'] ?? ''));

                $items = [];
                if (method_exists($o, 'products') && $o->relationLoaded('products')) {
                    $items = $o->products ? $o->products->toArray() : [];
                }
                if (empty($items)) {
                    $items = $raw['item_list'] ?? [];
                    if (!is_array($items)) $items = [];
                }

                $grouped = [];
                foreach ($items as $row) {
                    $rowRaw = $row['raw'] ?? $row;
                    $gName = $row['name'] ?? $rowRaw['item_name'] ?? '';
                    $gSku = $row['sku'] ?? $rowRaw['item_sku'] ?? $rowRaw['model_sku'] ?? '';
                    $gVariation = $row['variation'] ?? $rowRaw['model_name'] ?? '';
                    $gQty = max(1, (int)($row['quantity'] ?? $rowRaw['model_quantity_purchased'] ?? $rowRaw['quantity'] ?? 1));
                    $gImg = $row['image'] ?? $rowRaw['image_info']['image_url'] ?? '';

                    $key = mb_strtolower(trim((string)$gSku)) . '|' . mb_strtolower(trim((string)$gName)) . '|' . mb_strtolower(trim((string)$gVariation));
                    $gPrice = $row['price'] ?? $rowRaw['model_discounted_price'] ?? $rowRaw['model_original_price'] ?? null;

                    if (!isset($grouped[$key])) {
                        $grouped[$key] = [
                            'name' => $gName,
                            'sku' => $gSku,
                            'variation' => $gVariation,
                            'quantity' => $gQty,
                            'image' => $gImg,
                            'price' => $gPrice,
                        ];
                    } else {
                        $grouped[$key]['quantity'] += $gQty;
                    }
                }
                $groupedItems = array_values($grouped);
                $itemCount = count($groupedItems);

                $totalAmount = $raw['total_amount'] ?? $raw['escrow_amount'] ?? null;
                $currencyCode = (string) ($raw['currency'] ?? '');
                $paymentMethod = $raw['payment_method'] ?? null;
                $courier = $raw['shipping_carrier'] ?? $raw['checkout_shipping_carrier'] ?? null;
                if (is_array($courier)) $courier = implode(', ', $courier);
                $trackingNo = $raw['tracking_no'] ?? $raw['tracking_number'] ?? null;

                $spAddr = is_array($raw['recipient_address'] ?? null) ? $raw['recipient_address'] : (is_array($raw['shipping_address'] ?? null) ? $raw['shipping_address'] : []);
                $spCity = null;
                foreach (['city', 'district', 'town', 'state'] as $k) {
                    if (is_string($spAddr[$k] ?? null) && trim($spAddr[$k]) !== '') { $spCity = trim($spAddr[$k]); break; }
                }
                $spParcel = \App\Support\Fulfillment\PackedParcel::fromItems(array_map(function ($it) {
                    $it['image'] = !empty($it['image']) ? $it['image'] : \App\Support\CatalogImages::urlFor($it['sku'] ?? '');
                    return $it;
                }, $groupedItems), is_string($courier) ? $courier : null, $spCity);

                $tone = \App\Support\ChannelStatusTone::toneFor('shopee.orders', $statusStr);
                $statusLabel = \App\Support\ChannelStatusTone::labelFor('shopee.orders', $statusStr);
            @endphp
            @php $fqSpan = max(1, count($groupedItems)); @endphp
            <tbody class="tgroup" data-order="{{ $o->id }}">
                <x-fulfillment.order-head :cols="7" :number="$orderSn" :href="$orderSn ? route('ext.shopee.orders.show', ['orderSn' => $orderSn]) : null" :customer="$customer" :count="$itemCount" :sales="$o->sales_order_id" :sales-href="$o->sales_order_id ? url('/sales/orders/' . $o->sales_order_id) : null" :date="$created" :note="$o->sales_order_id">
                    <x-slot:check><label class="checkcell"><x-ui.checkbox bare :label="'Select order ' . $orderSn" name="ids[]" :value="$o->id" form="shopee-print-pick" data-row-check /></label></x-slot:check>
                </x-fulfillment.order-head>
                <x-fulfillment.lines :items="$groupedItems" :order="$o->sales_order_id" :currency="$currencyCode">
                    <td class="num fq-col-total tgroup__span" rowspan="{{ $fqSpan }}" data-label="Total">
                        @if($totalAmount !== null && $totalAmount !== '' && is_numeric($totalAmount))
                            <span class="mono">{{ $currencyCode !== '' ? \App\Support\Money::foreign((float) $totalAmount, $currencyCode) : \App\Support\Money::base((float) $totalAmount) }}</span>
                        @elseif($totalAmount !== null && $totalAmount !== '')
                            <span class="mono">{{ $totalAmount }}</span>
                        @else
                            <span class="rowsub">Not recorded</span>
                        @endif
                        @if($paymentMethod)<span class="rowsub">{{ $paymentMethod }}</span>@endif
                    </td>
                    <td class="fq-col-courier tgroup__span" rowspan="{{ $fqSpan }}" data-label="Courier">
                        @if($courier)
                            <span class="fq-courier">{{ $courier }}</span>
                            @if($trackingNo)<span class="rowsub mono">{{ $trackingNo }}</span>@endif
                        @else
                            <span class="rowsub">None</span>
                        @endif
                    </td>
                    <td class="fq-col-status tgroup__span" rowspan="{{ $fqSpan }}" data-label="Status">
                        <x-ui.badge :state="$fqStates[$tone] ?? 'neutral'">{{ $statusLabel }}</x-ui.badge>
                        <x-sla-chip :deadline="$shipBy" />
                        @if($orderSn)
                            <span class="fq-invoice"><x-invoice-request-modal :invoice="$o->customer_invoice" :reference="$orderSn" /></span>
                        @endif
                    </td>
                    <td class="fq-col-act tgroup__span" rowspan="{{ $fqSpan }}" data-label="">
                        @if($orderSn)
                            <div class="fq-acts">
                                @if($isToPack)
                                    <button type="button" class="btnArrangeShipment btn btn--secondary btn--row"
                                            data-order-sn="{{ $orderSn }}"
                                            data-pc-channel="shopee" data-pc-order="{{ $o->id }}">Arrange shipment</button>
                                    <template data-parcel-for="{{ $orderSn }}"><x-fulfillment.parcel :parcel="$spParcel + ['sales_order_id' => $o->sales_order_id]" /></template>
                                @elseif($showsWaybill)
                                    <x-ui.button size="row" :href="route('ext.shopee.orders.awb', ['orderSn' => $orderSn])" target="_blank" rel="noopener">Print waybill</x-ui.button>
                                @endif
                                <x-ui.row-menu :label="'Actions for order ' . $orderSn" :id="'sp-menu-' . $o->id">
                                    <x-ui.menu-item icon="eye" :href="route('ext.shopee.orders.show', ['orderSn' => $orderSn])">View order</x-ui.menu-item>
                                    @if($o->sales_order_id)
                                        <x-ui.menu-item icon="receipt" :href="url('/sales/orders/' . $o->sales_order_id)">Sales order {{ $o->sales_order_id }}</x-ui.menu-item>
                                    @endif
                                    @if($showsWaybill)
                                        <x-ui.menu-item icon="file" :href="route('ext.shopee.orders.awb', ['orderSn' => $orderSn])" target="_blank" rel="noopener">Print waybill</x-ui.menu-item>
                                    @endif
                                    @if($isToHandover || $isShipped)
                                        <x-ui.menu-item icon="truck" class="btnShopeeTracking" data-url="{{ route('ext.shopee.orders.tracking_info', ['orderSn' => $orderSn]) }}">Tracking</x-ui.menu-item>
                                    @endif
                                    <hr class="menu__sep">
                                    <form method="POST" action="{{ route('ext.shopee.orders.destroy', ['order' => $o->id]) }}">
                                        @csrf
                                        @method('DELETE')
                                        <x-ui.menu-item icon="trash" type="submit" danger
                                            :data-confirm="'Delete order ' . $orderSn . ' from this store?'"
                                            data-confirm-text="The sales order it created is not affected. A later fetch from Shopee brings it back."
                                            data-confirm-label="Delete">Delete</x-ui.menu-item>
                                    </form>
                                </x-ui.row-menu>
                            </div>
                        @endif
                    </td>
                </x-fulfillment.lines>
            </tbody>
        @endforeach
    </x-ui.table>
    <x-ui.pager :paginator="$orders" :default="10" :choices="[20, 50, 100]" />
@endif

<x-ui.modal id="shopee-sync" title="Sync orders">
    <form method="POST" action="{{ route('ext.shopee.orders.fetch') }}" id="formFetchShopeeOrders" class="fq-sync">
        @csrf
        <div class="fq-sync__dates">
            <x-ui.input type="date" name="date_from" id="spDateFrom" label="Pull orders from" mono
                :value="request('date_from', now()->subDays(15)->format('Y-m-d'))" />
            <x-ui.input type="date" name="date_to" id="spDateTo" label="Pull orders to" mono
                :value="request('date_to', now()->format('Y-m-d'))" />
        </div>
    </form>
    <x-slot:foot>
        <x-ui.button type="submit" form="formFetchShopeeOrders" id="btnUpdateOrders" data-close
            formaction="{{ route('ext.shopee.orders.update_statuses') }}"
            data-confirm="Re-read the statuses of Shopee orders in the chosen dates?"
            data-confirm-text="Existing orders are updated in place; no new orders are pulled."
            data-confirm-label="Update statuses">Update statuses</x-ui.button>
        <x-ui.button variant="primary" type="submit" form="formFetchShopeeOrders" id="btnFetchOrders" data-close
            data-confirm="Fetch Shopee orders for the chosen dates?"
            data-confirm-text="Any order that has not been seen before will adjust stock."
            data-confirm-label="Fetch orders">Fetch orders</x-ui.button>
    </x-slot:foot>
</x-ui.modal>
</div>

<div class="fq-overlays">
    <x-channel.order-fetch channel="shopee" :store-id="\Extensions\Shopee\Models\ShopeeStore::defaultStore()?->id" form-id="formFetchShopeeOrders" channel-label="Shopee"
        :begin-url="route('ext.shopee.orders.fetch_run_begin')" :step-url="route('ext.shopee.orders.fetch_run_step', ['run' => 0])" :stop-url="route('ext.shopee.orders.fetch_run_stop', ['run' => 0])" :state-url="route('ext.shopee.orders.fetch_run_state', ['run' => 0])" />
</div>
<div class="fq-overlays">
    @include('ext-shopee::orders._modals')
</div>

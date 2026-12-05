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

    $canManageLazadaOrders = $canManageLazadaOrders
        ?? (auth()->user()?->hasPermission('manage_lazada/order') ?? false);

    $tabs = $tabs ?? [];
    $active_tab = strtoupper((string) ($active_tab ?? 'ALL'));
    $tab_counts = $tab_counts ?? [];
    $pending_sub_counts = $pending_sub_counts ?? [];
    $fd_sub_counts = $fd_sub_counts ?? [];
    $savedAwbs = $savedAwbs ?? [];
    $live_statuses = $live_statuses ?? [];
    $perPage = (int) ($per_page ?? request()->query('per_page', 10));
    $findFilter = (string) ($filters['q'] ?? '');
    $placedFromFilter = (string) ($filters['placed_from'] ?? '');
    $placedToFilter = (string) ($filters['placed_to'] ?? '');
    $hasSearch = $findFilter !== '' || $placedFromFilter !== '' || $placedToFilter !== '';
    $pendingSub = $pendingSub ?? ($pending_subtab ?? request()->query('pending_sub', 'to_pack'));
    $fdSub = $fdSub ?? ($fd_subtab ?? request()->query('fd_sub', 'failed_delivery'));

    $pendingNav = $pendingNav ?? [
        'to_pack' => 'To Pack',
        'to_arrange' => 'To Arrange Shipment',
        'to_handover' => 'To Handover',
    ];

    $fdNav = $fdNav ?? [
        'failed_delivery' => 'Failed Delivery',
        'shipped_back' => 'Shipped Back',
        'lost_damaged' => 'Lost and Damaged',
    ];

    if (!isset($scopeLabel)) {
        $scopeLabel = null;
        if ($active_tab === 'TO_SHIP') {
            $scopeLabel = $pendingNav[$pendingSub] ?? ($tabs['TO_SHIP'] ?? null);
        } elseif ($active_tab === 'FAILED_DELIVERY') {
            $scopeLabel = $fdNav[$fdSub] ?? ($tabs['FAILED_DELIVERY'] ?? null);
        } elseif ($active_tab !== 'ALL') {
            $scopeLabel = $tabs[$active_tab] ?? null;
        }
    }

    $lzSortLabels = $lzSortLabels ?? [
        'created_desc'           => 'Created, newest first',
        'created_asc'            => 'Created, oldest first',
        'confirmed_created_desc' => 'Lazada create time, newest first',
        'confirmed_created_asc'  => 'Lazada create time, oldest first',
        'confirmed_updated_desc' => 'Last update, newest first',
        'confirmed_updated_asc'  => 'Last update, oldest first',
        'promised_shipping_asc'  => 'Ship-by time, soonest first',
        'promised_shipping_desc' => 'Ship-by time, latest first',
    ];
@endphp

@php
    $fqStates = ['success' => 'good', 'warning' => 'warn', 'info' => 'info', 'danger' => 'bad', 'neutral' => 'neutral'];

    $lzTabLinks = [];
    foreach ($tabs as $key => $label) {
        $lzTabLinks[] = [
            'label' => $label,
            'count' => $tab_counts[$key] ?? null,
            'url' => $panelSelfUrl(['tab' => $key], ['page', 'pending_sub', 'fd_sub', 'courier']),
            'current' => $active_tab === strtoupper((string) $key),
            'alarm' => $key === \App\Support\OrderAttention::TAB,
        ];
    }
    $lzStepLinks = [];
    foreach ($pendingNav as $k => $lbl) {
        $lzStepLinks[] = [
            'label' => $lbl,
            'count' => $pending_sub_counts[$k] ?? null,
            'url' => $panelSelfUrl(['tab' => 'TO_SHIP', 'pending_sub' => $k], ['page', 'courier']),
            'current' => $pendingSub === $k || ($pendingSub === '' && $k === 'to_pack'),
        ];
    }
    $lzFdLinks = [];
    foreach ($fdNav as $k => $lbl) {
        $lzFdLinks[] = [
            'label' => $lbl,
            'count' => $fd_sub_counts[$k] ?? null,
            'url' => $panelSelfUrl(['tab' => 'FAILED_DELIVERY', 'fd_sub' => $k], ['page']),
            'current' => $fdSub === $k || ($fdSub === '' && $k === 'failed_delivery'),
        ];
    }
@endphp
<div class="fq-queue">
@if($last_result)
    <x-ui.banner :state="$last_result['ok'] ? 'good' : 'bad'">
        <strong>{{ $last_result['ok'] ? 'Done' : 'Failed' }}</strong>@if(!empty($last_result['message'])) {{ $last_result['message'] }}@endif
    </x-ui.banner>
@endif

@push('fq-actions')
    <x-ui.button :href="$panelReturnsUrl ?? route('ext.lazada.orders.returns')">Returns and refunds</x-ui.button>
    @if($canManageLazadaOrders)
        <x-ui.button variant="primary" data-open="lazada-sync">Sync orders</x-ui.button>
    @endif
@endpush

<div class="ltools fq-tools">
    <x-fulfillment.segments :links="$lzTabLinks" label="Order status" />
    @unless($panelInHub ?? false)
        <div class="fq-tools__end">@stack('fq-actions')</div>
    @endunless
</div>

@include('partials.order-attention-note', ['activeTab' => $active_tab, 'attention' => $attention ?? [], 'mappingUrl' => $attention_mapping_url ?? null])

<div class="ltools fq-tools">
    <form class="ltools__search ltools__search--wide" method="GET" action="{{ $panelBaseUrl }}" role="search" aria-label="Lazada orders" id="orders-filter">
        @foreach($panelHiddenParams as $panelHiddenKey => $panelHiddenValue)
            <input type="hidden" name="{{ $panelHiddenKey }}" value="{{ $panelHiddenValue }}">
        @endforeach
        <input type="hidden" name="tab" value="{{ $active_tab }}">
        @if($active_tab === 'TO_SHIP')
            <input type="hidden" name="pending_sub" value="{{ $pendingSub }}">
            @if(($filters['courier'] ?? '') !== '')
                <input type="hidden" name="courier" value="{{ $filters['courier'] }}">
            @endif
        @endif
        @if($active_tab === 'FAILED_DELIVERY')
            <input type="hidden" name="fd_sub" value="{{ $fdSub }}">
        @endif
        @if($perPage !== 10)
            <input type="hidden" name="per_page" value="{{ $perPage }}">
        @endif
        <label class="lsearch">
            <span class="sr-only">Find an order by order number, customer, product or tracking</span>
            <x-ui.icon name="search" />
            <input class="input" type="search" name="q" value="{{ $findFilter }}" placeholder="Order no, customer, product or tracking" maxlength="200">
        </label>
        <label class="lfilter fq-date">
            <span class="fq-date__label">Placed from</span>
            <input class="input mono" type="date" name="placed_from" value="{{ $placedFromFilter }}">
        </label>
        <label class="lfilter fq-date">
            <span class="fq-date__label">to</span>
            <input class="input mono" type="date" name="placed_to" value="{{ $placedToFilter }}">
        </label>
        <label class="lfilter">
            <span class="sr-only">Sort orders</span>
            <select class="select" name="sort">
                @foreach($lzSortLabels as $value => $label)
                    <option value="{{ $value }}" @selected(($sort ?? '') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <x-ui.button type="submit">Search</x-ui.button>
    </form>
    @if($active_tab === 'TO_SHIP')
        <x-fulfillment.segments :links="$lzStepLinks" label="To Ship step" />
        @if($pendingSub !== '')
            <x-fulfillment.courier-strip :tally="$courier_tally ?? []" :self-url="$panelSelfUrl" />
        @endif
    @endif
    @if($active_tab === 'FAILED_DELIVERY')
        <x-fulfillment.segments :links="$lzFdLinks" label="Delivery failure type" />
    @endif
    @if($hasSearch)
        <x-ui.button variant="ghost" class="ltools__clear" :href="$panelUrl(['tab' => $active_tab, 'per_page' => $perPage])">Clear search</x-ui.button>
    @endif
</div>
<p class="note">Lazada sends customer names already masked, so the rows show "J*******e" and a name typed here will not match. Order number, product and the date range all search normally.</p>

@if($orders->count() === 0)
    @php
        if ($hasSearch) {
            $lzEmptyDesc = 'Nothing matches that search. Clear it to see the full list.';
        } elseif ($active_tab !== 'ALL') {
            $lzEmptyDesc = 'No orders in ' . ($scopeLabel ?? $active_tab) . ' right now.';
        } else {
            $lzEmptyDesc = $canManageLazadaOrders
                ? 'Nothing has been synced yet. Sync orders to pull them from Lazada.'
                : 'Nothing has been synced yet. Someone with permission to sync orders needs to pull them from Lazada first.';
        }

        $emptyFiltered = (isset($active_tab) && strtoupper((string) $active_tab) !== 'ALL')
            || collect(request()->except(array_merge(array_keys($panelHiddenParams ?? []), ['page'])))
            ->filter(fn ($v, $k) => $v !== null && $v !== '' && !($k === 'tab' && $v === 'ALL'))
            ->isNotEmpty();
    @endphp
    <section class="sheet" aria-label="Lazada orders">
        <x-ui.empty :icon="$hasSearch ? 'search' : 'inbox'" title="No orders here" :line="$lzEmptyDesc">
            @if($emptyFiltered)
                <x-ui.button :href="isset($active_tab) ? $panelUrl(['tab' => 'ALL']) : $panelUrl()">Show all orders</x-ui.button>
            @endif
        </x-ui.empty>
    </section>
@else
    @php \App\Support\Fulfillment\BuyerNotes::prime(collect($orders)->pluck('sales_order_id')); @endphp
    <x-ui.table grouped :caption="'Lazada orders' . ($active_tab !== 'ALL' && isset($tabs[$active_tab]) ? ' in ' . $tabs[$active_tab] : '')" phone="cards" class="fq-table" data-order-selection>
        <x-slot:bulk>
            <x-ui.bulk-bar>
                <form method="POST" action="{{ route('fulfillment.print.pick', ['channel' => 'lazada']) }}" id="lazada-print-pick" class="fq-bulk" target="_blank">
                    @csrf
                    <x-ui.button size="row" type="submit">Print pick list</x-ui.button>
                    <x-ui.button size="row" type="submit" formaction="{{ route('fulfillment.print.packing', ['channel' => 'lazada']) }}">Print packing lists</x-ui.button>
                    @if($canManageLazadaOrders && $pendingSub === 'to_pack' && ($active_tab ?? '') === 'TO_SHIP')
                        <x-ui.button size="row" variant="primary" type="submit"
                                     formaction="{{ route('ext.lazada.orders.bulk_pack_print') }}"
                                     data-pc-channel="lazada" data-pc-bulk="ids[]"
                                     formtarget="_self"
                                     data-confirm="Pack the selected orders on Lazada? This creates a package for each one and cannot be undone from here."
                                     data-confirm-count="Pack :n selected orders on Lazada? This creates a package for each one and cannot be undone from here."
                                     data-confirm-label="Pack and print"
                                     data-busy="Packing the selected orders on Lazada"
                                     data-busy-count="Packing :n orders on Lazada">Pack and print selected</x-ui.button>
                    @endif
                </form>
            </x-ui.bulk-bar>
        </x-slot:bulk>
        <x-slot:head>
            <tr>
                <th class="fq-col-items"><span class="th-check"><label class="checkcell"><x-ui.checkbox bare label="Select every order on this page" data-all-check /></label><span>Products</span></span></th>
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

                $orderId = $o->order_id ?? ($raw['order_number'] ?? $raw['order_id'] ?? $raw['orderId'] ?? $raw['id'] ?? null);

                $status = $o->status ?? ($raw['statuses'] ?? $raw['status'] ?? null);
                $liveStatus = $orderId ? ($live_statuses[$orderId] ?? null) : null;
                if ($liveStatus !== null && $liveStatus !== '') { $status = $liveStatus; }
                if (is_array($status)) $status = implode(', ', $status);
                $statusStr = is_string($status) ? $status : '';

                $statusNorm = strtolower(trim($statusStr));
                $isUnpaid = ($statusNorm === 'unpaid');
                $isCanceled = in_array($statusNorm, ['canceled', 'cancelled'], true);
                $isToPack = in_array($statusNorm, ['pending', 'repacked'], true);
                $isToArrange = ($statusNorm === 'packed');
                $isToHandover = ($statusNorm === 'ready_to_ship');

                $created = $o->order_created_at
                    ? $o->order_created_at->format('Y-m-d H:i')
                    : ($raw['created_at'] ?? $raw['createdAt'] ?? $raw['created_time'] ?? null);

                $customer = (string) ($raw['customer_first_name'] ?? $raw['customer_name'] ?? $raw['buyer_name'] ?? '');

                $items = [];
                if (method_exists($o, 'products') && $o->relationLoaded('products')) {
                    $items = $o->products ? $o->products->toArray() : [];
                }
                if (empty($items)) {
                    $items = $raw['order_items'] ?? $raw['items'] ?? $raw['orderItems'] ?? [];
                    if (!is_array($items)) $items = [];
                }

                $groupedItems = \App\Support\Fulfillment\OrderItemGrouper::group($items);

                $displayItems = $groupedItems !== [] ? $groupedItems : [[]];
                $lineCount = count($displayItems);
                $itemCount = count($groupedItems);

                $totalAmount = $raw['price'] ?? $raw['total_amount'] ?? $raw['total_price'] ?? $raw['order_amount'] ?? $raw['amount'] ?? null;

                $currencyCode = (string) ($raw['currency'] ?? '');

                $paymentMethod = $raw['payment_method'] ?? $raw['payment_method_type'] ?? $raw['paymentMethod'] ?? $raw['payment_method_name'] ?? null;
                if (is_array($paymentMethod)) $paymentMethod = implode(', ', $paymentMethod);
                $paymentMethod = is_string($paymentMethod) ? trim($paymentMethod) : null;
                $paymentBadge = $paymentMethod;
                if (!$paymentBadge) {
                    $isCod = $raw['is_cod'] ?? $raw['cod'] ?? $raw['cash_on_delivery'] ?? null;
                    if ($isCod === true || (string) $isCod === '1') {
                        $paymentBadge = 'COD';
                    }
                }

                $detail = (isset($raw['_detail']) && is_array($raw['_detail'])) ? $raw['_detail'] : [];
                $firstItemRaw = [];
                if ($o->products && $o->products->isNotEmpty()) {
                    $fir = $o->products->first()->raw ?? null;
                    if (is_array($fir)) $firstItemRaw = $fir;
                }

                $pick = function (array $keys) use ($firstItemRaw, $detail, $raw) {
                    foreach ([$firstItemRaw, $detail, $raw] as $src) {
                        foreach ($keys as $k) {
                            $v = $src[$k] ?? null;
                            if (is_array($v)) $v = implode(', ', $v);
                            if (is_string($v) && trim($v) !== '') return trim($v);
                        }
                    }
                    return null;
                };

                $courier = $pick(['shipment_provider', 'shipping_provider', 'shipping_provider_name']);
                $deliveryMethod = $pick(['shipping_type', 'delivery_type']);
                $trackingNo = $pick(['tracking_code', 'tracking_number', 'tracking_code_pre']);

                $awaitingShip = $isToPack || $isToArrange || $isToHandover;
                $shipBy = 0;
                if ($awaitingShip) {
                    $tsRaw = $pick(['sla_time_stamp', 'promised_shipping_time']);
                    if (is_numeric($tsRaw) && (int) $tsRaw > 0) {
                        $shipBy = (int) $tsRaw;
                        if ($shipBy > 1000000000000) $shipBy = (int) ($shipBy / 1000);
                    } else {
                        $slaText = $pick(['fulfillment_sla']);
                        if ($slaText && preg_match('/(\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}:\d{2})/', $slaText, $m)) {
                            $parsed = strtotime(str_replace('T', ' ', $m[1]));
                            if ($parsed) $shipBy = $parsed;
                        }
                    }
                }

                $tone = \App\Support\ChannelStatusTone::toneFor('lazada.orders', $statusStr);
                $statusLabel = \App\Support\ChannelStatusTone::labelFor('lazada.orders', $statusStr);

                $hasAwb = $orderId ? (bool) ($savedAwbs[$orderId] ?? false) : false;

                $showsAwbButton = $orderId && (
                    ($canManageLazadaOrders && ($isToArrange || $isToHandover))
                    || (!$canManageLazadaOrders && !$isToPack && $hasAwb)
                    || ($canManageLazadaOrders && !$isToPack && !$isToArrange && !$isToHandover && !$isCanceled && $hasAwb)
                );
            @endphp
            @php $fqSpan = max(1, count($groupedItems)); @endphp
            <tbody class="tgroup" data-order="{{ $o->id }}">
                <x-fulfillment.order-head :cols="7" :number="$orderId" :href="$orderId ? route('ext.lazada.orders.show', ['orderId' => $orderId]) : null" :customer="$customer" :count="$itemCount" :sales="$o->sales_order_id" :sales-href="$o->sales_order_id ? url('/sales/orders/' . $o->sales_order_id) : null" :date="$created" :note="$o->sales_order_id">
                    <x-slot:check><label class="checkcell"><x-ui.checkbox bare :label="'Select order ' . $orderId" name="ids[]" :value="$o->id" form="lazada-print-pick" data-row-check /></label></x-slot:check>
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
                        @if($paymentBadge)<span class="rowsub">{{ \App\Support\ChannelStatusTone::labelFor('lazada.payment', $paymentBadge) }}</span>@endif
                    </td>
                    <td class="fq-col-courier tgroup__span" rowspan="{{ $fqSpan }}" data-label="Courier">
                        @if($courier)
                            <span class="fq-courier">{{ $courier }}</span>
                            @if($trackingNo)<span class="rowsub mono">{{ $trackingNo }}</span>@endif
                            @if($deliveryMethod)<span class="rowsub">{{ $deliveryMethod }}</span>@endif
                        @else
                            <span class="rowsub">None</span>
                        @endif
                    </td>
                    <td class="fq-col-status tgroup__span" rowspan="{{ $fqSpan }}" data-label="Status">
                        <x-ui.badge :state="$fqStates[$tone] ?? 'neutral'">{{ $statusLabel }}</x-ui.badge>
                        <x-sla-chip :deadline="$shipBy" />
                    </td>
                    <td class="fq-col-act tgroup__span" rowspan="{{ $fqSpan }}" data-label="">
                        @if($orderId)
                            <div class="fq-acts">
                                @if(!$isUnpaid && $canManageLazadaOrders && $isToPack)
                                    <form method="POST" action="{{ route('ext.lazada.orders.pack_print', ['orderId' => $orderId]) }}"
                                          data-pc-channel="lazada" data-pc-order="{{ $o->id }}"
                                          data-busy="Packing this order on Lazada">
                                        @csrf
                                        <x-ui.button size="row" type="submit"
                                            data-confirm="Pack this order now?"
                                            data-confirm-text="This creates the packages and makes the waybill available."
                                            data-confirm-label="Pack and print">Pack and print</x-ui.button>
                                    </form>
                                @elseif(!$isUnpaid && $canManageLazadaOrders && $isToArrange)
                                    <form method="POST" action="{{ route('ext.lazada.orders.rts', ['orderId' => $orderId]) }}"
                                          data-busy="Arranging shipment on Lazada">
                                        @csrf
                                        <x-ui.button size="row" type="submit"
                                            data-confirm="Arrange shipment for this order?"
                                            data-confirm-text="Lazada will mark it ready to ship."
                                            data-confirm-label="Arrange shipment">Arrange shipment</x-ui.button>
                                    </form>
                                @elseif(!$isUnpaid && $canManageLazadaOrders && $isToHandover)
                                    <x-ui.button size="row" :href="route('ext.lazada.orders.awb', ['orderId' => $orderId])" target="_blank" rel="noopener">Print waybill</x-ui.button>
                                @endif
                                <x-ui.row-menu :label="'Actions for order ' . $orderId" :id="'lz-menu-' . $o->id">
                                    <x-ui.menu-item icon="eye" :href="route('ext.lazada.orders.show', ['orderId' => $orderId])">View order</x-ui.menu-item>
                                    @if($o->sales_order_id)
                                        <x-ui.menu-item icon="receipt" :href="url('/sales/orders/' . $o->sales_order_id)">Sales order {{ $o->sales_order_id }}</x-ui.menu-item>
                                    @endif
                                    @if(!$isUnpaid)
                                        @if($canManageLazadaOrders && $isToArrange)
                                            <x-ui.menu-item icon="file" :href="route('ext.lazada.orders.awb', ['orderId' => $orderId])" target="_blank" rel="noopener">Print waybill</x-ui.menu-item>
                                        @elseif(!$canManageLazadaOrders && !$isToPack && $hasAwb)
                                            <x-ui.menu-item icon="file" :href="route('ext.lazada.orders.awb', ['orderId' => $orderId])" target="_blank" rel="noopener">Print waybill</x-ui.menu-item>
                                        @elseif($canManageLazadaOrders && !$isToPack && !$isToArrange && !$isToHandover && !$isCanceled && $hasAwb)
                                            <x-ui.menu-item icon="file" :href="route('ext.lazada.orders.awb', ['orderId' => $orderId])" target="_blank" rel="noopener">Print waybill</x-ui.menu-item>
                                        @endif
                                        @if(!$isCanceled && !$isToPack)
                                            <x-ui.menu-item icon="truck" class="btnLzLogistics" data-url="{{ route('ext.lazada.orders.logistics_trace', ['orderId' => $orderId]) }}">Tracking</x-ui.menu-item>
                                            <x-ui.menu-item icon="file" :href="route('ext.lazada.orders.packing_list', ['orderId' => $orderId])" target="_blank" rel="noopener">Packing list</x-ui.menu-item>
                                            <x-ui.menu-item icon="file" :href="route('ext.lazada.orders.pick_list', ['orderId' => $orderId])" target="_blank" rel="noopener">Pick list</x-ui.menu-item>
                                        @endif
                                        @if($canManageLazadaOrders && $isToArrange)
                                            <hr class="menu__sep">
                                            <form method="POST" action="{{ route('ext.lazada.orders.recreate_package', ['orderId' => $orderId]) }}" data-busy="Recreating the package">
                                                @csrf
                                                <x-ui.menu-item icon="box" type="submit"
                                                    data-confirm="Recreate the package locally?"
                                                    data-confirm-text="Lazada may still keep the original package."
                                                    data-confirm-label="Recreate package">Recreate package</x-ui.menu-item>
                                            </form>
                                        @endif
                                    @endif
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

@if($canManageLazadaOrders)
    <x-ui.modal id="lazada-sync" title="Sync orders">
        <form method="POST" action="{{ route('ext.lazada.orders.fetch') }}" id="formFetchLazadaOrders" class="fq-sync">
            @csrf
            <div class="fq-sync__dates">
                <x-ui.input type="date" name="date_from" id="lzDateFrom" label="Pull orders from" mono
                    :value="request('date_from', now()->subDays(15)->format('Y-m-d'))" />
                <x-ui.input type="date" name="date_to" id="lzDateTo" label="Pull orders to" mono
                    :value="request('date_to', now()->format('Y-m-d'))" />
            </div>
            <p class="note fq-sync__note">Fetch pulls the orders created between these dates. Update statuses uses the same two dates, so both are required.</p>
        </form>
        <x-slot:foot>
            <x-ui.button type="submit" form="formFetchLazadaOrders" id="btnUpdateOrders" data-close
                formaction="{{ route('ext.lazada.orders.update_statuses') }}"
                data-confirm="Re-read the statuses of Lazada orders in the chosen dates?"
                data-confirm-text="Existing orders are updated in place; no new orders are pulled."
                data-confirm-label="Update statuses">Update statuses</x-ui.button>
            <x-ui.button variant="primary" type="submit" form="formFetchLazadaOrders" id="btnFetchOrders" data-close
                data-confirm="Fetch Lazada orders for the chosen dates?"
                data-confirm-text="Any order that has not been seen before will adjust stock."
                data-confirm-label="Fetch orders">Fetch orders</x-ui.button>
        </x-slot:foot>
    </x-ui.modal>
@endif
</div>

<div class="fq-overlays">
@if($canManageLazadaOrders)
    <x-channel.order-fetch channel="lazada" :store-id="\Extensions\Lazada\Models\LazadaStore::defaultStore()?->id" form-id="formFetchLazadaOrders" channel-label="Lazada"
        :begin-url="route('ext.lazada.orders.fetch_run_begin')" :step-url="route('ext.lazada.orders.fetch_run_step', ['run' => 0])" :stop-url="route('ext.lazada.orders.fetch_run_stop', ['run' => 0])" :state-url="route('ext.lazada.orders.fetch_run_state', ['run' => 0])" />
@endif
<div id="lzLoadingOverlay" class="modal-backdrop" data-busy-overlay>
    <div class="modal co-modal co-modal--sm">
        <div class="co-progress">
            <span class="co-spinner co-spinner--lg" aria-hidden="true"></span>
            <div>
                <div id="lzLoadingTitle" class="co-progress__title" data-busy-title>Fetching orders</div>
                <div class="co-progress__note">Please keep this tab open.</div>
            </div>
        </div>
    </div>
</div>

</div>

<div>
@if($canManageLazadaOrders)
    <div class="overlay" id="lzPackPrintModal" hidden>
        <div class="modal" role="dialog" aria-modal="true" aria-labelledby="lzPackPrintModal-title">
            <div class="modal__head">
                <h2 class="modal__title" id="lzPackPrintModal-title">Packed</h2>
                <x-ui.button variant="ghost" icon="x" label="Close" id="btnClosePackPrint" data-close />
            </div>
            <div class="modal__body">
                <p class="rowsub">Order <strong class="mono" id="lzPackPrintOrder"></strong></p>
                <x-fulfillment.parcel :parcel="$pack_print_parcel ?? null" />
                <p class="note">Close this and the order waits in To Arrange Shipment.</p>
            </div>
            <div class="modal__foot">
                <form method="POST" id="formRecreatePackage" action="#" data-busy="Recreating the package">
                    @csrf
                    <x-ui.button type="submit">Recreate package</x-ui.button>
                </form>
                <a href="#" id="linkPrintOnly" class="btn btn--secondary" target="_blank" rel="noopener">Print only</a>
                <form method="POST" id="formShipPrint" action="#" data-busy="Arranging shipment on Lazada">
                    @csrf
                    <x-ui.button variant="primary" type="submit">Ship and print</x-ui.button>
                </form>
            </div>
        </div>
    </div>
@endif

@if(!empty($bulk_pack))
    @php $lzBulk = $bulk_pack; @endphp
    <div class="overlay" id="lzBulkPackModal" hidden>
        <div class="modal modal--wide" role="dialog" aria-modal="true" aria-labelledby="lzBulkPackModal-title">
            <div class="modal__head">
                <h2 class="modal__title" id="lzBulkPackModal-title">{{ $lzBulk['packed'] }} of {{ $lzBulk['total'] }} packed</h2>
                <x-ui.button variant="ghost" icon="x" label="Close" id="btnCloseBulkPack" data-close />
            </div>
            <div class="modal__body">
                <div class="kvs">
                    @foreach($lzBulk['outcomes'] as $lzOut)
                        @php
                            $lzOutState = match ($lzOut['state']) {
                                'packed' => 'good',
                                'already' => 'info',
                                'sof' => 'warn',
                                default => 'bad',
                            };
                            $lzOutWord = match ($lzOut['state']) {
                                'packed' => 'Packed',
                                'already' => 'Was packed',
                                'sof' => 'Skipped',
                                'gone' => 'Gone',
                                default => 'Failed',
                            };
                        @endphp
                        <div class="kv">
                            <span>
                                @if($lzOut['order_id'] !== '')
                                    <span class="mono">{{ $lzOut['order_id'] }}</span>
                                @else
                                    <span class="fq-muted">Order {{ $lzOut['local_id'] }}</span>
                                @endif
                                <small>{{ $lzOut['message'] }}</small>
                            </span>
                            <span><x-ui.badge :state="$lzOutState">{{ $lzOutWord }}</x-ui.badge></span>
                        </div>
                    @endforeach
                </div>
            </div>
            <div class="modal__foot">
                <x-ui.button id="btnBulkPackDone" data-close>Close</x-ui.button>
                @if(!empty($lzBulk['packed_ids']))
                    <form method="POST" action="{{ route('ext.lazada.orders.bulk_awb') }}" target="_blank">
                        @csrf
                        @foreach($lzBulk['packed_ids'] as $lzPackedId)
                            <input type="hidden" name="ids[]" value="{{ $lzPackedId }}">
                        @endforeach
                        <x-ui.button variant="primary" type="submit">Print {{ count($lzBulk['packed_ids']) }} {{ count($lzBulk['packed_ids']) === 1 ? 'waybill' : 'waybills' }}</x-ui.button>
                    </form>
                @endif
            </div>
        </div>
    </div>
@endif
</div>

@include('ext-lazada::orders._modals')

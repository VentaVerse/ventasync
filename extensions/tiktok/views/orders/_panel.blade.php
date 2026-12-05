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

    $canManageTiktokOrders = $canManageTiktokOrders
        ?? (auth()->user()?->hasPermission('manage_tiktok/order') ?? false);

    $tabs = $tabs ?? [];
    $active_tab = strtoupper((string) ($active_tab ?? 'ALL'));
    $tab_counts = $tab_counts ?? [];
    $courier_tally = $courier_tally ?? [];
    $perPage = (int) ($per_page ?? request()->query('per_page', 10));
    $findFilter = (string) ($filters['q'] ?? '');
    $placedFromFilter = (string) ($filters['placed_from'] ?? '');
    $placedToFilter = (string) ($filters['placed_to'] ?? '');
    $hasSearch = $findFilter !== '' || $placedFromFilter !== '' || $placedToFilter !== '';
    $pendingSub = $pendingSub ?? ($pending_sub ?? request()->query('pending_sub', 'to_pack'));

    $pendingNav = $pendingNav ?? [
        'to_pack' => 'To Pack',
        'to_handover' => 'To Handover',
    ];

    if (!isset($scopeLabel)) {
        $scopeLabel = null;
        if ($active_tab === 'TO_SHIP') {
            $scopeLabel = $pendingNav[$pendingSub] ?? ($tabs['TO_SHIP'] ?? null);
        } elseif ($active_tab !== 'ALL') {
            $scopeLabel = $tabs[$active_tab] ?? null;
        }
    }

    $fqStates = ['success' => 'good', 'warning' => 'warn', 'info' => 'info', 'danger' => 'bad', 'neutral' => 'neutral'];

    $ttSortLabels = $ttSortLabels ?? [
        'created_desc' => 'Created, newest first',
        'created_asc'  => 'Created, oldest first',
        'ship_by_asc'  => 'Ship-by time, soonest first',
        'ship_by_desc' => 'Ship-by time, latest first',
    ];

    $ttTabLinks = [];
    foreach ($tabs as $key => $label) {
        $ttTabLinks[] = [
            'label' => $label,
            'count' => $tab_counts[$key] ?? null,
            'url' => $panelSelfUrl(['tab' => $key], ['page', 'pending_sub', 'courier']),
            'current' => $active_tab === strtoupper((string) $key),
            'alarm' => $key === \App\Support\OrderAttention::TAB,
        ];
    }
    $ttStepLinks = [];
    foreach ($pendingNav as $k => $lbl) {
        $ttStepLinks[] = [
            'label' => $lbl,
            'count' => $tab_counts[$k] ?? null,
            'url' => $panelSelfUrl(['tab' => 'TO_SHIP', 'pending_sub' => $k], ['page', 'courier']),
            'current' => $pendingSub === $k || ($pendingSub === '' && $k === 'to_pack'),
        ];
    }
@endphp

<div class="fq-queue">
@if($last_result)
    <x-ui.banner :state="$last_result['ok'] ? 'good' : 'bad'">
        <strong>{{ $last_result['ok'] ? 'Done' : 'Failed' }}</strong>@if(!empty($last_result['message'])) {{ $last_result['message'] }}@endif
        @if(!empty($last_result['awb_url']))
            <x-slot:action><x-ui.button size="row" :href="$last_result['awb_url']" target="_blank" rel="noopener">Print waybill</x-ui.button></x-slot:action>
        @endif
    </x-ui.banner>
@endif

@push('fq-actions')
    <x-ui.button :href="$panelReturnsUrl ?? route('ext.tiktok.orders.returns')">Returns and refunds</x-ui.button>
    @if($canManageTiktokOrders)
        <x-ui.button variant="primary" data-open="tiktok-sync">Sync orders</x-ui.button>
    @endif
@endpush

<div class="ltools fq-tools">
    <x-fulfillment.segments :links="$ttTabLinks" label="Order status" />
    @unless($panelInHub ?? false)
        <div class="fq-tools__end">@stack('fq-actions')</div>
    @endunless
</div>

@include('partials.order-attention-note', ['activeTab' => $active_tab, 'attention' => $attention ?? [], 'mappingUrl' => $attention_mapping_url ?? null])

<div class="ltools fq-tools">
    <form class="ltools__search ltools__search--wide" method="GET" action="{{ $panelBaseUrl }}" role="search" aria-label="TikTok orders" id="orders-filter">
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
                @foreach($ttSortLabels as $value => $label)
                    <option value="{{ $value }}" @selected(($sort ?? '') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <x-ui.button type="submit">Search</x-ui.button>
    </form>
    @if($active_tab === 'TO_SHIP')
        <x-fulfillment.segments :links="$ttStepLinks" label="To Ship step" />
        @if($pendingSub !== '')
            <x-fulfillment.courier-strip :tally="$courier_tally ?? []" :self-url="$panelSelfUrl" />
        @endif
    @endif
    @if($hasSearch)
        <x-ui.button variant="ghost" class="ltools__clear" :href="$panelUrl(['tab' => $active_tab, 'per_page' => $perPage])">Clear search</x-ui.button>
    @endif
</div>

@if($orders->count() === 0)
    @php
        if ($hasSearch) {
            $ttEmptyDesc = 'Nothing matches that search. Clear it to see the full list.';
        } elseif ($active_tab !== 'ALL') {
            $ttEmptyDesc = 'No orders in ' . ($scopeLabel ?? $active_tab) . ' right now.';
        } else {
            $ttEmptyDesc = $canManageTiktokOrders
                ? 'Nothing has been synced yet. Sync orders to pull them from TikTok Shop.'
                : 'Nothing has been synced yet. Someone with permission to sync orders needs to pull them from TikTok Shop first.';
        }

        $emptyFiltered = (isset($active_tab) && strtoupper((string) $active_tab) !== 'ALL')
            || collect(request()->except(array_merge(array_keys($panelHiddenParams ?? []), ['page'])))
            ->filter(fn ($v, $k) => $v !== null && $v !== '' && !($k === 'tab' && $v === 'ALL'))
            ->isNotEmpty();
    @endphp
    <section class="sheet" aria-label="TikTok orders">
        <x-ui.empty :icon="$hasSearch ? 'search' : 'inbox'" title="No orders here" :line="$ttEmptyDesc">
            @if($emptyFiltered)
                <x-ui.button :href="isset($active_tab) ? $panelUrl(['tab' => 'ALL']) : $panelUrl()">Show all orders</x-ui.button>
            @endif
        </x-ui.empty>
    </section>
@else
    @php \App\Support\Fulfillment\BuyerNotes::prime(collect($orders)->pluck('sales_order_id')); @endphp
    <x-ui.table grouped :caption="'TikTok orders' . ($active_tab !== 'ALL' && isset($tabs[$active_tab]) ? ' in ' . $tabs[$active_tab] : '')" phone="cards" class="fq-table" data-order-selection>
        <x-slot:bulk>
            <x-ui.bulk-bar>
                <form method="POST" action="{{ route('fulfillment.print.pick', ['channel' => 'tiktok']) }}" id="tiktok-print-pick" class="fq-bulk" target="_blank">
                    @csrf
                    <x-ui.button size="row" type="submit">Print pick list</x-ui.button>
                    <x-ui.button size="row" type="submit" formaction="{{ route('fulfillment.print.packing', ['channel' => 'tiktok']) }}">Print packing lists</x-ui.button>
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
                $raw = is_array($o->raw) ? $o->raw : [];
                $orderId = (string) ($o->order_id ?? '');
                $status = (string) ($o->status ?? '');

                $created = $o->order_created_at ? $o->order_created_at->format('Y-m-d H:i') : null;
                $customer = (string) ($o->customer_name ?? '');

                $rawItems = $o->products ? $o->products->toArray() : [];
                $grouped = [];
                foreach ($rawItems as $ri) {
                    $riName = (string) ($ri['name'] ?? '');
                    $riSku = (string) ($ri['sku'] ?? '');
                    $riVariation = (string) ($ri['variation'] ?? '');
                    $riVarNorm = mb_strtolower(trim($riVariation));
                    if (in_array($riVarNorm, ['', 'blank', 'null', 'n/a', 'na', 'none', '-', '--', 'default'], true)) {
                        $riVariation = '';
                    }
                    $riQty = (int) ($ri['quantity'] ?? 1);
                    if ($riQty < 1) { $riQty = 1; }

                    $key = mb_strtolower(trim($riSku)) . '|' . mb_strtolower(trim($riName)) . '|' . mb_strtolower(trim($riVariation));
                    if (!isset($grouped[$key])) {
                        $grouped[$key] = $ri;
                        $grouped[$key]['quantity'] = $riQty;
                        $grouped[$key]['variation'] = $riVariation;
                    } else {
                        $grouped[$key]['quantity'] += $riQty;
                        if (empty($grouped[$key]['image']) && !empty($ri['image'])) {
                            $grouped[$key]['image'] = $ri['image'];
                        }
                    }
                }
                $groupedItems = array_values($grouped);

                $lineItems = array_map(function ($it) {
                    $sale = $it['sale_price'] ?? null;
                    $it['price'] = (is_numeric($sale) && (float) $sale > 0) ? $sale : ((is_numeric($it['item_price'] ?? null) && (float) $it['item_price'] > 0) ? $it['item_price'] : null);
                    return $it;
                }, $groupedItems);

                $payment = (isset($raw['payment']) && is_array($raw['payment'])) ? $raw['payment'] : [];
                $totalAmount = $payment['total_amount'] ?? $payment['product_total_amount'] ?? null;

                $currencyCode = (string) ($payment['currency'] ?? '');

                $courier = (string) ($raw['shipping_provider'] ?? '');
                $trackingNo = (string) ($raw['tracking_number'] ?? '');
                if ($courier === '' && !empty($raw['line_items'])) {
                    $firstLi = is_array($raw['line_items'][0] ?? null) ? $raw['line_items'][0] : [];
                    $courier = (string) ($firstLi['shipping_provider_name'] ?? '');
                    if ($trackingNo === '') {
                        $trackingNo = (string) ($firstLi['tracking_number'] ?? '');
                    }
                }

                $ttAddr = is_array($raw['recipient_address'] ?? null) ? $raw['recipient_address'] : [];
                $ttCity = null;
                foreach ((array) ($ttAddr['district_info'] ?? []) as $lvl) {
                    if (is_array($lvl) && preg_match('/city|municipal/i', (string) ($lvl['address_level_name'] ?? '')) && trim((string) ($lvl['address_name'] ?? '')) !== '') {
                        $ttCity = trim((string) $lvl['address_name']);
                        break;
                    }
                }
                if ($ttCity === null) {
                    foreach (['city', 'district', 'state'] as $k) {
                        if (is_string($ttAddr[$k] ?? null) && trim($ttAddr[$k]) !== '') { $ttCity = trim($ttAddr[$k]); break; }
                    }
                }
                $ttParcel = \App\Support\Fulfillment\PackedParcel::fromItems(array_map(function ($it) {
                    $it['image'] = !empty($it['image']) ? $it['image'] : \App\Support\CatalogImages::urlFor($it['sku'] ?? '');
                    return $it;
                }, $groupedItems), $courier, $ttCity);

                $isToPack = ($status === 'AWAITING_SHIPMENT');
                $isToHandover = ($status === 'AWAITING_COLLECTION');
                $isShipped = in_array($status, ['IN_TRANSIT', 'DELIVERED', 'COMPLETED'], true);
                $showsWaybill = $isToHandover || $isShipped;

                $awaitingShip = $isToPack || $isToHandover;
                $shipBy = $awaitingShip ? (int) ($raw['tts_sla_time'] ?? 0) : 0;

                $tone = \App\Support\ChannelStatusTone::toneFor('tiktok.orders', $status);
                $statusLabel = \App\Support\ChannelStatusTone::labelFor('tiktok.orders', $status);
            @endphp
            @php $fqSpan = max(1, count($lineItems)); @endphp
            <tbody class="tgroup" data-order="{{ $o->id }}">
                <x-fulfillment.order-head :cols="7" :number="$orderId" :href="$orderId !== '' ? route('ext.tiktok.orders.show', $o->id) : null" :customer="$customer" :count="count($lineItems)" :sales="$o->sales_order_id" :sales-href="$o->sales_order_id ? url('/sales/orders/' . $o->sales_order_id) : null" :date="$created" :note="$o->sales_order_id">
                    <x-slot:check><label class="checkcell"><x-ui.checkbox bare :label="'Select order ' . $orderId" name="ids[]" :value="$o->id" form="tiktok-print-pick" data-row-check /></label></x-slot:check>
                </x-fulfillment.order-head>
                <x-fulfillment.lines :items="$lineItems" :order="$o->sales_order_id" :currency="$currencyCode">
                    <td class="num fq-col-total tgroup__span" rowspan="{{ $fqSpan }}" data-label="Total">
                        @if(is_numeric($totalAmount))
                            <span class="mono">{{ $currencyCode !== '' ? \App\Support\Money::foreign((float) $totalAmount, $currencyCode) : \App\Support\Money::base((float) $totalAmount) }}</span>
                        @elseif($totalAmount !== null && $totalAmount !== '')
                            <span class="mono">{{ $totalAmount }}</span>
                        @else
                            <span class="rowsub">Not recorded</span>
                        @endif
                        @if(!empty($raw['payment_method_name']))<span class="rowsub">{{ $raw['payment_method_name'] }}</span>@endif
                    </td>
                    <td class="fq-col-courier tgroup__span" rowspan="{{ $fqSpan }}" data-label="Courier">
                        @if($courier !== '')
                            <span class="fq-courier">{{ $courier }}</span>
                            @if($trackingNo !== '')<span class="rowsub mono">{{ $trackingNo }}</span>@endif
                        @elseif($trackingNo !== '')
                            <span class="rowsub mono">{{ $trackingNo }}</span>
                        @else
                            <span class="rowsub">None</span>
                        @endif
                    </td>
                    <td class="fq-col-status tgroup__span" rowspan="{{ $fqSpan }}" data-label="Status">
                        <x-ui.badge :state="$fqStates[$tone] ?? 'neutral'">{{ $statusLabel }}</x-ui.badge>
                        <x-sla-chip :deadline="$shipBy" />
                    </td>
                    <td class="fq-col-act tgroup__span" rowspan="{{ $fqSpan }}" data-label="">
                        <div class="fq-acts">
                            @if($isToPack && $canManageTiktokOrders)
                                <form method="POST" action="{{ route('ext.tiktok.orders.ship', $o->id) }}"
                                      data-busy="Marking shipped on TikTok Shop">
                                    @csrf
                                    <button type="button" class="btnTtShip btn btn--secondary btn--row"
                                            data-pc-channel="tiktok" data-pc-order="{{ $o->id }}"
                                            data-order-id="{{ $o->id }}"
                                            data-order-no="{{ $o->order_id ?? $o->id }}">Ship order</button>
                                </form>
                                <template data-parcel-for="{{ $o->id }}"><x-fulfillment.parcel :parcel="$ttParcel + ['sales_order_id' => $o->sales_order_id]" /></template>
                            @elseif($showsWaybill)
                                <x-ui.button size="row" :href="route('ext.tiktok.orders.awb', $o->id)" target="_blank" rel="noopener">Print waybill</x-ui.button>
                            @endif
                            <x-ui.row-menu :label="'Actions for order ' . ($orderId !== '' ? $orderId : $o->id)" :id="'tt-menu-' . $o->id">
                                <x-ui.menu-item icon="eye" :href="route('ext.tiktok.orders.show', $o->id)">View order</x-ui.menu-item>
                                @if($o->sales_order_id)
                                    <x-ui.menu-item icon="receipt" :href="url('/sales/orders/' . $o->sales_order_id)">Sales order {{ $o->sales_order_id }}</x-ui.menu-item>
                                @endif
                                @if($showsWaybill)
                                    <x-ui.menu-item icon="file" :href="route('ext.tiktok.orders.awb', $o->id)" target="_blank" rel="noopener">Print waybill</x-ui.menu-item>
                                    @if($isToHandover)
                                        <x-ui.menu-item icon="history" :href="route('ext.tiktok.orders.awb', [$o->id, 'refresh' => 1])" target="_blank" rel="noopener">Refresh waybill</x-ui.menu-item>
                                    @endif
                                    <x-ui.menu-item icon="truck" class="btnTtTracking" data-url="{{ route('ext.tiktok.orders.tracking', $o->id) }}">Tracking</x-ui.menu-item>
                                @endif
                            </x-ui.row-menu>
                        </div>
                    </td>
                </x-fulfillment.lines>
            </tbody>
        @endforeach
    </x-ui.table>
    <x-ui.pager :paginator="$orders" :default="10" :choices="[20, 50, 100]" />
@endif

@if($canManageTiktokOrders)
    <x-ui.modal id="tiktok-sync" title="Sync orders">
        <form method="POST" action="{{ route('ext.tiktok.orders.fetch') }}" id="formFetchTiktokOrders" class="fq-sync">
            @csrf
            <div class="fq-sync__dates">
                <x-ui.input type="date" name="date_from" id="ttDateFrom" label="Pull orders from" mono
                    :value="request('date_from', now()->subDays(15)->format('Y-m-d'))" />
                <x-ui.input type="date" name="date_to" id="ttDateTo" label="Pull orders to" mono
                    :value="request('date_to', now()->format('Y-m-d'))" />
            </div>
            <p class="note fq-sync__note">Fetch pulls the orders created between these dates. Update statuses ignores them and refreshes the last 30 days.</p>
        </form>
        <x-slot:foot>
            <x-ui.button type="submit" form="formFetchTiktokOrders" id="btnUpdateOrders" data-close
                formaction="{{ route('ext.tiktok.orders.updateStatuses') }}"
                data-confirm="Re-read order statuses from TikTok?"
                data-confirm-text="This refreshes the last 30 days and ignores the dates above."
                data-confirm-label="Update statuses">Update statuses</x-ui.button>
            <x-ui.button variant="primary" type="submit" form="formFetchTiktokOrders" id="btnFetchOrders" data-close
                data-confirm="Fetch TikTok Shop orders for the chosen dates?"
                data-confirm-text="Any order that has not been seen before will adjust stock."
                data-confirm-label="Fetch orders">Fetch orders</x-ui.button>
        </x-slot:foot>
    </x-ui.modal>
@endif
</div>

<div class="fq-overlays">
    @if($canManageTiktokOrders)
        <x-channel.order-fetch channel="tiktok" :store-id="\Extensions\TikTok\Models\TikTokStore::defaultStore()?->id" form-id="formFetchTiktokOrders" channel-label="TikTok Shop"
            :begin-url="route('ext.tiktok.orders.fetch_run_begin')" :step-url="route('ext.tiktok.orders.fetch_run_step', ['run' => 0])" :stop-url="route('ext.tiktok.orders.fetch_run_stop', ['run' => 0])" :state-url="route('ext.tiktok.orders.fetch_run_state', ['run' => 0])" />
    @endif
    <div id="ttLoadingOverlay" class="modal-backdrop" data-busy-overlay>
        <div class="modal co-modal co-modal--sm">
            <div class="co-progress">
                <span class="co-spinner co-spinner--lg" aria-hidden="true"></span>
                <div>
                    <div id="ttLoadingTitle" class="co-progress__title" data-busy-title>Fetching orders</div>
                    <div class="co-progress__note">Please keep this tab open.</div>
                </div>
            </div>
        </div>
    </div>
    @include('ext-tiktok::orders._modals')
</div>

@php
    $panelBaseUrl = $panelBaseUrl ?? route('ext.lazada.orders.returns');
    $panelHiddenParams = $panelHiddenParams ?? [];
    $panelOrdersUrl = $panelOrdersUrl ?? route('ext.lazada.orders.index', ['tab' => 'TO_SHIP']);

    $panelSelfUrl = function (array $params = [], array $except = []) use ($panelBaseUrl, $panelHiddenParams) {
        $query = array_merge(request()->except($except), $params, $panelHiddenParams);

        return $query === [] ? $panelBaseUrl : $panelBaseUrl . '?' . \Illuminate\Support\Arr::query($query);
    };

    $panelUrl = function (array $params = []) use ($panelBaseUrl, $panelHiddenParams) {
        $query = array_merge($panelHiddenParams, $params);

        return $query === [] ? $panelBaseUrl : $panelBaseUrl . '?' . \Illuminate\Support\Arr::query($query);
    };
@endphp
@php
    $canManageLazadaOrders = auth()->user()?->hasPermission('manage_lazada/order') ?? false;

    $tabs = $tabs ?? [];
    $active_tab = strtoupper((string) ($active_tab ?? 'ALL'));
    $tab_counts = $tab_counts ?? [];
    $salesOrderMap = $salesOrderMap ?? collect();
    $imgMap = $imgMap ?? collect();
    $nameMap = $nameMap ?? collect();
    $perPage = (int) ($per_page ?? request()->query('per_page', 10));
    $findFilter = (string) ($filters['q'] ?? '');
    $openedFromFilter = (string) ($filters['opened_from'] ?? '');
    $openedToFilter = (string) ($filters['opened_to'] ?? '');
    $hasSearch = $findFilter !== '' || $openedFromFilter !== '' || $openedToFilter !== '';
    $rtSortLabels = [
        'updated_desc' => 'Last update, newest first',
        'updated_asc'  => 'Last update, oldest first',
        'opened_desc'  => 'Opened, newest first',
        'opened_asc'   => 'Opened, oldest first',
    ];
@endphp

@php
    $fqStates = ['success' => 'good', 'warning' => 'warn', 'info' => 'info', 'danger' => 'bad', 'neutral' => 'neutral'];
    $lzrTabLinks = [];
    foreach ($tabs as $key => $label) {
        $lzrTabLinks[] = [
            'label' => $label,
            'count' => $tab_counts[$key] ?? null,
            'url' => $panelSelfUrl(['tab' => $key], ['page']),
            'current' => $active_tab === strtoupper((string) $key),
        ];
    }
@endphp
<div class="fq-queue">
@if($last_result)
    <x-ui.banner :state="$last_result['ok'] ? 'good' : 'bad'">
        <strong>{{ $last_result['ok'] ? 'Done' : 'Failed' }}</strong>@if(!empty($last_result['message'])) {{ $last_result['message'] }}@endif
    </x-ui.banner>
@endif

<x-fulfillment.pills :links="$lzrTabLinks" label="Return status">
    <a class="fqt-back" href="{{ $panelOrdersUrl }}"><x-ui.icon name="chevron-left" />All orders</a>
    @if($canManageLazadaOrders)
        <x-ui.button size="row" data-open="lazada-returns-sync">Fetch returns</x-ui.button>
    @endif
</x-fulfillment.pills>

<x-fulfillment.search-line :action="$panelBaseUrl" label="Lazada returns" :value="$findFilter" placeholder="Return no, order no or product" find-label="Find a return by return number, order number or product" hint="Searches the return number, the order number, the customer and product names."
    :filtered="(string) request()->query('opened_from', '') !== '' || (string) request()->query('opened_to', '') !== ''"
    :clear-url="($hasSearch) ? $panelUrl(['tab' => $active_tab, 'per_page' => $perPage]) : null">
    <x-slot:hidden>
        @foreach($panelHiddenParams as $panelHiddenKey => $panelHiddenValue)
            <input type="hidden" name="{{ $panelHiddenKey }}" value="{{ $panelHiddenValue }}">
        @endforeach
        <input type="hidden" name="tab" value="{{ $active_tab }}">
        @if($perPage !== 10)
            <input type="hidden" name="per_page" value="{{ $perPage }}">
        @endif
    </x-slot:hidden>
    <x-slot:filters>
        <label class="fqt-field">
            <span class="fqt-field__label">Opened from</span>
            <input class="input mono" type="date" name="opened_from" value="{{ $openedFromFilter }}">
        </label>
        <label class="fqt-field">
            <span class="fqt-field__label">Opened to</span>
            <input class="input mono" type="date" name="opened_to" value="{{ $openedToFilter }}">
        </label>
        <label class="fqt-field">
            <span class="fqt-field__label">Sort</span>
            <select class="select" name="sort">
                @foreach($rtSortLabels as $value => $label)
                    <option value="{{ $value }}" @selected(($sort ?? 'updated_desc') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
    </x-slot:filters>
</x-fulfillment.search-line>

@if($orders->count() === 0)
    @php
        if ($hasSearch) {
            $lzEmptyDesc = 'Nothing matches that search. Clear it to see the full list.';
        } elseif ($active_tab !== 'ALL') {
            $lzEmptyDesc = 'No returns in ' . ($tabs[$active_tab] ?? $active_tab) . ' right now.';
        } else {
            $lzEmptyDesc = $canManageLazadaOrders
                ? 'Nothing has been synced yet. Sync returns to pull them from Lazada.'
                : 'Nothing has been synced yet. Someone with permission to sync returns needs to pull them from Lazada first.';
        }

        $emptyFiltered = (isset($active_tab) && strtoupper((string) $active_tab) !== 'ALL')
            || collect(request()->except(array_merge(array_keys($panelHiddenParams ?? []), ['page'])))
            ->filter(fn ($v, $k) => $v !== null && $v !== '' && !($k === 'tab' && $v === 'ALL'))
            ->isNotEmpty();
    @endphp
    <section class="sheet" aria-label="Lazada returns and refunds">
        <x-ui.empty :icon="$hasSearch ? 'search' : 'inbox'" title="No returns here" :line="$lzEmptyDesc">
            @if($emptyFiltered)
                <x-ui.button :href="isset($active_tab) ? $panelUrl(['tab' => 'ALL']) : $panelUrl()">Show all returns</x-ui.button>
            @endif
        </x-ui.empty>
    </section>
@else
    <x-ui.table :caption="'Lazada returns and refunds' . ($active_tab !== 'ALL' && isset($tabs[$active_tab]) ? ' in ' . $tabs[$active_tab] : '')" phone="cards" :rows="false" class="fq-table fqr-table">
        <x-slot:head>
            <tr>
                <th class="fqr-col-return">Return</th>
                <th>Items</th>
                <th class="fqr-col-customer">Customer</th>
                <th class="num fqr-col-refund">Refund</th>
                <th class="fqr-col-status">Status</th>
                <th class="fqr-col-act"><span class="sr-only">Actions</span></th>
            </tr>
        </x-slot:head>
        @foreach($orders as $order)
            @php
                $currencyCode = (string) ($order->currency ?? '');
                $items = is_array($order->items) ? $order->items : [];

                $grouped = [];
                foreach ($items as $line) {
                    $key = (($line['seller_sku_id'] ?? '') . '|' . ($line['product']['product_sku'] ?? '')) ?: uniqid();
                    if (!isset($grouped[$key])) {
                        $grouped[$key] = $line;
                        $grouped[$key]['_qty'] = 0;
                        $grouped[$key]['_refund_sum'] = 0.0;
                    }
                    $grouped[$key]['_qty']++;
                    $grouped[$key]['_refund_sum'] += (float) ($line['refund_amount'] ?? 0);
                }

                $salesOrderId = $salesOrderMap[$order->trade_order_id] ?? null;
                $customerId = $items[0]['buyer']['buyer_id'] ?? null;
                $firstTracking = $items[0]['tracking_number'] ?? null;
                $ofc = $items[0]['ofc_status'] ?? null;

                $statusStr = (string) ($order->reverse_status ?? '');
                $tone = \App\Support\ChannelStatusTone::toneFor('lazada.returns', $statusStr);
                $statusLabel = \App\Support\ChannelStatusTone::labelFor('lazada.returns', $statusStr);

                $orderShowUrl = $order->trade_order_id
                    ? route('ext.lazada.orders.show', ['orderId' => $order->trade_order_id])
                    : null;

                $updated = $order->updated_at ? $order->updated_at->format('Y-m-d H:i') : null;
                $retLines = [];
                foreach (array_values($grouped) as $it) {
                    $pSku = (string) ($it['product']['product_sku'] ?? '');
                    $sSku = (string) ($it['seller_sku_id'] ?? '');
                    $pName = (string) ($nameMap[$sSku] ?? ($nameMap[$pSku] ?? ''));
                    $reason = (string) ($it['reason_text'] ?? '');
                    if ($reason !== '' && trim(mb_strtolower($reason)) === trim(mb_strtolower((string) ($order->reason ?? '')))) {
                        $reason = '';
                    }
                    $retLines[] = [
                        'name' => $pName !== '' ? $pName : ($sSku !== '' ? $sSku : $pSku),
                        'sku' => $sSku,
                        'image' => (string) ($imgMap[$sSku] ?? ($imgMap[$pSku] ?? '')),
                        'quantity' => (int) ($it['_qty'] ?? 1),
                        'price' => (float) ($it['_refund_sum'] ?? 0) / 100,
                        'price_of' => isset($it['item_unit_price']) ? ((float) $it['item_unit_price'] / 100) : null,
                        'note' => $reason !== '' ? \Illuminate\Support\Str::limit($reason, 60) : '',
                    ];
                }
            @endphp
            <tr data-return="{{ $order->id }}">
                <td class="fqr-col-return" data-label="Return">
                    <span class="fqr-ret">
                        <span class="fqr-ret__sn">{{ $order->reverse_order_id }}</span>
                        @if($updated)<span class="fqr-ret__date">{{ $updated }}</span>@endif
                        @if($orderShowUrl)<a class="fqr-ret__ref" href="{{ $orderShowUrl }}">Order {{ $order->trade_order_id }}</a>@endif
                        @if($salesOrderId)<a class="fqr-ret__ref" href="{{ url('/sales/orders/' . $salesOrderId) }}">Sales order {{ $salesOrderId }}</a>@endif
                        @if($order->reverse_type)<span class="fqr-ret__type">{{ \App\Support\ChannelStatusTone::labelFor('lazada.reverse_type', $order->reverse_type) }}</span>@endif
                    </span>
                </td>
                <td data-label="Items"><x-fulfillment.return-items :items="$retLines" :order="$salesOrderId" :currency="$currencyCode" /></td>
                <td class="fqr-col-customer" data-label="Customer">
                    @if($customerId)<span class="fqr-customer mono">#{{ $customerId }}</span>@else<span class="rowsub">Not recorded</span>@endif
                </td>
                <td class="num fqr-col-refund" data-label="Refund">
                    @if($order->refund_amount !== null)
                        <span class="mono fqr-refund">{{ $currencyCode !== '' ? \App\Support\Money::foreign((float) $order->refund_amount, $currencyCode) : \App\Support\Money::base((float) $order->refund_amount) }}</span>
                    @else
                        <span class="rowsub">Not recorded</span>
                    @endif
                </td>
                <td class="fqr-col-status" data-label="Status">
                    <span class="fqr-status">
                        <x-ui.badge :state="$fqStates[$tone] ?? 'neutral'">{{ $statusLabel }}</x-ui.badge>
                        @if($order->sellerDueAt())
                            <x-sla-chip :deadline="$order->sellerDueAt()" label="Respond by" />
                        @endif
                        @if($order->reason)
                            <span class="rowsub">Reason: {{ \Illuminate\Support\Str::limit($order->reason, 40) }}</span>
                        @endif
                        @if($firstTracking || $ofc)
                            <span class="rowsub">Parcel: @if($firstTracking)<span class="mono">{{ $firstTracking }}</span>@endif{{ $firstTracking && $ofc ? ', ' : '' }}@if($ofc){{ \App\Support\ChannelStatusTone::labelFor('lazada.reverse_logistics', $ofc) }}@endif</span>
                        @endif
                    </span>
                </td>
                <td class="fqr-col-act" data-label="">
                    @if($orderShowUrl)
                        <div class="fqr-acts"><x-ui.button size="row" :href="$orderShowUrl">Open order</x-ui.button></div>
                    @endif
                </td>
            </tr>
        @endforeach
    </x-ui.table>
    <x-ui.pager :paginator="$orders" :default="10" :choices="[20, 50, 100]" />
@endif

@if($canManageLazadaOrders)
    <x-ui.modal id="lazada-returns-sync" title="Sync returns">
        <form method="POST" action="{{ route('ext.lazada.orders.fetch_returns') }}" id="formFetchLazadaReturns" class="fq-sync">
            @csrf
            <div class="fq-sync__dates">
                <x-ui.input type="date" name="date_from" id="lzReturnFrom" label="Pull orders from" mono
                    :value="request('date_from', now()->subDays(15)->format('Y-m-d'))" />
                <x-ui.input type="date" name="date_to" id="lzReturnTo" label="Pull orders to" mono
                    :value="request('date_to', now()->format('Y-m-d'))" />
            </div>
            <p class="note fq-sync__note">Fetch pulls the returns opened between these dates. Update statuses ignores them and re-reads every return on file.</p>
        </form>
        <form method="POST" action="{{ route('ext.lazada.orders.fetch_returns') }}" id="formUpdateLazadaReturns">
            @csrf
        </form>
        <x-slot:foot>
            <x-ui.button type="submit" form="formUpdateLazadaReturns" id="btnUpdateLazadaReturns" data-close
                data-confirm="Re-read every return Lazada has on file, ignoring the dates?"
                data-confirm-text="This refreshes statuses for returns the customer may have canceled."
                data-confirm-label="Update statuses">Update statuses</x-ui.button>
            <x-ui.button variant="primary" type="submit" form="formFetchLazadaReturns" id="btnFetchLazadaReturns" data-close
                data-confirm="Fetch every return and refund Lazada has on file?"
                data-confirm-text="This walks the channel's full history and can take a while."
                data-confirm-label="Fetch returns">Fetch returns</x-ui.button>
        </x-slot:foot>
    </x-ui.modal>
@endif
</div>

<div class="fq-overlays">
<div id="lzLoadingOverlay" class="modal-backdrop">
    <div class="modal co-modal co-modal--sm">
        <div class="co-progress">
            <span class="co-spinner co-spinner--lg" aria-hidden="true"></span>
            <div>
                <div id="lzLoadingTitle" class="co-progress__title">Fetching returns</div>
                <div class="co-progress__note">Please keep this tab open.</div>
            </div>
        </div>
    </div>
</div>
</div>

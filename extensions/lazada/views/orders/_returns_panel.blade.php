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


@if($panelOwnsHead ?? false)
<div class="x-list-head">
    <div>
        <h1 class="x-page-title">Returns and refunds</h1>
        <p class="x-page-sub">
            {{ number_format($orders->total()) }} {{ $orders->total() === 1 ? 'return' : 'returns' }}@if($active_tab !== 'ALL' && isset($tabs[$active_tab])) in {{ $tabs[$active_tab] }}@endif
        </p>
    </div>
</div>
@endif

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
<div class="bl-kit fq-queue">
@if($last_result)
    <x-ui.banner :state="$last_result['ok'] ? 'good' : 'bad'">
        <strong>{{ $last_result['ok'] ? 'Done' : 'Failed' }}</strong>@if(!empty($last_result['message'])) {{ $last_result['message'] }}@endif
    </x-ui.banner>
@endif

@push('fq-actions')
    <x-ui.button icon="chevron-left" :href="$panelOrdersUrl">All orders</x-ui.button>
    @if($canManageLazadaOrders)
        <x-ui.button variant="primary" data-open="lazada-returns-sync">Sync returns</x-ui.button>
    @endif
@endpush

<div class="ltools fq-tools">
    <x-fulfillment.segments :links="$lzrTabLinks" label="Return status" />
    @unless($panelInHub ?? false)
        <div class="fq-tools__end">@stack('fq-actions')</div>
    @endunless
</div>

<div class="ltools fq-tools">
    <form class="ltools__search ltools__search--wide" method="GET" action="{{ $panelBaseUrl }}" role="search" aria-label="Lazada returns" id="orders-filter">
        @foreach($panelHiddenParams as $panelHiddenKey => $panelHiddenValue)
            <input type="hidden" name="{{ $panelHiddenKey }}" value="{{ $panelHiddenValue }}">
        @endforeach
        <input type="hidden" name="tab" value="{{ $active_tab }}">
        @if($perPage !== 10)
            <input type="hidden" name="per_page" value="{{ $perPage }}">
        @endif
        <label class="lsearch">
            <span class="sr-only">Find a return by return number, order number or product</span>
            <x-ui.icon name="search" />
            <input class="input" type="search" name="q" value="{{ $findFilter }}" placeholder="Return no, order no or product" maxlength="200">
        </label>
        <label class="lfilter fq-date">
            <span class="fq-date__label">Opened from</span>
            <input class="input mono" type="date" name="opened_from" value="{{ $openedFromFilter }}">
        </label>
        <label class="lfilter fq-date">
            <span class="fq-date__label">to</span>
            <input class="input mono" type="date" name="opened_to" value="{{ $openedToFilter }}">
        </label>
        <label class="lfilter">
            <span class="sr-only">Sort returns</span>
            <select class="select" name="sort">
                @foreach($rtSortLabels as $value => $label)
                    <option value="{{ $value }}" @selected(($sort ?? 'updated_desc') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <x-ui.button type="submit">Search</x-ui.button>
    </form>
    @if($hasSearch)
        <x-ui.button variant="ghost" class="ltools__clear" :href="$panelUrl(['tab' => $active_tab, 'per_page' => $perPage])">Clear search</x-ui.button>
    @endif
</div>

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
    <x-ui.table :caption="'Lazada returns and refunds' . ($active_tab !== 'ALL' && isset($tabs[$active_tab]) ? ' in ' . $tabs[$active_tab] : '')" phone="cards" class="fq-table">
        <x-slot:head>
            <tr>
                <th class="fq-col-order">Return</th>
                <th class="fq-col-items">Returned products</th>
                <th class="num fq-col-total">Refund</th>
                <th class="fq-col-courier">Return tracking</th>
                <th class="fq-col-status">Status</th>
                <th class="fq-col-act"><span class="sr-only">Actions</span></th>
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
                $displayItems = array_values($grouped);
                if ($displayItems === []) { $displayItems = [[]]; }
                $lineCount = count($displayItems);
                $itemCount = count(array_values($grouped));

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
            @endphp
            <tr data-return="{{ $order->id }}">
                <td class="fq-col-order is-wide" data-label="Return">
                    <span class="mono fq-order__no">{{ $order->reverse_order_id }}</span>
                    @if($orderShowUrl)
                        <a class="rowlink mono rowsub" href="{{ $orderShowUrl }}">{{ $order->trade_order_id }}</a>
                    @else
                        <span class="rowsub fq-muted">No order number</span>
                    @endif
                    <span class="rowsub fq-who">{{ $customerId ? '#' . $customerId : 'Customer not recorded' }}</span>
                    @if($order->reverse_type)<span class="rowsub">{{ \App\Support\ChannelStatusTone::labelFor('lazada.reverse_type', $order->reverse_type) }}</span>@endif
                    @if($updated)<span class="rowsub mono">{{ $updated }}</span>@endif
                </td>
                <td class="fq-col-items is-wide" data-label="Returned products">
                    <ul class="fq-items">
                        @foreach($displayItems as $it)
                            @php
                                $pSku = (string) ($it['product']['product_sku'] ?? '');
                                $sSku = (string) ($it['seller_sku_id'] ?? '');
                                $qty = (int) ($it['_qty'] ?? 1);
                                $itRefund = isset($it['_refund_sum']) ? ((float) $it['_refund_sum'] / 100) : null;
                                $itPrice = isset($it['item_unit_price']) ? ((float) $it['item_unit_price'] / 100) : null;
                                $img = (string) ($imgMap[$sSku] ?? ($imgMap[$pSku] ?? ''));
                                $pName = (string) ($nameMap[$sSku] ?? ($nameMap[$pSku] ?? ''));
                                $reason = (string) ($it['reason_text'] ?? '');
                                if ($reason !== '' && trim(mb_strtolower($reason)) === trim(mb_strtolower((string) ($order->reason ?? '')))) {
                                    $reason = '';
                                }
                            @endphp
                            <li class="fq-item">
                                @if($img)
                                    <img class="thumb" src="{{ $img }}" alt="" loading="lazy" decoding="async" width="48" height="48">
                                @else
                                    <span class="thumb thumb--none"><x-ui.icon name="box" /></span>
                                @endif
                                <span class="fq-item__text">
                                    <span class="fq-item__name">{{ $pName !== '' ? $pName : ($sSku !== '' ? $sSku : ($pSku !== '' ? $pSku : 'Unnamed product')) }}</span>
                                    <span class="fq-item__meta">
                                        @if($sSku !== '')<span class="fq-fact"><span class="fq-fact__key">SKU:</span> <span class="mono">{{ $sSku }}</span></span>@endif
                                    </span>
                                    @if($reason !== '')<span class="rowsub">{{ \Illuminate\Support\Str::limit($reason, 60) }}</span>@endif
                                </span>
                                <span class="fq-item__qty">
                                    <span class="mono">&times;{{ max(1, $qty) }}</span>
                                    @if($itRefund !== null)
                                        <span class="fq-item__price mono">{{ $currencyCode !== '' ? \App\Support\Money::foreign($itRefund, $currencyCode) : \App\Support\Money::base($itRefund) }}</span>
                                        @if($itPrice !== null)
                                            <span class="fq-item__price">of <span class="mono">{{ $currencyCode !== '' ? \App\Support\Money::foreign($itPrice, $currencyCode) : \App\Support\Money::base($itPrice) }}</span></span>
                                        @endif
                                    @endif
                                </span>
                            </li>
                        @endforeach
                    </ul>
                </td>
                <td class="num fq-col-total" data-label="Refund">
                    @if($order->refund_amount !== null)
                        <span class="mono">{{ $currencyCode !== '' ? \App\Support\Money::foreign((float) $order->refund_amount, $currencyCode) : \App\Support\Money::base((float) $order->refund_amount) }}</span>
                    @else
                        <span class="rowsub">Not recorded</span>
                    @endif
                </td>
                <td class="fq-col-courier" data-label="Return tracking">
                    @if($firstTracking)
                        <span class="fq-courier mono">{{ $firstTracking }}</span>
                    @else
                        <span class="rowsub">None</span>
                    @endif
                    @if($ofc)<span class="rowsub">{{ \App\Support\ChannelStatusTone::labelFor('lazada.reverse_logistics', $ofc) }}</span>@endif
                </td>
                <td class="fq-col-status" data-label="Status">
                    <x-ui.badge :state="$fqStates[$tone] ?? 'neutral'">{{ $statusLabel }}</x-ui.badge>
                    @if($order->sellerDueAt())
                        <x-sla-chip :deadline="$order->sellerDueAt()" label="Respond by" />
                    @endif
                    @if($order->reason)
                        <span class="rowsub">Reason: {{ \Illuminate\Support\Str::limit($order->reason, 40) }}</span>
                    @endif
                </td>
                <td class="fq-col-act" data-label="">
                    @if($orderShowUrl)
                        <div class="fq-acts">
                        <x-ui.button size="row" :href="$orderShowUrl">Open order</x-ui.button>
                        <x-ui.row-menu :label="'Actions for return ' . $order->reverse_order_id" :id="'lzr-menu-' . $order->id">
                            <x-ui.menu-item icon="eye" :href="$orderShowUrl">Open order</x-ui.menu-item>
                            @if($salesOrderId)
                                <x-ui.menu-item icon="receipt" :href="url('/sales/orders/' . $salesOrderId)">Sales order {{ $salesOrderId }}</x-ui.menu-item>
                            @endif
                        </x-ui.row-menu>
                        </div>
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

<div class="bl-legacy fq-legacy">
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

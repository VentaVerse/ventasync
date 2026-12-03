@php
    $panelBaseUrl = $panelBaseUrl ?? route('ext.shopee.orders.returns');
    $panelHiddenParams = $panelHiddenParams ?? [];

    $panelOrdersUrl = $panelOrdersUrl ?? route('ext.shopee.orders.index');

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
    $canManageShopeeOrders = auth()->user()?->hasPermission('manage_shopee/order') ?? false;

    $tabs = $tabs ?? [];
    $active_tab = strtoupper((string) ($active_tab ?? 'ALL'));
    $tab_counts = $tab_counts ?? [];
    $perPage = (int) ($per_page ?? request()->query('per_page', 10));
    $findFilter = (string) ($filters['q'] ?? '');
    $openedFromFilter = (string) ($filters['opened_from'] ?? '');
    $openedToFilter = (string) ($filters['opened_to'] ?? '');
    $hasSearch = $findFilter !== '' || $openedFromFilter !== '' || $openedToFilter !== '';
    $fqStates = ['success' => 'good', 'warning' => 'warn', 'info' => 'info', 'danger' => 'bad', 'neutral' => 'neutral'];
    $rtTabLinks = [];
    foreach ($tabs as $key => $label) {
        $rtTabLinks[] = [
            'label' => $label,
            'count' => $tab_counts[$key] ?? null,
            'url' => $panelSelfUrl(['tab' => $key], ['page']),
            'current' => $active_tab === strtoupper((string) $key),
        ];
    }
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
            {{ number_format($returns->total()) }} {{ $returns->total() === 1 ? 'return' : 'returns' }}@if($active_tab !== 'ALL' && isset($tabs[$active_tab])) in {{ $tabs[$active_tab] }}@endif
        </p>
    </div>
</div>
@endif

<div class="bl-kit fq-queue">
@if($last_result)
    <x-ui.banner :state="$last_result['ok'] ? 'good' : 'bad'">
        <strong>{{ $last_result['ok'] ? 'Done' : 'Failed' }}</strong>@if(!empty($last_result['message'])) {{ $last_result['message'] }}@endif
    </x-ui.banner>
@endif

@push('fq-actions')
    <x-ui.button icon="chevron-left" :href="$panelOrdersUrl">All orders</x-ui.button>
    @if($canManageShopeeOrders)
        <form method="POST" action="{{ route('ext.shopee.orders.fetch_returns') }}" id="formFetchReturns">
            @csrf
            <x-ui.button variant="primary" type="submit" id="btnFetchReturns"
                data-confirm="Fetch every return and refund Shopee has on file?"
                data-confirm-text="This walks the channel's full history and can take a while."
                data-confirm-label="Fetch returns">Fetch returns</x-ui.button>
        </form>
    @endif
@endpush

<div class="ltools fq-tools">
    <x-fulfillment.segments :links="$rtTabLinks" label="Return status" />
    @unless($panelInHub ?? false)
        <div class="fq-tools__end">@stack('fq-actions')</div>
    @endunless
</div>

<div class="ltools fq-tools">
    <form class="ltools__search ltools__search--wide" method="GET" action="{{ $panelBaseUrl }}" role="search" aria-label="Shopee returns" id="orders-filter">
        @foreach($panelHiddenParams as $panelHiddenKey => $panelHiddenValue)
            <input type="hidden" name="{{ $panelHiddenKey }}" value="{{ $panelHiddenValue }}">
        @endforeach
        <input type="hidden" name="tab" value="{{ $active_tab }}">
        @if($perPage !== 10)
            <input type="hidden" name="per_page" value="{{ $perPage }}">
        @endif
        <label class="lsearch">
            <span class="sr-only">Find a return by return number, order number, customer or product</span>
            <x-ui.icon name="search" />
            <input class="input" type="search" name="q" value="{{ $findFilter }}" placeholder="Return no, order no, customer or product" maxlength="200">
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

@if($returns->count() === 0)
    @php
        if ($hasSearch) {
            $rtEmptyDesc = 'Nothing matches that search. Clear it to see the full list.';
        } elseif ($active_tab !== 'ALL') {
            $rtEmptyDesc = 'No returns in ' . ($tabs[$active_tab] ?? $active_tab) . ' right now.';
        } else {
            $rtEmptyDesc = 'Nothing has been synced yet. Fetch returns to pull them from Shopee.';
        }

        $emptyFiltered = (isset($active_tab) && strtoupper((string) $active_tab) !== 'ALL')
            || collect(request()->except(array_merge(array_keys($panelHiddenParams ?? []), ['page'])))
            ->filter(fn ($v, $k) => $v !== null && $v !== '' && !($k === 'tab' && $v === 'ALL'))
            ->isNotEmpty();
    @endphp
    <section class="sheet" aria-label="Shopee returns and refunds">
        <x-ui.empty :icon="$hasSearch ? 'search' : 'inbox'" title="No returns here" :line="$rtEmptyDesc">
            @if($emptyFiltered)
                <x-ui.button :href="isset($active_tab) ? $panelUrl(['tab' => 'ALL']) : $panelUrl()">Show all returns</x-ui.button>
            @endif
        </x-ui.empty>
    </section>
@else
    <x-ui.table :caption="'Shopee returns and refunds' . ($active_tab !== 'ALL' && isset($tabs[$active_tab]) ? ' in ' . $tabs[$active_tab] : '')" phone="cards" class="fq-table">
        <x-slot:head>
            <tr>
                <th class="fq-col-order">Return</th>
                <th class="fq-col-items">Items</th>
                <th class="num fq-col-total">Refund</th>
                <th class="fq-col-status">Status</th>
                <th class="fq-col-act"><span class="sr-only">Actions</span></th>
            </tr>
        </x-slot:head>
        @foreach($returns as $ret)
            @php
                $items = is_array($ret->items) ? $ret->items : [];

                $orderedMap = [];
                if ($ret->order && $ret->order->relationLoaded('products')) {
                    foreach ($ret->order->products as $p) {
                        $k = ((string) $p->shopee_item_id) . '_' . ((string) $p->shopee_model_id);
                        $orderedMap[$k] = ($orderedMap[$k] ?? 0) + (int) $p->quantity;
                    }
                }

                $statusStr = (string) ($ret->status ?? '');
                $tone = \App\Support\ChannelStatusTone::toneFor('shopee.returns', $statusStr);
                $statusLabel = \App\Support\ChannelStatusTone::labelFor('shopee.returns', $statusStr);

                $detailUrl = route('ext.shopee.orders.return_detail', ['returnSn' => $ret->return_sn]);
                $rawRet = is_array($ret->raw) ? $ret->raw : [];
                $customer = (string) ($rawRet['user']['username'] ?? '');
                $created = $ret->return_created_at ? $ret->return_created_at->format('Y-m-d H:i') : null;
            @endphp
            <tr>
                <td class="fq-col-order is-wide" data-label="Return">
                    <a class="rowlink mono" href="{{ $detailUrl }}">{{ $ret->return_sn }}</a>
                    <span class="rowsub fq-who">{{ $customer !== '' ? $customer : 'Customer not recorded' }}</span>
                    @if($created)<span class="rowsub mono">{{ $created }}</span>@endif
                    @if($ret->order_sn)
                        <a class="rowsub fq-link" href="{{ route('ext.shopee.orders.show', ['orderSn' => $ret->order_sn]) }}">Order {{ $ret->order_sn }}</a>
                    @endif
                    @if($ret->order?->sales_order_id)
                        <a class="rowsub fq-link" href="{{ url('/sales/orders/'.$ret->order->sales_order_id) }}">Sales order {{ $ret->order->sales_order_id }}</a>
                    @endif
                </td>
                <td class="fq-col-items is-wide" data-label="Items">
                    <ul class="fq-items">
                        @forelse($items as $it)
                            @php
                                $name = (string) ($it['name'] ?? '');
                                $sku = (string) ($it['item_sku'] ?? '');
                                $variation = (string) ($it['variation_sku'] ?? '');
                                $img = (string) ($it['images'][0] ?? '');
                                $retQty = (int) ($it['amount'] ?? 0);
                                $key = ((string) ($it['item_id'] ?? '')) . '_' . ((string) ($it['model_id'] ?? ''));
                                $ordered = $orderedMap[$key] ?? null;
                            @endphp
                            <li class="fq-item">
                                @if($img)
                                    <img class="thumb" src="{{ $img }}" alt="" loading="lazy" decoding="async" width="48" height="48">
                                @else
                                    <span class="thumb thumb--none"><x-ui.icon name="box" /></span>
                                @endif
                                <span class="fq-item__text">
                                    <span class="fq-item__name">{{ $name !== '' ? $name : 'Unnamed product' }}</span>
                                    <span class="fq-item__meta">
                                        @if($sku !== '')<span class="fq-fact"><span class="fq-fact__key">SKU:</span> <span class="mono">{{ $sku }}</span></span>@endif
                                        <x-fulfillment.variation :sku="$sku" :fallback="$variation" :order="$ret->order?->sales_order_id" />
                                        @if($ordered !== null)<span class="fq-muted">{{ $retQty }} of {{ $ordered }} ordered</span>@endif
                                    </span>
                                </span>
                                <span class="fq-item__qty"><span class="mono">&times;{{ $retQty }}</span></span>
                            </li>
                        @empty
                            <li class="fq-item"><span class="rowsub">No items recorded</span></li>
                        @endforelse
                    </ul>
                </td>
                <td class="num fq-col-total" data-label="Refund">
                    @if($ret->refund_amount !== null)
                        <span class="mono">{{ $ret->currency
                            ? \App\Support\Money::foreign((float) $ret->refund_amount, $ret->currency)
                            : \App\Support\Money::base((float) $ret->refund_amount) }}</span>
                    @else
                        <span class="fq-muted">Not recorded</span>
                    @endif
                </td>
                <td class="fq-col-status" data-label="Status">
                    <x-ui.badge :state="$fqStates[$tone] ?? 'neutral'">{{ $statusLabel }}</x-ui.badge>
                    @if($ret->sellerDueAt())
                        <x-sla-chip :deadline="$ret->sellerDueAt()" label="Respond by" />
                    @endif
                    @if($ret->reason)
                        <span class="rowsub">Reason: {{ \App\Support\ChannelStatusTone::labelFor('shopee.return_reason', $ret->reason) }}</span>
                    @endif
                    @if($ret->reverse_logistics_status && trim($ret->reverse_logistics_status) !== '-')
                        <span class="rowsub">Parcel: {{ \App\Support\ChannelStatusTone::labelFor('shopee.reverse_logistics', $ret->reverse_logistics_status) }}</span>
                    @endif
                </td>
                <td class="fq-col-act" data-label="">
                    <div class="fq-acts">
                    <x-ui.button size="row" :href="$detailUrl">Open return</x-ui.button>
                    <x-ui.row-menu :label="'Actions for return ' . $ret->return_sn" :id="'spr-menu-' . $ret->id">
                        <x-ui.menu-item icon="eye" :href="$detailUrl">Open return</x-ui.menu-item>
                        @if($ret->order_sn)
                            <x-ui.menu-item icon="file" :href="route('ext.shopee.orders.awb', ['orderSn' => $ret->order_sn])" target="_blank" rel="noopener">Print waybill</x-ui.menu-item>
                        @endif
                    </x-ui.row-menu>
                    </div>
                </td>
            </tr>
        @endforeach
    </x-ui.table>
    <x-ui.pager :paginator="$returns" :default="10" :choices="[20, 50, 100]" />
@endif
</div>

<div class="bl-legacy fq-legacy">
<div id="spLoadingOverlay" class="modal-backdrop">
    <div class="modal co-modal co-modal--sm">
        <div class="co-progress">
            <span class="co-spinner co-spinner--lg" aria-hidden="true"></span>
            <div>
                <div id="spLoadingTitle" class="co-progress__title">Fetching returns</div>
                <div class="co-progress__note">Please keep this tab open.</div>
            </div>
        </div>
    </div>
</div>
</div>

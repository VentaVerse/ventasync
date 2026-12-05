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

<div class="fq-queue">
@if($last_result)
    <x-ui.banner :state="$last_result['ok'] ? 'good' : 'bad'">
        <strong>{{ $last_result['ok'] ? 'Done' : 'Failed' }}</strong>@if(!empty($last_result['message'])) {{ $last_result['message'] }}@endif
    </x-ui.banner>
@endif

<x-fulfillment.pills :links="$rtTabLinks" label="Return status">
    <a class="fqt-back" href="{{ $panelOrdersUrl }}"><x-ui.icon name="chevron-left" />All orders</a>
    @if($canManageShopeeOrders)
        <form method="POST" action="{{ route('ext.shopee.orders.fetch_returns') }}" id="formFetchReturns">
            @csrf
            <x-ui.button type="submit" size="row" id="btnFetchReturns"
                data-confirm="Fetch every return and refund Shopee has on file?"
                data-confirm-text="This walks the channel's full history and can take a while."
                data-confirm-label="Fetch returns">Fetch returns</x-ui.button>
        </form>
    @endif
</x-fulfillment.pills>

<x-fulfillment.search-line :action="$panelBaseUrl" label="Shopee returns" :value="$findFilter" placeholder="Return no, order no, customer or product" find-label="Find a return by return number, order number, customer or product" hint="Searches the return number, the order number, the customer and product names."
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
    <x-ui.table :caption="'Shopee returns and refunds' . ($active_tab !== 'ALL' && isset($tabs[$active_tab]) ? ' in ' . $tabs[$active_tab] : '')" phone="cards" :rows="false" class="fq-table fqr-table">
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
                $retLines = [];
                foreach ($items as $it) {
                    $key = ((string) ($it['item_id'] ?? '')) . '_' . ((string) ($it['model_id'] ?? ''));
                    $ordered = $orderedMap[$key] ?? null;
                    $retQty = (int) ($it['amount'] ?? 0);
                    $retLines[] = [
                        'name' => (string) ($it['name'] ?? ''),
                        'sku' => (string) ($it['item_sku'] ?? ''),
                        'variation' => (string) ($it['variation_sku'] ?? ''),
                        'image' => (string) ($it['images'][0] ?? ''),
                        'quantity' => $retQty,
                        'note' => $ordered !== null ? $retQty . ' of ' . $ordered . ' ordered' : '',
                    ];
                }
                $retSales = $ret->order?->sales_order_id;
            @endphp
            <tr data-return="{{ $ret->id }}">
                <td class="fqr-col-return" data-label="Return">
                    <span class="fqr-ret">
                        <a class="fqr-ret__sn" href="{{ $detailUrl }}">{{ $ret->return_sn }}</a>
                        @if($created)<span class="fqr-ret__date">{{ $created }}</span>@endif
                        @if($ret->order_sn)<a class="fqr-ret__ref" href="{{ route('ext.shopee.orders.show', ['orderSn' => $ret->order_sn]) }}">Order {{ $ret->order_sn }}</a>@endif
                        @if($retSales)<a class="fqr-ret__ref" href="{{ url('/sales/orders/' . $retSales) }}">Sales order {{ $retSales }}</a>@endif
                    </span>
                </td>
                <td data-label="Items"><x-fulfillment.return-items :items="$retLines" :order="$retSales" /></td>
                <td class="fqr-col-customer" data-label="Customer">
                    @if($customer !== '')<span class="fqr-customer">{{ $customer }}</span>@else<span class="rowsub">Not recorded</span>@endif
                </td>
                <td class="num fqr-col-refund" data-label="Refund">
                    @if($ret->refund_amount !== null)
                        <span class="mono fqr-refund">{{ $ret->currency
                            ? \App\Support\Money::foreign((float) $ret->refund_amount, $ret->currency)
                            : \App\Support\Money::base((float) $ret->refund_amount) }}</span>
                    @else
                        <span class="rowsub">Not recorded</span>
                    @endif
                </td>
                <td class="fqr-col-status" data-label="Status">
                    <span class="fqr-status">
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
                    </span>
                </td>
                <td class="fqr-col-act" data-label="">
                    <div class="fqr-acts">
                        <x-ui.button size="row" :href="$detailUrl">Open return</x-ui.button>
                        @if($ret->order_sn)
                            <x-ui.button size="row" :href="route('ext.shopee.orders.awb', ['orderSn' => $ret->order_sn])" target="_blank" rel="noopener">Print waybill</x-ui.button>
                        @endif
                    </div>
                </td>
            </tr>
        @endforeach
    </x-ui.table>
    <x-ui.pager :paginator="$returns" :default="10" :choices="[20, 50, 100]" />
@endif
</div>

<div class="fq-overlays">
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

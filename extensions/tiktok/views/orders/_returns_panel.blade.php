@php
    $panelBaseUrl = $panelBaseUrl ?? route('ext.tiktok.orders.returns');
    $panelHiddenParams = $panelHiddenParams ?? [];
    $panelOrdersUrl = $panelOrdersUrl ?? route('ext.tiktok.orders.index');
    $panelSelfUrl = function (array $params = [], array $except = []) use ($panelBaseUrl, $panelHiddenParams) {
        $query = array_merge(request()->except($except), $params, $panelHiddenParams);
        return $query === [] ? $panelBaseUrl : $panelBaseUrl . '?' . \Illuminate\Support\Arr::query($query);
    };
    $panelUrl = function (array $params = []) use ($panelBaseUrl, $panelHiddenParams) {
        $query = array_merge($panelHiddenParams, $params);
        return $query === [] ? $panelBaseUrl : $panelBaseUrl . '?' . \Illuminate\Support\Arr::query($query);
    };
    $canManage = auth()->user()?->hasPermission('manage_tiktok/order') ?? false;
    $tabs = $tabs ?? [];
    $active_tab = strtoupper((string) ($active_tab ?? 'ALL'));
    $tab_counts = $tab_counts ?? [];
    $salesOrderMap = $salesOrderMap ?? collect();
    $perPage = (int) ($per_page ?? request()->query('per_page', 10));
    $findFilter = (string) ($filters['q'] ?? '');
    $openedFromFilter = (string) ($filters['opened_from'] ?? '');
    $openedToFilter = (string) ($filters['opened_to'] ?? '');
    $hasSearch = $findFilter !== '' || $openedFromFilter !== '' || $openedToFilter !== '';
    $sortLabels = [
        'updated_desc' => 'Last update, newest first',
        'updated_asc' => 'Last update, oldest first',
        'opened_desc' => 'Opened, newest first',
        'opened_asc' => 'Opened, oldest first',
    ];
    $statusMap = \Extensions\TikTok\Services\TikTokReturnsPanel::STATUS_MAP;
    $typeMap = \Extensions\TikTok\Services\TikTokReturnsPanel::TYPE_MAP;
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
@endphp

<div class="fq-queue">
@if($last_result)
    <x-ui.banner :state="$last_result['ok'] ? 'good' : 'bad'">
        <strong>{{ $last_result['ok'] ? 'Done' : 'Failed' }}</strong>@if(!empty($last_result['message'])) {{ $last_result['message'] }}@endif
    </x-ui.banner>
@endif

<x-fulfillment.pills :links="$rtTabLinks" label="Return status">
    <a class="fqt-back" href="{{ $panelOrdersUrl }}"><x-ui.icon name="chevron-left" />All orders</a>
    @if($canManage)
        <x-ui.button size="row" data-open="tiktok-returns-sync">Fetch returns</x-ui.button>
    @endif
</x-fulfillment.pills>

<x-fulfillment.search-line :action="$panelBaseUrl" label="TikTok Shop returns" :value="$findFilter" placeholder="Return no, order no or product" find-label="Find a return by return number, order number or product" hint="Searches the return number, the order number, the customer and product names."
    :filtered="(string) request()->query('opened_from', '') !== '' || (string) request()->query('opened_to', '') !== ''"
    :clear-url="($hasSearch) ? $panelUrl(['tab' => $active_tab, 'per_page' => $perPage]) : null">
    <x-slot:hidden>
        @foreach($panelHiddenParams as $k => $v)
            <input type="hidden" name="{{ $k }}" value="{{ $v }}">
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
                @foreach($sortLabels as $value => $label)
                    <option value="{{ $value }}" @selected(($sort ?? 'updated_desc') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
    </x-slot:filters>
</x-fulfillment.search-line>

@if($orders->count() === 0)
    @php
        $emptyDesc = $hasSearch ? 'Nothing matches that search. Clear it to see the full list.'
            : ($active_tab !== 'ALL' ? 'No returns in ' . ($tabs[$active_tab] ?? $active_tab) . ' right now.'
            : ($canManage ? 'Nothing has been synced yet. Sync returns to pull them from TikTok Shop.'
                : 'Nothing has been synced yet. Someone with permission to sync returns needs to pull them from TikTok Shop first.'));
        $emptyFiltered = $active_tab !== 'ALL' || $hasSearch;
    @endphp
    <section class="sheet" aria-label="TikTok Shop returns">
        <x-ui.empty :icon="$hasSearch ? 'search' : 'inbox'" title="No returns here" :line="$emptyDesc">
            @if($emptyFiltered)
                <x-ui.button :href="$panelUrl(['tab' => 'ALL'])">Show all returns</x-ui.button>
            @endif
        </x-ui.empty>
    </section>
@else
    <x-ui.table :caption="'TikTok Shop returns and refunds' . ($active_tab !== 'ALL' && isset($tabs[$active_tab]) ? ' in ' . $tabs[$active_tab] : '')" phone="cards" :rows="false" class="fq-table fqr-table">
        <x-slot:head>
            <tr>
                <th class="fqr-col-return">Return</th>
                <th>Items</th>
                <th class="num fqr-col-refund">Refund</th>
                <th class="fqr-col-status">Status</th>
                <th class="fqr-col-act"><span class="sr-only">Actions</span></th>
            </tr>
        </x-slot:head>
        @foreach($orders as $ret)
            @php
                $currencyCode = (string) ($ret->currency ?? '');
                $salesOrderId = $salesOrderMap[$ret->order_id] ?? null;
                [$statusLabel, $tone] = $statusMap[(string) $ret->return_status] ?? [str_replace('_', ' ', ucfirst(strtolower((string) $ret->return_status))), 'neutral'];
                $orderShowUrl = $ret->order_id ? route('ext.tiktok.orders.show', ['id' => $ret->order_id]) : null;
                $updated = $ret->return_updated_at?->format('Y-m-d H:i');
                $retLines = array_map(fn ($it) => [
                    'name' => (string) ($it['product_name'] ?? '') !== '' ? (string) $it['product_name'] : (string) ($it['seller_sku'] ?? ''),
                    'sku' => (string) ($it['seller_sku'] ?? ''),
                    'variation' => (string) ($it['sku_name'] ?? ''),
                    'quantity' => (int) ($it['quantity'] ?? 1),
                    'image' => (string) ($it['image'] ?? ''),
                    'price' => $it['refund_amount'] ?? null,
                ], is_array($ret->items) ? array_values(array_filter($ret->items, 'is_array')) : []);
            @endphp
            <tr data-return="{{ $ret->id }}">
                <td class="fqr-col-return" data-label="Return">
                    <span class="fqr-ret">
                        <span class="fqr-ret__sn">{{ $ret->return_id }}</span>
                        @if($updated)<span class="fqr-ret__date">{{ $updated }}</span>@endif
                        @if($orderShowUrl)<a class="fqr-ret__ref" href="{{ $orderShowUrl }}">Order {{ $ret->order_id }}</a>@else<span class="fqr-ret__type">No order number</span>@endif
                        @if($salesOrderId)<a class="fqr-ret__ref" href="{{ url('/sales/orders/' . $salesOrderId) }}">Sales order {{ $salesOrderId }}</a>@endif
                        @if($ret->return_type)<span class="fqr-ret__type">{{ $typeMap[$ret->return_type] ?? $ret->return_type }}</span>@endif
                    </span>
                </td>
                <td data-label="Items"><x-fulfillment.return-items :items="$retLines" :order="$salesOrderId" :currency="$currencyCode" /></td>
                <td class="num fqr-col-refund" data-label="Refund">
                    @if($ret->refund_amount !== null)
                        <span class="mono fqr-refund">{{ $currencyCode !== '' ? \App\Support\Money::foreign((float) $ret->refund_amount, $currencyCode) : \App\Support\Money::base((float) $ret->refund_amount) }}</span>
                    @else
                        <span class="rowsub">Not recorded</span>
                    @endif
                </td>
                <td class="fqr-col-status" data-label="Status">
                    <span class="fqr-status">
                        <x-ui.badge :state="$fqStates[$tone] ?? 'neutral'">{{ $statusLabel }}</x-ui.badge>
                        @if($ret->reason)
                            <span class="rowsub">Reason: {{ \Illuminate\Support\Str::limit($ret->reason, 40) }}</span>
                        @endif
                        <span class="rowsub">Parcel: @if($ret->tracking_number)<span class="mono">{{ $ret->tracking_number }}</span>@else none yet @endif</span>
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

@if($canManage)
    <x-ui.modal id="tiktok-returns-sync" title="Sync returns">
        <form method="POST" action="{{ route('ext.tiktok.orders.fetch_returns') }}" id="ttReturnsFetch" class="fq-sync">
            @csrf
            <div class="fq-sync__dates">
                <x-ui.input type="date" name="date_from" id="ttReturnFrom" label="Pull returns from" mono
                    :value="request('date_from', now()->subDays(15)->format('Y-m-d'))" />
                <x-ui.input type="date" name="date_to" id="ttReturnTo" label="Pull returns to" mono
                    :value="request('date_to', now()->format('Y-m-d'))" />
            </div>
            <p class="note fq-sync__note">Pulls returns from TikTok Shop opened between these dates. Update statuses ignores the dates.</p>
        </form>
        <form method="POST" action="{{ route('ext.tiktok.orders.fetch_returns') }}" id="ttReturnsUpdate">
            @csrf
        </form>
        <x-slot:foot>
            <x-ui.button type="submit" form="ttReturnsUpdate" data-close
                data-confirm="Re-read every return TikTok Shop has on file, ignoring the dates?"
                data-confirm-text="This refreshes statuses for returns the customer may have canceled."
                data-confirm-label="Update statuses">Update statuses</x-ui.button>
            <x-ui.button variant="primary" type="submit" form="ttReturnsFetch" data-close
                data-confirm="Fetch the returns and refunds TikTok Shop has on file for these dates?"
                data-confirm-label="Fetch returns">Fetch returns</x-ui.button>
        </x-slot:foot>
    </x-ui.modal>
@endif
</div>

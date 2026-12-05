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

    $canManageMagentoOrders = $canManageMagentoOrders ?? (auth()->user()?->hasPermission('manage_magento/order') ?? false);
    $canOpenSalesOrders = $canOpenSalesOrders ?? (bool) (auth()->user()?->hasPermission('view_sales/order') || auth()->user()?->hasPermission('manage_sales/order'));

    $wcQ = (string) ($filters['q'] ?? '');
    $wcImages = $wcImages ?? [];
    $wcPerPage = (int) ($per_page ?? 10);
    $wcPlacedFrom = (string) ($filters['placed_from'] ?? '');
    $wcPlacedTo = (string) ($filters['placed_to'] ?? '');
    $wcStatus = (string) ($filters['status'] ?? '');
    $wcHasFilters = $wcQ !== '' || $wcStatus !== '' || $wcPlacedFrom !== '' || $wcPlacedTo !== '';

    $wcStatuses = \Extensions\Magento\Models\MagentoOrderStatusMap::STATUSES;
    $wcStatusCounts = $status_counts ?? [];
    $wcStatusLabel = fn (string $s) => $s !== '' ? \App\Support\ChannelStatusTone::labelFor('magento.orders', $s) : 'No status';
    $wcScopeStep = $wcStatus !== '' ? $wcStatusLabel($wcStatus) : null;
    $wcConfirmFor = function (string $target, string $current, string $number) use ($wcStatusLabel, $storeLabel) {
        $text = match (true) {
            $target === 'complete' && $current === 'complete' => "Add the tracking number you typed to order {$number} on {$storeLabel}? Magento adds it to the order's last shipment at once.",
            $target === 'complete' => "Complete order {$number} on {$storeLabel}? Magento ships what is left at once, with the tracking number if you type a new one, and invoices what is not invoiced.",
            $target === 'canceled' => "Cancel order {$number} on {$storeLabel}? Magento cancels it at once. An order that is invoiced or shipped is refunded with a credit memo in Magento instead.",
            $target === 'holded' => "Put order {$number} on hold on {$storeLabel}? Magento holds it at once.",
            default => "Set order {$number} to {$wcStatusLabel($target)} on {$storeLabel}? Magento applies it at once and adds a comment saying so, with the tracking number if you type a new one.",
        };

        return $current === 'holded' && $target !== 'holded' ? $text . ' The hold is released first.' : $text;
    };
    $wcSortUrl = fn (string $col) => $panelSelfUrl(['sort' => $col, 'dir' => ($sort === $col && $dir === 'asc') ? 'desc' : 'asc'], ['page']);
    $fqStates = ['success' => 'good', 'warning' => 'warn', 'info' => 'info', 'danger' => 'bad', 'neutral' => 'neutral'];
    $wcSortMark = fn (string $col) => $sort === $col ? ($dir === 'asc' ? 'ascending' : 'descending') : null;
@endphp
<div class="fq-queue">
@push('fq-actions')
    @if($canManageMagentoOrders)
        <x-ui.button variant="primary" data-open="magento-sync">Sync orders</x-ui.button>
    @endif
@endpush

@unless($panelInHub ?? false)
    @if($canManageMagentoOrders)
        <div class="ltools fq-tools">
            <div class="fq-tools__end">@stack('fq-actions')</div>
        </div>
    @endif
@endunless

<div class="ltools fq-tools">
        <form class="ltools__search ltools__search--wide" method="GET" action="{{ $panelBaseUrl }}" role="search" aria-label="Magento orders" id="orders-filter">
            @foreach($panelHiddenParams as $panelHiddenKey => $panelHiddenValue)
                <input type="hidden" name="{{ $panelHiddenKey }}" value="{{ $panelHiddenValue }}">
            @endforeach
            <input type="hidden" name="sort" value="{{ $sort }}">
            <input type="hidden" name="dir" value="{{ $dir }}">
            @if($wcPerPage !== 10)
                <input type="hidden" name="per_page" value="{{ $wcPerPage }}">
            @endif
            <label class="lsearch">
                <span class="sr-only">Find an order by order number, customer, product or tracking</span>
                <x-ui.icon name="search" />
                <input class="input" type="search" name="q" value="{{ $wcQ }}" placeholder="Order no, customer, product or tracking" maxlength="200">
            </label>
            <label class="lfilter">
                <span class="sr-only">Filter by status</span>
                <select class="select" name="status">
                    <option value="">All statuses ({{ number_format((int) ($total_count ?? 0)) }})</option>
                    @foreach($wcStatuses as $wcS)
                        <option value="{{ $wcS }}" @selected($wcStatus === $wcS)>{{ $wcStatusLabel($wcS) }} ({{ number_format((int) ($wcStatusCounts[$wcS] ?? 0)) }})</option>
                    @endforeach
                </select>
            </label>
            <label class="lfilter fq-date">
                <span class="fq-date__label">Placed from</span>
                <input class="input mono" type="date" name="placed_from" value="{{ $wcPlacedFrom }}">
            </label>
            <label class="lfilter fq-date">
                <span class="fq-date__label">to</span>
                <input class="input mono" type="date" name="placed_to" value="{{ $wcPlacedTo }}">
            </label>
            <x-ui.button type="submit">Search</x-ui.button>
        </form>
        @if($wcHasFilters)
            <x-ui.button variant="ghost" class="ltools__clear" :href="$panelUrl()">Clear search</x-ui.button>
        @endif
</div>

@if($orders->count() === 0)
    @php
        if ($wcHasFilters) {
            $wcEmptyDesc = 'Nothing matches those filters. Clear them to see the full list.';
        } else {
            $wcEmptyDesc = $canManageMagentoOrders
                ? 'Nothing has been synced yet. Sync orders to pull them from this store.'
                : 'Nothing has been synced yet. Someone with permission to sync orders needs to pull them from this store first.';
        }
        $emptyFiltered = $wcHasFilters;
    @endphp
    <section class="sheet" aria-label="Magento orders">
        <x-ui.empty :icon="$wcHasFilters ? 'search' : 'inbox'" title="No orders here" :line="$wcEmptyDesc">
            @if($emptyFiltered)
                <x-ui.button :href="$panelUrl()">Show all orders</x-ui.button>
            @endif
        </x-ui.empty>
    </section>
@else
    @php \App\Support\Fulfillment\BuyerNotes::prime(collect($orders)->pluck('sales_order_id')); @endphp
    <x-ui.table grouped :caption="'Magento orders' . ($wcScopeStep ? ' in ' . $wcScopeStep : '')" phone="cards" class="fq-table" data-order-selection>
        @if($canManageMagentoOrders)
            <x-slot:bulk>
                <x-ui.bulk-bar>
                    <form method="POST" action="{{ route('fulfillment.print.pick', ['channel' => 'magento']) }}" id="magento-bulk-form" class="fq-bulk">
                        @csrf
                        <label class="lfilter">
                            <span class="sr-only">Change the selected orders' status to</span>
                            <select name="status" class="select select--row" form="magento-bulk-form">
                                @foreach($wcStatuses as $wcS)
                                    <option value="{{ $wcS }}" @selected($wcS === 'complete')>{{ $wcStatusLabel($wcS) }}</option>
                                @endforeach
                            </select>
                        </label>
                        <x-ui.button variant="primary" size="row" type="submit"
                            formaction="{{ route('ext.magento.orders.bulk_status', ['store' => $storeId]) }}"
                            data-confirm="Change the selected orders' status on {{ $storeLabel }}? Magento applies it at once. Complete ships what is left and invoices what is not invoiced. The customers are not emailed."
                            data-confirm-count="Change :n orders' status on {{ $storeLabel }}? Magento applies it at once. Complete ships what is left and invoices what is not invoiced. The customers are not emailed."
                            data-confirm-label="Change status"
                            data-busy="Updating {{ $storeLabel }}">Change status</x-ui.button>
                        <x-ui.button size="row" type="submit" formtarget="_blank">Print pick list</x-ui.button>
                        <x-ui.button size="row" type="submit" formtarget="_blank"
                            formaction="{{ route('fulfillment.print.packing', ['channel' => 'magento']) }}">Print packing lists</x-ui.button>
                        <x-ui.button variant="danger" size="row" type="submit"
                            formaction="{{ route('ext.magento.orders.bulk_delete', ['store' => $storeId]) }}"
                            data-confirm="Delete the selected orders from this store's list? The sales orders they created are not affected, and nothing on Magento changes."
                            data-confirm-count="Delete :n selected orders from this store's list? The sales orders they created are not affected, and nothing on Magento changes."
                            data-confirm-label="Delete">Delete selected</x-ui.button>
                    </form>
                </x-ui.bulk-bar>
            </x-slot:bulk>
        @endif
        <x-slot:head>
            <tr>
                <th class="fq-col-items">@if($canManageMagentoOrders)<span class="th-check"><label class="checkcell"><x-ui.checkbox bare label="Select every order on this page" data-all-check /></label><span>Products</span></span>@else Products @endif</th>
                <th class="num fq-col-qty">Qty</th>
                <th class="num fq-col-price">Price</th>
                <th class="num fq-col-total" @if($wcSortMark('total')) aria-sort="{{ $wcSortMark('total') }}" @endif><a class="osort" href="{{ $wcSortUrl('total') }}">Total @if($sort === 'total')<x-ui.icon :name="$dir === 'asc' ? 'arrow-up' : 'arrow-down'" />@endif</a></th>
                <th class="fq-col-pay" @if($wcSortMark('payment_method_title')) aria-sort="{{ $wcSortMark('payment_method_title') }}" @endif><a class="osort" href="{{ $wcSortUrl('payment_method_title') }}">Payment @if($sort === 'payment_method_title')<x-ui.icon :name="$dir === 'asc' ? 'arrow-up' : 'arrow-down'" />@endif</a></th>
                <th class="fq-col-courier" @if($wcSortMark('tracking_number')) aria-sort="{{ $wcSortMark('tracking_number') }}" @endif><a class="osort" href="{{ $wcSortUrl('tracking_number') }}">Courier @if($sort === 'tracking_number')<x-ui.icon :name="$dir === 'asc' ? 'arrow-up' : 'arrow-down'" />@endif</a></th>
                <th class="fq-col-status" @if($wcSortMark('status')) aria-sort="{{ $wcSortMark('status') }}" @endif><a class="osort" href="{{ $wcSortUrl('status') }}">Status @if($sort === 'status')<x-ui.icon :name="$dir === 'asc' ? 'arrow-up' : 'arrow-down'" />@endif</a></th>
                <th class="fq-col-act"><span class="sr-only">Actions</span></th>
            </tr>
        </x-slot:head>
        @foreach($orders as $o)
            @php
                $wcStatusRaw = (string) ($o->status ?? '');
                $wcNumber = (string) ($o->magento_order_number ?: $o->magento_order_id);
                $wcCustomer = trim((string) ($o->customer_name ?? ''));
                $wcTracking = trim((string) ($o->tracking_number ?? ''));
                $wcPayment = trim((string) ($o->payment_method_title ?: $o->payment_method ?? ''));
                $wcCreated = $o->order_created_at ? $o->order_created_at->format('Y-m-d H:i') : null;
                $wcItems = $o->products ? $o->products->all() : [];
                $wcItemCount = count($wcItems);
                $wcLines = array_map(function ($wcItem) use ($wcImages) {
                    $wcImg = trim((string) ($wcImages[trim((string) ($wcItem->sku ?? ''))] ?? ''));

                    return [
                        'name' => (string) ($wcItem->name ?? ''),
                        'sku' => (string) ($wcItem->sku ?? ''),
                        'variation' => $wcItem->variation_label ?? null,
                        'quantity' => (int) ($wcItem->quantity ?? 1),
                        'image' => $wcImg !== '' ? \App\Services\Media\ImageCache::url($wcImg) : '',
                        'price' => (float) $wcItem->price > 0 ? (float) $wcItem->price : null,
                    ];
                }, $wcItems);
                $wcTone = \App\Support\ChannelStatusTone::toneFor('magento.orders', $wcStatusRaw);
                $wcIsSettled = in_array($wcStatusRaw, ['complete', 'closed', 'canceled'], true);
                $wcTargets = $wcStatusRaw === 'complete' ? ['complete'] : $wcStatuses;
                $wcTarget = $wcStatusRaw === 'processing' ? 'complete' : $wcStatusRaw;
            @endphp
            @php $fqSpan = max(1, count($wcLines)); @endphp
            <tbody class="tgroup" data-order="{{ $o->id }}">
                <x-fulfillment.order-head :cols="8" :number="$wcNumber" :href="$o->sales_order_id && $canOpenSalesOrders ? route('orders.show', $o->sales_order_id) : null" :customer="$wcCustomer" :count="count($wcLines)" :sales="$o->sales_order_id" :sales-href="$o->sales_order_id && $canOpenSalesOrders ? route('orders.show', $o->sales_order_id) : null" :date="$wcCreated" :note="$o->sales_order_id">
                    @if($canManageMagentoOrders)
                        <x-slot:check><label class="checkcell"><x-ui.checkbox bare :label="'Select order ' . $wcNumber" name="ids[]" :value="$o->id" form="magento-bulk-form" data-row-check /></label></x-slot:check>
                    @endif
                </x-fulfillment.order-head>
                <x-fulfillment.lines :items="$wcLines" :order="$o->sales_order_id">
                    <td class="num fq-col-total tgroup__span" rowspan="{{ $fqSpan }}" data-label="Total">
                        <span class="mono">{{ \App\Support\Money::base((float) $o->total) }}</span>
                    </td>
                    <td class="fq-col-pay tgroup__span" rowspan="{{ $fqSpan }}" data-label="Payment">
                        @if($wcPayment !== '')
                            {{ $wcPayment }}
                        @else
                            <span class="rowsub">Not recorded</span>
                        @endif
                    </td>
                    <td class="fq-col-courier tgroup__span" rowspan="{{ $fqSpan }}" data-label="Courier">
                        @if($wcTracking !== '')
                            <span class="rowsub mono">{{ $wcTracking }}</span>
                        @else
                            <span class="rowsub">None</span>
                        @endif
                    </td>
                    <td class="fq-col-status tgroup__span" rowspan="{{ $fqSpan }}" data-label="Status">
                        <x-ui.badge :state="$fqStates[$wcTone] ?? 'neutral'">{{ $wcStatusLabel($wcStatusRaw) }}</x-ui.badge>
                        @if($canManageMagentoOrders && (!$wcIsSettled || $wcStatusRaw === 'complete'))
                            <form method="POST" action="{{ route('ext.magento.orders.status', ['store' => $storeId, 'order' => $o->id]) }}" class="fq-rowform"
                                  data-busy="Updating {{ $storeLabel }}">
                                @csrf
                                <label class="fq-rowform__field">
                                    <span class="sr-only">Status for order {{ $wcNumber }}</span>
                                    <select name="status" class="select select--row" data-magento-status-target>
                                        @foreach($wcTargets as $wcS)
                                            <option value="{{ $wcS }}" data-confirm-text="{{ $wcConfirmFor($wcS, $wcStatusRaw, $wcNumber) }}" @selected($wcS === $wcTarget)>{{ $wcStatusLabel($wcS) }}</option>
                                        @endforeach
                                    </select>
                                </label>
                                <label class="fq-rowform__field">
                                    <span class="sr-only">Tracking number for order {{ $wcNumber }}, optional</span>
                                    <input class="input input--row mono" name="tracking_number" placeholder="Tracking" value="{{ $wcTracking }}">
                                </label>
                                <x-ui.button size="row" type="submit" data-magento-status-submit
                                    :data-confirm="$wcConfirmFor(in_array($wcTarget, $wcTargets, true) ? $wcTarget : $wcTargets[0], $wcStatusRaw, $wcNumber)"
                                    data-confirm-label="Update">Update</x-ui.button>
                            </form>
                        @endif
                    </td>
                    <td class="fq-col-act tgroup__span" rowspan="{{ $fqSpan }}" data-label="">
                        @if($canManageMagentoOrders || ($o->sales_order_id && $canOpenSalesOrders))
                        <div class="fq-acts">
                        <x-ui.row-menu :label="'Actions for order ' . $wcNumber" :id="'mg-menu-' . $o->id">
                            @if($o->sales_order_id && $canOpenSalesOrders)
                                <x-ui.menu-item icon="receipt" :href="route('orders.show', $o->sales_order_id)">Sales order {{ $o->sales_order_id }}</x-ui.menu-item>
                            @endif
                            @if($canManageMagentoOrders)
                                <form method="POST" action="{{ route('fulfillment.print.packing', ['channel' => 'magento']) }}" target="_blank">
                                    @csrf
                                    <input type="hidden" name="ids[]" value="{{ $o->id }}">
                                    <x-ui.menu-item icon="file" type="submit">Packing list</x-ui.menu-item>
                                </form>
                                <hr class="menu__sep">
                                <form id="wc-del-{{ $o->id }}" method="POST" action="{{ route('ext.magento.orders.destroy', ['store' => $storeId, 'order' => $o->id]) }}">
                                    @csrf
                                    @method('DELETE')
                                    <x-ui.menu-item icon="trash" type="submit" danger
                                        data-confirm="Delete order {{ $wcNumber }} from this store's list? The sales order it created is not affected, and nothing on Magento changes."
                                        data-confirm-label="Delete">Delete</x-ui.menu-item>
                                </form>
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

@if($canManageMagentoOrders)
    <x-ui.modal id="magento-sync" title="Sync orders">
        <form method="POST" action="{{ route('ext.magento.orders.fetch', ['store' => $storeId]) }}" id="formFetchMagentoOrders" class="fq-sync" data-busy="Fetching orders">
            @csrf
            <x-ui.input type="date" name="date_from" id="wcDateFrom" label="Pull orders modified from" mono
                :value="request('date_from', now()->subDays(15)->format('Y-m-d'))" />
            <p class="note fq-sync__note">Pulls orders from this store from the date above. The scheduled sync does this every five minutes.</p>
        </form>
        <x-slot:foot>
            <x-ui.button variant="primary" type="submit" form="formFetchMagentoOrders" id="btnFetchMagentoOrders" data-close
                data-confirm="Fetch orders from this Magento store from the chosen date?"
                data-confirm-text="Any order that has not been seen before will adjust stock."
                data-confirm-label="Fetch orders">Fetch orders</x-ui.button>
        </x-slot:foot>
    </x-ui.modal>
@endif
</div>

@if($canManageMagentoOrders)
    <div class="fq-overlays">
        <x-channel.order-fetch channel="magento" :store-id="(int) $storeId" form-id="formFetchMagentoOrders" channel-label="Magento"
            :begin-url="route('ext.magento.orders.fetch_run_begin', ['store' => $storeId])" :step-url="route('ext.magento.orders.fetch_run_step', ['store' => $storeId, 'run' => 0])" :stop-url="route('ext.magento.orders.fetch_run_stop', ['store' => $storeId, 'run' => 0])" :state-url="route('ext.magento.orders.fetch_run_state', ['store' => $storeId, 'run' => 0])" />
    </div>
@endif

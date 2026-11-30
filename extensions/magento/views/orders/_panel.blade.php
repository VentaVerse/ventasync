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
    $wcActiveFilters = 0;
    if ($wcPlacedFrom !== '') { $wcActiveFilters++; }
    if ($wcPlacedTo !== '') { $wcActiveFilters++; }
    if ($wcPerPage !== 10) { $wcActiveFilters++; }
@endphp

<button type="button" class="x-desk-toggle" data-desk-toggle aria-expanded="true">
    <span data-desk-label>Find, dates and sync</span>
    <span class="x-desk-toggle__mark" aria-hidden="true">&#9662;</span>
</button>

<div class="x-toolbar">
<form method="GET" action="{{ $panelBaseUrl }}" class="x-filters" data-desk-tool id="orders-filter">
@foreach($panelHiddenParams as $panelHiddenKey => $panelHiddenValue)    <input type="hidden" name="{{ $panelHiddenKey }}" value="{{ $panelHiddenValue }}">
@endforeach    <input type="hidden" name="sort" value="{{ $sort }}">
    <input type="hidden" name="dir" value="{{ $dir }}">
    <x-blotter.input type="search" name="q" class="x-filters__find" value="{{ $wcQ }}"
                placeholder="Order no, customer, product or tracking"
                aria-label="Find an order by order number, customer, product or tracking" />
    <div class="x-select-wrap x-filters__select">
        <select name="status" class="x-input" data-autosubmit aria-label="Filter by status">
            <option value="">All statuses ({{ number_format((int) ($total_count ?? 0)) }})</option>
            @foreach($wcStatuses as $wcS)
                <option value="{{ $wcS }}" @selected($wcStatus === $wcS)>{{ $wcStatusLabel($wcS) }} ({{ number_format((int) ($wcStatusCounts[$wcS] ?? 0)) }})</option>
            @endforeach
        </select>
        <x-blotter.icon name="chevron-down" size="14" class="x-select-wrap__chevron" />
    </div>
    <x-blotter.foldout label="Filters" :count="$wcActiveFilters ?: null">
        <span class="x-filters__group">
            <span class="x-filters__group-label">Show orders placed</span>
            <x-blotter.input type="date" name="placed_from" class="x-filters__date" value="{{ $wcPlacedFrom }}" aria-label="Placed on or after" title="Placed on or after" />
            <x-blotter.input type="date" name="placed_to" class="x-filters__date" value="{{ $wcPlacedTo }}" aria-label="Placed on or before" title="Placed on or before" />
        </span>
        <div class="x-select-wrap x-filters__select x-filters__select--narrow">
            <select name="per_page" class="x-input" data-autosubmit aria-label="Orders per page">
                @foreach([10, 20, 50, 100] as $n)
                    <option value="{{ $n }}" @selected($wcPerPage === $n)>{{ $n }} per page</option>
                @endforeach
            </select>
            <x-blotter.icon name="chevron-down" size="14" class="x-select-wrap__chevron" />
        </div>
    </x-blotter.foldout>
    <x-blotter.button type="submit" variant="secondary">Search</x-blotter.button>
    @if($wcHasFilters)
        <a class="x-filters__reset" href="{{ $panelUrl() }}">Reset</a>
    @endif
</form>
@if($canManageMagentoOrders)
    <x-blotter.foldout label="Sync" class="x-toolbar__sync" hint="Pulls orders from this store from the date below. The scheduled sync does this every five minutes.">
        <div class="x-cmdbar x-cmdbar--folded">
            <form method="POST" action="{{ route('ext.magento.orders.fetch', ['store' => $storeId]) }}" id="formFetchMagentoOrders" class="x-cmdbar__row"
                  data-confirm="Fetch orders from this Magento store from the chosen date? Any order that has not been seen before will adjust stock."
                  data-busy="Fetching orders" data-confirm-tone="primary">
                @csrf
                <div class="x-cmdbar__field">
                    <label class="x-cmdbar__label" for="wcDateFrom">Pull orders modified from</label>
                    <x-blotter.input type="date" id="wcDateFrom" name="date_from" class="x-cmdbar__date"
                                value="{{ old('date_from', request('date_from', now()->subDays(15)->format('Y-m-d'))) }}" />
                </div>
                <div class="x-cmdbar__spacer"></div>
                <div class="x-cmdbar__actions">
                    <x-blotter.button type="submit" variant="primary" id="btnFetchMagentoOrders">Fetch orders</x-blotter.button>
                </div>
            </form>
            <x-channel.order-fetch channel="magento" :store-id="(int) $storeId" form-id="formFetchMagentoOrders" channel-label="Magento"
                :begin-url="route('ext.magento.orders.fetch_run_begin', ['store' => $storeId])" :step-url="route('ext.magento.orders.fetch_run_step', ['store' => $storeId, 'run' => 0])" :stop-url="route('ext.magento.orders.fetch_run_stop', ['store' => $storeId, 'run' => 0])" :state-url="route('ext.magento.orders.fetch_run_state', ['store' => $storeId, 'run' => 0])" />
        </div>
    </x-blotter.foldout>
@endif
</div>

@if($orders->count() === 0)
    @php
        if ($wcHasFilters) {
            $wcEmptyDesc = 'Nothing matches those filters. Clear them to see the full list.';
        } else {
            $wcEmptyDesc = $canManageMagentoOrders
                ? 'Nothing has been synced yet. Pick a date above and fetch orders from this store.'
                : 'Nothing has been synced yet. Someone with permission to sync orders needs to pull them from this store first.';
        }
        $emptyFiltered = $wcHasFilters;
    @endphp
    <x-blotter.empty title="No orders here" :description="$wcEmptyDesc">
        @if($emptyFiltered)
            <x-slot:action>
                <x-blotter.button variant="secondary" :href="$panelUrl()">Show all orders</x-blotter.button>
            </x-slot:action>
        @endif
    </x-blotter.empty>
@else
@if($canManageMagentoOrders)
<div data-order-selection>
    <x-blotter.selectbar :step="$wcScopeStep">
        <form method="POST" action="{{ route('fulfillment.print.pick', ['channel' => 'magento']) }}"
              id="magento-bulk-form" class="x-selectbar__actions" data-selection-actions hidden>
            @csrf
            <div class="x-select-wrap x-selectbar__select">
                <select name="status" class="x-input x-input--sm" aria-label="Change the selected orders' status to" form="magento-bulk-status">
                    @foreach($wcStatuses as $wcS)
                        <option value="{{ $wcS }}" @selected($wcS === 'complete')>{{ $wcStatusLabel($wcS) }}</option>
                    @endforeach
                </select>
                <x-blotter.icon name="chevron-down" size="14" class="x-select-wrap__chevron" />
            </div>
            <x-blotter.button type="submit" variant="primary" size="sm"
                         formaction="{{ route('ext.magento.orders.bulk_status', ['store' => $storeId]) }}"
                         data-confirm="Change the selected orders' status on {{ $storeLabel }}? Magento applies it at once. Complete ships what is left and invoices what is not invoiced. The customers are not emailed."
                         data-confirm-count="Change :n orders' status on {{ $storeLabel }}? Magento applies it at once. Complete ships what is left and invoices what is not invoiced. The customers are not emailed."
                         data-busy="Updating {{ $storeLabel }}">Change status</x-blotter.button>
            <span class="x-selectbar__split"></span>
            <x-blotter.button type="submit" variant="secondary" size="sm" formtarget="_blank">Print pick list</x-blotter.button>
            <x-blotter.button type="submit" variant="secondary" size="sm" formtarget="_blank"
                         formaction="{{ route('fulfillment.print.packing', ['channel' => 'magento']) }}">Print packing lists</x-blotter.button>
            <x-blotter.hint label="About these two lists">One pick list for the whole selection, with lines consolidated by SKU. Packing lists are one per order, to go in the parcel.</x-blotter.hint>
            <span class="x-selectbar__split"></span>
            <x-blotter.button type="submit" variant="danger" size="sm"
                         formaction="{{ route('ext.magento.orders.bulk_delete', ['store' => $storeId]) }}"
                         data-confirm="Delete the selected orders from this store's list? The sales orders they created are not affected, and nothing on Magento changes."
                         data-confirm-count="Delete :n selected orders from this store's list? The sales orders they created are not affected, and nothing on Magento changes.">Delete selected</x-blotter.button>
        </form>
    </x-blotter.selectbar>
@endif
<x-blotter.table caption="{{ 'Magento orders' . ($wcScopeStep ? ' in ' . $wcScopeStep : '') }}" class="x-table--stack">
    <x-slot:head>
        <tr>
            <th scope="col" class="vt-col-products">Products</th>
            <th scope="col" class="vt-col-qty">Qty</th>
            <th scope="col" class="vt-col-price x-td-num">Price</th>
            <th scope="col" class="vt-col-total x-td-num">
                <a class="x-th-sort x-th-sort--num" href="{{ $wcSortUrl('total') }}">Total @if($sort === 'total')<x-blotter.icon name="{{ $dir === 'asc' ? 'chevron-up' : 'chevron-down' }}" size="12" />@endif</a>
            </th>
            <th scope="col" class="vt-col-pay">
                <a class="x-th-sort" href="{{ $wcSortUrl('payment_method_title') }}">Payment @if($sort === 'payment_method_title')<x-blotter.icon name="{{ $dir === 'asc' ? 'chevron-up' : 'chevron-down' }}" size="12" />@endif</a>
            </th>
            <th scope="col" class="vt-col-track">
                <a class="x-th-sort" href="{{ $wcSortUrl('tracking_number') }}">Tracking @if($sort === 'tracking_number')<x-blotter.icon name="{{ $dir === 'asc' ? 'chevron-up' : 'chevron-down' }}" size="12" />@endif</a>
            </th>
            <th scope="col" class="vt-col-status">
                <a class="x-th-sort" href="{{ $wcSortUrl('status') }}">Status @if($sort === 'status')<x-blotter.icon name="{{ $dir === 'asc' ? 'chevron-up' : 'chevron-down' }}" size="12" />@endif</a>
            </th>
            <th scope="col" class="vt-col-act"><span class="x-sr">Actions</span></th>
        </tr>
    </x-slot:head>
    @php \App\Support\Fulfillment\BuyerNotes::prime(collect($orders)->pluck('sales_order_id')); @endphp
    @foreach($orders as $o)
        @php
            $wcStatusRaw = (string) ($o->status ?? '');
            $wcNumber = (string) ($o->magento_order_number ?: $o->magento_order_id);
            $wcCustomer = trim((string) ($o->customer_name ?? ''));
            $wcTracking = trim((string) ($o->tracking_number ?? ''));
            $wcPayment = trim((string) ($o->payment_method_title ?: $o->payment_method ?? ''));
            $wcCreated = $o->order_created_at ? $o->order_created_at->format('Y-m-d H:i') : null;
            $wcItems = $o->products ? $o->products->all() : [];
            $wcRows = $wcItems !== [] ? $wcItems : [null];
            $wcLineCount = count($wcRows);
            $wcItemCount = count($wcItems);
            $wcTone = \App\Support\ChannelStatusTone::toneFor('magento.orders', $wcStatusRaw);
            $wcIsSettled = in_array($wcStatusRaw, ['complete', 'closed', 'canceled'], true);
            $wcTargets = $wcStatusRaw === 'complete' ? ['complete'] : $wcStatuses;
            $wcTarget = $wcStatusRaw === 'processing' ? 'complete' : $wcStatusRaw;
        @endphp
        <tr class="co-band">
            <td colspan="8">
                <div class="co-band__row">
                    <div class="co-band__left">
                        @if($canManageMagentoOrders)
                            <input type="checkbox" class="x-pick" data-selection-item name="ids[]" value="{{ $o->id }}" form="magento-bulk-form" aria-label="Select order {{ $wcNumber }}">
                        @endif
                        <span class="co-band__label">Customer</span>
                        @if($wcCustomer !== '')
                            <span class="co-band__value">{{ $wcCustomer }}</span>
                        @else
                            <span class="co-empty-mark">Not recorded</span>
                        @endif
                        <span class="co-band__label">Order</span>
                        <span class="co-band__value co-band__value--mono">{{ $wcNumber }}</span>
                        @if($wcItemCount > 0)
                            <span class="co-band__muted">({{ $wcItemCount }} {{ $wcItemCount === 1 ? 'item' : 'items' }})</span>
                        @endif
                        @if($o->sales_order_id && $canOpenSalesOrders)
                            <a class="co-ref" href="{{ route('orders.show', $o->sales_order_id) }}">Sales order {{ $o->sales_order_id }}</a>
                        @elseif($o->sales_order_id)
                            <span class="co-band__muted">Sales order {{ $o->sales_order_id }}</span>
                        @endif
                    </div>
                    <div class="co-band__right">
                        @if($wcCreated)
                            <span class="co-band__label">Created</span>
                            <span class="co-band__value co-band__value--mono">{{ $wcCreated }}</span>
                        @endif
                    </div>
                </div>
            </td>
        </tr>
        <x-fulfillment.buyer-note :order="$o->sales_order_id" :colspan="8" />
        @foreach($wcRows as $wcIdx => $wcItem)
        <tr class="co-itemrow {{ $wcIdx === $wcLineCount - 1 ? 'co-itemrow--last' : '' }}">
            <td class="vt-col-products" data-label="Products">
                <div class="co-item">
                    @php $wcImg = trim((string) ($wcImages[trim((string) ($wcItem?->sku ?? ''))] ?? '')); @endphp
                    <div class="order-img-wrap">
                        @if($wcImg !== '')
                            <img class="order-img" src="{{ \App\Services\Media\ImageCache::url($wcImg) }}" alt="" loading="lazy">
                        @else
                            <span class="co-item__none">No image</span>
                        @endif
                    </div>
                    <div class="co-item__body">
                        <span class="co-item__name">{{ trim((string) ($wcItem?->name ?? '')) !== '' ? $wcItem->name : 'Unnamed product' }}</span>
                        <div class="co-item__meta">
                            @if(trim((string) ($wcItem?->sku ?? '')) !== '')
                                <span class="co-item__sku">{{ $wcItem->sku }}</span>
                            @endif
                            <x-fulfillment.variation :sku="$wcItem?->sku" :fallback="$wcItem?->variation_label" :order="$o->sales_order_id" :name="$wcItem?->name" />
                        </div>
                    </div>
                </div>
            </td>
            <td class="vt-col-qty" data-label="Qty"><span class="co-qty">&times;{{ max(1, (int) ($wcItem?->quantity ?? 1)) }}</span></td>
            <td class="vt-col-price x-td-num" data-label="Price">
                @if($wcItem && (float) $wcItem->price > 0)
                    <span class="co-price">{{ \App\Support\Money::base((float) $wcItem->price) }}</span>
                @else
                    <span class="co-empty-mark">-</span>
                @endif
            </td>
            @if($wcIdx === 0)
            <td class="vt-col-total x-td-num" rowspan="{{ $wcLineCount }}" data-label="Total"><span class="co-total">{{ \App\Support\Money::base((float) $o->total) }}</span></td>
            <td class="vt-col-pay" rowspan="{{ $wcLineCount }}" data-label="Payment">
                @if($wcPayment !== '')
                    <span class="vt-pay">{{ $wcPayment }}</span>
                @else
                    <span class="co-empty-mark">-</span>
                @endif
            </td>
            <td class="vt-col-track" rowspan="{{ $wcLineCount }}" data-label="Tracking">
                @if($wcTracking !== '')
                    <span class="co-ship__no">{{ $wcTracking }}</span>
                @else
                    <span class="co-empty-mark">-</span>
                @endif
            </td>
            <td class="vt-col-status" rowspan="{{ $wcLineCount }}" data-label="Status">
                <div class="co-status"><x-blotter.badge :tone="$wcTone">{{ $wcStatusLabel($wcStatusRaw) }}</x-blotter.badge></div>
            </td>
            <td class="vt-col-act" rowspan="{{ $wcLineCount }}">
                @if(!$canManageMagentoOrders)
                    <span class="co-empty-mark">-</span>
                @else
                <div class="co-actions co-actions--wrap">
                    @if(!$wcIsSettled || $wcStatusRaw === 'complete')
                        <form method="POST" action="{{ route('ext.magento.orders.status', ['store' => $storeId, 'order' => $o->id]) }}" class="x-docs wc-status-form"
                              data-confirm="{{ $wcConfirmFor(in_array($wcTarget, $wcTargets, true) ? $wcTarget : $wcTargets[0], $wcStatusRaw, $wcNumber) }}"
                              data-confirm-verb="Update" data-busy="Updating {{ $storeLabel }}">
                            @csrf
                            <div class="x-select-wrap">
                                <select name="status" class="x-input x-input--sm" aria-label="Status for order {{ $wcNumber }}" data-magento-status-target>
                                    @foreach($wcTargets as $wcS)
                                        <option value="{{ $wcS }}" data-confirm-text="{{ $wcConfirmFor($wcS, $wcStatusRaw, $wcNumber) }}" @selected($wcS === $wcTarget)>{{ $wcStatusLabel($wcS) }}</option>
                                    @endforeach
                                </select>
                                <x-blotter.icon name="chevron-down" size="14" class="x-select-wrap__chevron" />
                            </div>
                            <x-blotter.input name="tracking_number" size="sm" placeholder="Tracking" value="{{ $wcTracking }}" aria-label="Tracking number for order {{ $wcNumber }}, optional" />
                            <x-blotter.button type="submit" variant="secondary" size="sm">Update</x-blotter.button>
                        </form>
                    @endif
                    <form method="POST" class="x-docs" action="{{ route('fulfillment.print.packing', ['channel' => 'magento']) }}" target="_blank">
                        @csrf
                        <input type="hidden" name="ids[]" value="{{ $o->id }}">
                        <button type="submit" class="x-doc">Packing list</button>
                    </form>
                    <x-blotter.menu label="Order {{ $wcNumber }} actions">
                        <button type="button" class="x-menu__item x-menu__item--danger"
                                data-confirm="Delete order {{ $wcNumber }} from this store's list? The sales order it created is not affected, and nothing on Magento changes."
                                data-confirm-submit="wc-del-{{ $o->id }}">Delete</button>
                        <form id="wc-del-{{ $o->id }}" method="POST" action="{{ route('ext.magento.orders.destroy', ['store' => $storeId, 'order' => $o->id]) }}" class="x-sr">
                            @csrf
                            @method('DELETE')
                        </form>
                    </x-blotter.menu>
                </div>
                @endif
            </td>
            @endif
        </tr>
        @endforeach
    @endforeach
</x-blotter.table>
</div>
<x-blotter.pager :paginator="$orders" />
@endif

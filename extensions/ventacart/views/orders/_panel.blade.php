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

    $canManageVentaOrders = $canManageVentaOrders
        ?? (auth()->user()?->hasPermission('manage_ventacart/order') ?? false);

    $canOpenSalesOrders = $canOpenSalesOrders ?? (bool) (auth()->user()?->hasPermission('view_sales/order')
        || auth()->user()?->hasPermission('manage_sales/order'));

    $vtQ = (string) ($filters['q'] ?? '');
    $vtImages = $vtImages ?? [];
    $vtPerPage = (int) ($per_page ?? 10);
    $vtPlacedFrom = (string) ($filters['placed_from'] ?? '');
    $vtPlacedTo = (string) ($filters['placed_to'] ?? '');
    $vtStatus = (string) ($filters['status'] ?? '');
    $vtHasFilters = $vtQ !== '' || $vtStatus !== '' || $vtPlacedFrom !== '' || $vtPlacedTo !== '';
    $fqStates = ['success' => 'good', 'warning' => 'warn', 'info' => 'info', 'danger' => 'bad', 'neutral' => 'neutral'];

    $tabs = $tabs ?? [];
    $active_tab = strtoupper((string) ($active_tab ?? 'TO_SHIP'));
    $tab_counts = $tab_counts ?? [];
    $pending_sub_counts = $pending_sub_counts ?? [];
    $pendingSub = $pending_subtab ?? request()->query('pending_sub', 'to_pack');

    $vtStatusLabel = fn (string $s) => $s !== ''
        ? \App\Support\ChannelStatusTone::labelFor('ventacart.orders', $s)
        : 'No status';

    $vtScopeStep = $vtStatus !== ''
        ? $vtStatusLabel($vtStatus)
        : ($active_tab === 'TO_SHIP'
            ? (['to_pack' => 'To Pack', 'to_handover' => 'To Handover'][$pendingSub] ?? 'To Ship')
            : ($active_tab === 'ALL' ? null : ($tabs[$active_tab] ?? null)));

    $vtSortUrl = fn (string $col) => $panelSelfUrl(
        ['sort' => $col, 'dir' => ($sort === $col && $dir === 'asc') ? 'desc' : 'asc'],
        ['page']
    );
    $vtSortMark = fn (string $col) => $sort === $col ? ($dir === 'asc' ? 'ascending' : 'descending') : null;

    $vtTabLinks = [];
    foreach ($tabs as $vtKey => $vtLabel) {
        $vtKey = strtoupper((string) $vtKey);
        $vtTabLinks[] = [
            'label' => $vtLabel,
            'count' => $tab_counts[$vtKey] ?? null,
            'url' => $panelSelfUrl(['tab' => $vtKey], ['page', 'pending_sub', 'status']),
            'current' => $active_tab === $vtKey,
        ];
    }
    $vtStepLinks = [];
    foreach (['to_pack' => 'To Pack', 'to_handover' => 'To Handover'] as $vtSubKey => $vtSubLabel) {
        $vtStepLinks[] = [
            'label' => $vtSubLabel,
            'count' => $pending_sub_counts[$vtSubKey] ?? null,
            'url' => $panelSelfUrl(['tab' => 'TO_SHIP', 'pending_sub' => $vtSubKey], ['page', 'status']),
            'current' => $pendingSub === $vtSubKey || ($pendingSub === '' && $vtSubKey === 'to_pack'),
        ];
    }
@endphp
<div class="fq-queue">
@push('fq-actions')
    @if($canManageVentaOrders)
        <x-ui.button variant="primary" data-open="ventacart-sync">Sync orders</x-ui.button>
    @endif
@endpush

<div class="ltools fq-tools">
    <x-fulfillment.segments :links="$vtTabLinks" label="Order status" />
    @unless($panelInHub ?? false)
        <div class="fq-tools__end">@stack('fq-actions')</div>
    @endunless
</div>

<div class="ltools fq-tools">
    <form class="ltools__search ltools__search--wide" method="GET" action="{{ $panelBaseUrl }}" role="search" aria-label="Storefront orders" id="orders-filter">
        @foreach($panelHiddenParams as $panelHiddenKey => $panelHiddenValue)
            <input type="hidden" name="{{ $panelHiddenKey }}" value="{{ $panelHiddenValue }}">
        @endforeach
        <input type="hidden" name="tab" value="{{ $active_tab }}">
        @if($active_tab === 'TO_SHIP')
            <input type="hidden" name="pending_sub" value="{{ $pendingSub }}">
        @endif
        @if($vtStatus !== '')
            <input type="hidden" name="status" value="{{ $vtStatus }}">
        @endif
        <input type="hidden" name="sort" value="{{ $sort }}">
        <input type="hidden" name="dir" value="{{ $dir }}">
        @if($vtPerPage !== 10)
            <input type="hidden" name="per_page" value="{{ $vtPerPage }}">
        @endif
        <label class="lsearch">
            <span class="sr-only">Find an order by order number, customer, product or tracking</span>
            <x-ui.icon name="search" />
            <input class="input" type="search" name="q" value="{{ $vtQ }}" placeholder="Order no, customer, product or tracking" maxlength="200">
        </label>
        <label class="lfilter fq-date">
            <span class="fq-date__label">Placed from</span>
            <input class="input mono" type="date" name="placed_from" value="{{ $vtPlacedFrom }}">
        </label>
        <label class="lfilter fq-date">
            <span class="fq-date__label">to</span>
            <input class="input mono" type="date" name="placed_to" value="{{ $vtPlacedTo }}">
        </label>
        <x-ui.button type="submit">Search</x-ui.button>
    </form>
    @if($active_tab === 'TO_SHIP')
        <x-fulfillment.segments :links="$vtStepLinks" label="To Ship step" />
    @endif
    @if($vtHasFilters)
        <x-ui.button variant="ghost" class="ltools__clear" :href="$panelUrl()">Clear search</x-ui.button>
    @endif
</div>

@if($orders->count() === 0)
    @php
        if ($vtHasFilters) {
            $vtEmptyDesc = 'Nothing matches those filters. Clear them to see the full list.';
        } elseif ($active_tab !== 'ALL' && $vtScopeStep) {
            $vtEmptyDesc = 'No orders in ' . $vtScopeStep . ' right now.';
        } else {
            $vtEmptyDesc = $canManageVentaOrders
                ? 'Nothing has been synced yet. Sync orders to pull them from this store.'
                : 'Nothing has been synced yet. Someone with permission to sync orders needs to pull them from this store first.';
        }

        $emptyFiltered = (isset($active_tab) && strtoupper((string) $active_tab) !== 'ALL')
            || collect(request()->except(array_merge(array_keys($panelHiddenParams ?? []), ['page'])))
            ->filter(fn ($v, $k) => $v !== null && $v !== '' && !($k === 'tab' && $v === 'ALL'))
            ->isNotEmpty();
    @endphp
    <section class="sheet" aria-label="Storefront orders">
        <x-ui.empty :icon="$vtHasFilters ? 'search' : 'inbox'" title="No orders here" :line="$vtEmptyDesc">
            @if($emptyFiltered)
                <x-ui.button :href="isset($active_tab) ? $panelUrl(['tab' => 'ALL']) : $panelUrl()">Show all orders</x-ui.button>
            @endif
        </x-ui.empty>
    </section>
@else
    @php \App\Support\Fulfillment\BuyerNotes::prime(collect($orders)->pluck('sales_order_id')); @endphp
    <x-ui.table grouped :caption="'Storefront orders' . ($vtScopeStep ? ' in ' . $vtScopeStep : '')" phone="cards" class="fq-table" data-order-selection>
        @if($canManageVentaOrders)
            <x-slot:bulk>
                <x-ui.bulk-bar>
                    <form method="POST" action="{{ route('fulfillment.print.pick', ['channel' => 'ventacart']) }}" id="ventacart-bulk-form" class="fq-bulk">
                        @csrf
                        <x-ui.button size="row" type="submit" formtarget="_blank">Print pick list</x-ui.button>
                        <x-ui.button size="row" type="submit" formtarget="_blank"
                            formaction="{{ route('fulfillment.print.packing', ['channel' => 'ventacart']) }}">Print packing lists</x-ui.button>
                        <x-ui.button size="row" variant="danger" type="submit"
                            formaction="{{ route('ext.ventacart.orders.bulk_delete', $storeId) }}"
                            data-confirm="Delete the selected orders from this store?"
                            data-confirm-count="Delete :n selected orders from this store?"
                            data-confirm-text="The sales orders they created are not affected."
                            data-confirm-label="Delete">Delete selected</x-ui.button>
                    </form>
                </x-ui.bulk-bar>
            </x-slot:bulk>
        @endif
        <x-slot:head>
            <tr>
                <th class="fq-col-items">@if($canManageVentaOrders)<span class="th-check"><label class="checkcell"><x-ui.checkbox bare label="Select every order on this page" data-all-check /></label><span>Products</span></span>@else Products @endif</th>
                <th class="num fq-col-qty">Qty</th>
                <th class="num fq-col-price">Price</th>
                <th class="num fq-col-total" @if($vtSortMark('total')) aria-sort="{{ $vtSortMark('total') }}" @endif><a class="osort" href="{{ $vtSortUrl('total') }}">Total @if($vtSortMark('total'))<x-ui.icon :name="$dir === 'asc' ? 'arrow-up' : 'arrow-down'" />@endif</a></th>
                <th class="fq-col-pay" @if($vtSortMark('payment_method')) aria-sort="{{ $vtSortMark('payment_method') }}" @endif><a class="osort" href="{{ $vtSortUrl('payment_method') }}">Payment @if($vtSortMark('payment_method'))<x-ui.icon :name="$dir === 'asc' ? 'arrow-up' : 'arrow-down'" />@endif</a></th>
                <th class="fq-col-courier" @if($vtSortMark('tracking_number')) aria-sort="{{ $vtSortMark('tracking_number') }}" @endif><a class="osort" href="{{ $vtSortUrl('tracking_number') }}">Courier @if($vtSortMark('tracking_number'))<x-ui.icon :name="$dir === 'asc' ? 'arrow-up' : 'arrow-down'" />@endif</a></th>
                <th class="fq-col-status" @if($vtSortMark('status')) aria-sort="{{ $vtSortMark('status') }}" @endif><a class="osort" href="{{ $vtSortUrl('status') }}">Status @if($vtSortMark('status'))<x-ui.icon :name="$dir === 'asc' ? 'arrow-up' : 'arrow-down'" />@endif</a></th>
                <th class="fq-col-act"><span class="sr-only">Actions</span></th>
            </tr>
        </x-slot:head>
        @foreach($orders as $o)
            @php
                $vtStatusRaw = (string) ($o->status ?? '');
                $vtNumber = (string) ($o->ventacart_order_number ?: $o->ventacart_order_id);
                $vtCustomer = trim((string) ($o->customer_name ?? ''));
                $vtTracking = trim((string) ($o->tracking_number ?? ''));
                $vtPayment = trim((string) ($o->payment_method ?? ''));
                $vtCreated = $o->order_created_at ? $o->order_created_at->format('Y-m-d H:i') : null;

                $vtItems = $o->products ? $o->products->all() : [];
                $vtItemCount = count($vtItems);

                $vtTone = \App\Support\ChannelStatusTone::toneFor('ventacart.orders', $vtStatusRaw);

                $vtStep = \Extensions\VentaCart\Services\VentaCart\VentaCartStatusPlacements::stepFor((int) $storeId, $vtStatusRaw);
                $vtIsToPack = $vtStep === 'to_pack';
                $vtIsToHandover = $vtStep === 'to_handover';
                $vtBooked = $o->isBooked();
                $vtCourierNo = trim((string) ($o->courier_tracking_number ?? ''));
                $vtIsManual = $o->isManualShipment();
                $vtCourierName = $vtIsManual && trim((string) $o->courier_name) !== ''
                    ? trim((string) $o->courier_name)
                    : \Extensions\VentaCart\Services\VentaCart\VentaCartCouriers::name((string) ($o->courier_provider ?? ''));

                $vtLines = array_map(function ($it) use ($vtImages) {
                    $img = trim((string) ($vtImages[trim((string) ($it->sku ?? ''))] ?? ''));
                    return [
                        'name' => (string) ($it->name ?? ''),
                        'sku' => (string) ($it->sku ?? ''),
                        'variation' => (string) ($it->variation_label ?? ''),
                        'quantity' => max(1, (int) ($it->quantity ?? 1)),
                        'image' => $img !== '' ? \App\Services\Media\ImageCache::url($img) : '',
                        'price' => (float) ($it->price ?? 0) > 0 ? (float) $it->price : null,
                    ];
                }, $vtItems);

                $vtAddr = is_array($o->shipping_address) ? $o->shipping_address : [];
                $vtParcel = \App\Support\Fulfillment\PackedParcel::fromItems(
                    array_map(fn ($l) => array_diff_key($l, ['price' => true]), $vtLines),
                    $vtBooked ? $vtCourierName : null,
                    trim((string) ($vtAddr['city'] ?? '')) ?: null
                );
            @endphp
            @php $fqSpan = max(1, count($vtLines)); @endphp
            <tbody class="tgroup" data-order="{{ $o->id }}">
                <x-fulfillment.order-head :cols="8" :number="$vtNumber" :href="$vtNumber !== '' && $o->sales_order_id && $canOpenSalesOrders ? route('orders.show', $o->sales_order_id) : null" :customer="$vtCustomer" :count="count($vtLines)" :sales="$o->sales_order_id" :sales-href="$o->sales_order_id && $canOpenSalesOrders ? route('orders.show', $o->sales_order_id) : null" :date="$vtCreated" :note="$o->sales_order_id">
                    @if($canManageVentaOrders)
                        <x-slot:check><label class="checkcell"><x-ui.checkbox bare :label="'Select order ' . $vtNumber" name="ids[]" :value="$o->id" form="ventacart-bulk-form" data-row-check /></label></x-slot:check>
                    @endif
                </x-fulfillment.order-head>
                <x-fulfillment.lines :items="$vtLines" :order="$o->sales_order_id">
                    <td class="num fq-col-total tgroup__span" rowspan="{{ $fqSpan }}" data-label="Total">
                        <span class="mono">{{ \App\Support\Money::base((float) $o->total) }}</span>
                    </td>
                    <td class="fq-col-pay tgroup__span" rowspan="{{ $fqSpan }}" data-label="Payment">
                        @if($vtPayment !== '')
                            {{ $vtPayment }}
                        @else
                            <span class="rowsub">Not recorded</span>
                        @endif
                    </td>
                    <td class="fq-col-courier tgroup__span" rowspan="{{ $fqSpan }}" data-label="Courier">
                        @if($vtCourierNo !== '')
                            <span class="fq-courier">{{ $vtCourierName }}</span>
                            <span class="rowsub mono">{{ $vtCourierNo }}</span>
                        @elseif($vtTracking !== '')
                            <span class="rowsub mono">{{ $vtTracking }}</span>
                        @else
                            <span class="rowsub">None</span>
                        @endif
                    </td>
                    <td class="fq-col-status tgroup__span" rowspan="{{ $fqSpan }}" data-label="Status">
                        <x-ui.badge :state="$fqStates[$vtTone] ?? 'neutral'">{{ $vtStatusLabel($vtStatusRaw) }}</x-ui.badge>
                    </td>
                    <td class="fq-col-act tgroup__span" rowspan="{{ $fqSpan }}" data-label="">
                        @php
                            $vtShowWaybill = $canManageVentaOrders ? (($vtIsToHandover || $vtBooked) && !$vtIsManual) : $vtBooked;
                            $vtHasMenu = $canManageVentaOrders || $vtShowWaybill || ($o->sales_order_id && $canOpenSalesOrders);
                        @endphp
                        <div class="fq-acts">
                            @if($canManageVentaOrders && $vtIsToPack)
                                <button type="button" class="btnVentaBook btn btn--secondary btn--row"
                                        data-pc-channel="ventacart" data-pc-order="{{ $o->id }}"
                                        data-order-id="{{ $o->id }}"
                                        data-order-no="{{ $vtNumber }}"
                                        data-serviceability-url="{{ route('ext.ventacart.orders.serviceability', [$storeId, $o->id]) }}"
                                        data-slots-url="{{ route('ext.ventacart.orders.pickup_slots', [$storeId, $o->id]) }}"
                                        data-estimate-url="{{ route('ext.ventacart.orders.estimate', [$storeId, $o->id]) }}"
                                        data-book-url="{{ route('ext.ventacart.orders.book', [$storeId, $o->id]) }}"
                                        data-couriers-url="{{ route('ext.ventacart.orders.shipping_couriers', $storeId) }}"
                                        data-addresses-url="{{ route('ext.ventacart.orders.pickup_addresses', $storeId) }}"
                                        data-book-manual-url="{{ route('ext.ventacart.orders.book_manual', [$storeId, $o->id]) }}">Book courier</button>
                                <template data-parcel-for="{{ $o->id }}"><x-fulfillment.parcel :parcel="$vtParcel + ['sales_order_id' => $o->sales_order_id]" /></template>
                            @elseif($vtShowWaybill)
                                <x-ui.button size="row" :href="route('ext.ventacart.orders.awb', [$storeId, $o->id])" target="_blank" rel="noopener">Print waybill</x-ui.button>
                            @endif
                            @if($vtHasMenu)
                            <x-ui.row-menu :label="'Order ' . $vtNumber . ' actions'" :id="'vt-menu-' . $o->id">
                                @if($o->sales_order_id && $canOpenSalesOrders)
                                    <x-ui.menu-item icon="receipt" :href="route('orders.show', $o->sales_order_id)">Sales order {{ $o->sales_order_id }}</x-ui.menu-item>
                                @endif
                                @if($vtShowWaybill)
                                    <x-ui.menu-item icon="file" :href="route('ext.ventacart.orders.awb', [$storeId, $o->id])" target="_blank" rel="noopener">Print waybill</x-ui.menu-item>
                                @endif
                                @if($canManageVentaOrders)
                                    @if(($vtIsToHandover || $vtBooked) && !$vtIsManual)
                                        <x-ui.menu-item icon="truck" class="btnVentaTracking" data-url="{{ route('ext.ventacart.orders.tracking', [$storeId, $o->id]) }}">Tracking</x-ui.menu-item>
                                    @endif
                                    <form method="POST" action="{{ route('fulfillment.print.packing', ['channel' => 'ventacart']) }}" target="_blank">
                                        @csrf
                                        <input type="hidden" name="ids[]" value="{{ $o->id }}">
                                        <x-ui.menu-item icon="file" type="submit">Packing list</x-ui.menu-item>
                                    </form>
                                    @if($vtIsToHandover && $vtIsManual)
                                        <hr class="menu__sep">
                                        <form method="POST" action="{{ route('ext.ventacart.orders.clear_manual', [$storeId, $o->id]) }}" data-busy="Clearing the shipment">
                                            @csrf
                                            <x-ui.menu-item icon="x" type="submit" danger
                                                :data-confirm="'Clear the shipment recorded for order ' . $vtNumber . '?'"
                                                data-confirm-text="The courier and tracking number are removed and the order goes back to To Pack."
                                                data-confirm-label="Clear shipment">Clear shipment</x-ui.menu-item>
                                        </form>
                                    @elseif($vtIsToHandover)
                                        <hr class="menu__sep">
                                        <form method="POST" action="{{ route('ext.ventacart.orders.cancel_booking', [$storeId, $o->id]) }}" data-busy="Canceling the booking">
                                            @csrf
                                            <x-ui.menu-item icon="x" type="submit" danger
                                                :data-confirm="'Cancel the courier booking for order ' . $vtNumber . '?'"
                                                data-confirm-text="The courier is told not to collect it and the order goes back to To Pack."
                                                data-confirm-label="Cancel booking">Cancel booking</x-ui.menu-item>
                                        </form>
                                    @else
                                        <hr class="menu__sep">
                                    @endif
                                    <form method="POST" action="{{ route('ext.ventacart.orders.destroy', [$storeId, $o->id]) }}">
                                        @csrf
                                        @method('DELETE')
                                        <x-ui.menu-item icon="trash" type="submit" danger
                                            :data-confirm="'Delete order ' . $vtNumber . ' from this store?'"
                                            data-confirm-text="The sales order it created is not affected."
                                            data-confirm-label="Delete">Delete</x-ui.menu-item>
                                    </form>
                                @endif
                            </x-ui.row-menu>
                            @endif
                        </div>
                    </td>
                </x-fulfillment.lines>
            </tbody>
        @endforeach
    </x-ui.table>
    <x-ui.pager :paginator="$orders" :default="10" :choices="[20, 50, 100]" />
@endif

@if($canManageVentaOrders)
    <x-ui.modal id="ventacart-sync" title="Sync orders">
        <form method="POST" action="{{ route('ext.ventacart.orders.fetch', $storeId) }}" id="formFetchVentaOrders" class="fq-sync" data-busy="Fetching orders">
            @csrf
            <div class="fq-sync__dates">
                <x-ui.input type="date" name="date_from" id="vtDateFrom" label="Pull orders from" mono
                    :value="request('date_from', now()->subDays(15)->format('Y-m-d'))" />
                <x-ui.input type="date" name="date_to" id="vtDateTo" label="Pull orders to" mono
                    :value="request('date_to', now()->format('Y-m-d'))" />
            </div>
            <p class="note fq-sync__note">Fetching pulls the orders this store created between those two dates.</p>
        </form>
        <x-slot:foot>
            <x-ui.button variant="primary" type="submit" form="formFetchVentaOrders" id="btnFetchVentaOrders" data-close
                data-confirm="Fetch orders from this VentaCart store for the chosen dates?"
                data-confirm-text="Any order that has not been seen before will adjust stock."
                data-confirm-label="Fetch orders">Fetch orders</x-ui.button>
        </x-slot:foot>
    </x-ui.modal>
@endif
</div>

@if($canManageVentaOrders)
    <div class="fq-overlays">
        <x-channel.order-fetch channel="ventacart" :store-id="(int) $storeId" form-id="formFetchVentaOrders" channel-label="VentaCart"
            :begin-url="route('ext.ventacart.orders.fetch_run_begin', ['store' => $storeId])" :step-url="route('ext.ventacart.orders.fetch_run_step', ['store' => $storeId, 'run' => 0])" :stop-url="route('ext.ventacart.orders.fetch_run_stop', ['store' => $storeId, 'run' => 0])" :state-url="route('ext.ventacart.orders.fetch_run_state', ['store' => $storeId, 'run' => 0])" />
    </div>
@endif
@include('ext-ventacart::orders._modals')

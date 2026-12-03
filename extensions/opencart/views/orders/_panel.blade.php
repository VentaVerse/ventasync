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

    $canManageOcOrders = $canManageOcOrders
        ?? (auth()->user()?->hasPermission('manage_sales/order') ?? false);

    $canOpenOcOrders = $canOpenOcOrders ?? ($canManageOcOrders
        || (auth()->user()?->hasPermission('view_sales/order') ?? false));

    $openCartQ = (string) ($filters['q'] ?? '');
    $openCartStatusId = (int) ($filters['status'] ?? 0);
    $openCartHasFilters = $openCartQ !== '' || $openCartStatusId > 0;

    $openCartSortUrl = fn (string $col) => $panelSelfUrl(
        ['sort' => $col, 'dir' => ($sort === $col && $dir === 'asc') ? 'desc' : 'asc'],
        ['page']
    );
    $productImages = $productImages ?? [];
    $lazadaImages = $lazadaImages ?? [];
    $openCartSortMark = $sort === 'total' ? ($dir === 'asc' ? 'ascending' : 'descending') : null;
    $fqTone = ['success' => 'good', 'warning' => 'warn', 'info' => 'info', 'danger' => 'bad', 'neutral' => 'neutral'];
@endphp
<div class="bl-kit fq-queue">
<div class="ltools fq-tools">
    <form class="ltools__search ltools__search--wide" method="GET" action="{{ $panelBaseUrl }}" role="search" aria-label="OpenCart orders" id="orders-filter">
        @foreach($panelHiddenParams as $panelHiddenKey => $panelHiddenValue)
            <input type="hidden" name="{{ $panelHiddenKey }}" value="{{ $panelHiddenValue }}">
        @endforeach
        <input type="hidden" name="sort" value="{{ $sort }}">
        <input type="hidden" name="dir" value="{{ $dir }}">
        <label class="lsearch">
            <span class="sr-only">Search orders</span>
            <x-ui.icon name="search" />
            <input class="input" type="search" name="q" value="{{ $openCartQ }}" placeholder="Order no, customer, product or tracking" maxlength="200">
        </label>
        <label class="lfilter">
            <span class="sr-only">Filter by status</span>
            <select class="select" name="status">
                <option value="0">All statuses</option>
                @foreach($statuses as $openCartS)
                    <option value="{{ $openCartS->order_status_id }}" @selected($openCartStatusId === (int) $openCartS->order_status_id)>{{ $openCartS->name }}</option>
                @endforeach
            </select>
        </label>
        <x-ui.button type="submit">Search</x-ui.button>
    </form>
    @if($openCartHasFilters)
        <x-ui.button variant="ghost" class="ltools__clear" :href="$panelUrl()">Clear search</x-ui.button>
    @endif
</div>

@if($orders->count() === 0)
    @php
        $openCartEmptyDesc = $openCartHasFilters
            ? 'Nothing matches those filters. Clear them to see the full list.'
            : 'Nothing has synced from this storefront yet. Orders appear here as soon as the OpenCart sync brings them in.';

        $emptyFiltered = (isset($active_tab) && strtoupper((string) $active_tab) !== 'ALL')
            || collect(request()->except(array_merge(array_keys($panelHiddenParams ?? []), ['page'])))
            ->filter(fn ($v, $k) => $v !== null && $v !== '' && !($k === 'tab' && $v === 'ALL'))
            ->isNotEmpty();
    @endphp
    <section class="sheet" aria-label="OpenCart orders">
        <x-ui.empty :icon="$openCartHasFilters ? 'search' : 'inbox'" title="No orders here" :line="$openCartEmptyDesc">
            @if($emptyFiltered)
                <x-ui.button :href="isset($active_tab) ? $panelUrl(['tab' => 'ALL']) : $panelUrl()">Show all orders</x-ui.button>
            @endif
        </x-ui.empty>
    </section>
@else
    @php \App\Support\Fulfillment\BuyerNotes::prime(collect($orders)->pluck('order_id')); @endphp
    <x-ui.table caption="OpenCart orders" phone="cards" class="fq-table">
        <x-slot:head>
            <tr>
                <th class="fq-col-order">Order</th>
                <th class="fq-col-items">Items</th>
                <th class="num fq-col-total" @if($openCartSortMark) aria-sort="{{ $openCartSortMark }}" @endif><a class="osort" href="{{ $openCartSortUrl('total') }}">Total @if($sort === 'total')<x-ui.icon :name="$dir === 'asc' ? 'arrow-up' : 'arrow-down'" />@endif</a></th>
                <th class="fq-col-courier">Courier</th>
                <th class="fq-col-status">Status</th>
                <th class="fq-col-act"><span class="sr-only">Actions</span></th>
            </tr>
        </x-slot:head>
        @foreach($orders as $o)
            @php
                $openCartCustomer = trim($o->firstname . ' ' . $o->lastname);
                $openCartExternal = trim((string) ($o->channel_order_id ?? ''));

                $openCartItems = $o->products ? $o->products->all() : [];
                $openCartItemCount = count($openCartItems);
                $openCartLines = array_map(function ($openCartItem) use ($productImages, $lazadaImages) {
                    $openCartPath = trim((string) ($productImages[$openCartItem->order_product_id] ?? ''));
                    $openCartImgSrc = $openCartPath !== ''
                        ? \App\Services\Media\ImageCache::url($openCartPath)
                        : trim((string) ($lazadaImages[$openCartItem->order_product_id] ?? ''));

                    return [
                        'name' => (string) ($openCartItem->name ?? ''),
                        'sku' => (string) ($openCartItem->sku ?? ''),
                        'quantity' => (int) ($openCartItem->quantity ?? 1),
                        'image' => $openCartImgSrc,
                        'price' => (float) $openCartItem->price > 0 ? (float) $openCartItem->price : null,
                    ];
                }, $openCartItems);

                $openCartStatusName = $o->status->name ?? '';
                $openCartTone = \App\Support\OrderStatusTone::for($openCartStatusName);
            @endphp
            <tr data-order="{{ $o->order_id }}">
                <td class="fq-col-order is-wide" data-label="Order">
                    @if($canOpenOcOrders)
                        <a class="rowlink mono" href="{{ route('orders.show', $o->order_id) }}">{{ $openCartExternal !== '' ? $openCartExternal : '#' . $o->order_id }}</a>
                    @else
                        <span class="mono fq-order__no">{{ $openCartExternal !== '' ? $openCartExternal : '#' . $o->order_id }}</span>
                    @endif
                    <span class="rowsub fq-who">{{ $openCartCustomer !== '' ? $openCartCustomer : 'Customer not recorded' }}</span>
                    <span class="rowsub mono">{{ \Illuminate\Support\Carbon::parse($o->date_added)->format('Y-m-d H:i') }}</span>
                    <span class="rowsub">Sales order {{ $o->order_id }}</span>
                    <x-fulfillment.buyer-note :order="$o->order_id" />
                </td>
                <td class="fq-col-items is-wide" data-label="Items">
                    <x-fulfillment.lines :items="$openCartLines" :order="$o->order_id" />
                </td>
                <td class="num fq-col-total" data-label="Total">
                    <span class="mono"><x-money :php="(float) $o->total" :foreign="$o->foreign_total" :foreign-code="$o->currency_code" /></span>
                    @if(trim((string) ($o->payment_method ?? '')) !== '')<span class="rowsub">{{ $o->payment_method }}</span>@endif
                </td>
                <td class="fq-col-courier" data-label="Courier">
                    @if(trim((string) ($o->shipping_method ?? '')) !== '' || trim((string) ($o->tracking_number ?? '')) !== '')
                        @if(trim((string) ($o->shipping_method ?? '')) !== '')<span class="fq-courier">{{ $o->shipping_method }}</span>@endif
                        @if(trim((string) ($o->tracking_number ?? '')) !== '')<span class="rowsub mono">{{ $o->tracking_number }}</span>@endif
                    @else
                        <span class="rowsub">None</span>
                    @endif
                </td>
                <td class="fq-col-status" data-label="Status">
                    @if($openCartStatusName !== '')
                        <x-ui.badge :state="$fqTone[$openCartTone] ?? 'neutral'">{{ $openCartStatusName }}</x-ui.badge>
                    @else
                        <span class="rowsub">No status</span>
                    @endif
                </td>
                <td class="fq-col-act" data-label="">
                    @if($canManageOcOrders || $canOpenOcOrders)
                        <div class="fq-acts">
                        <x-ui.row-menu :label="'Actions for order ' . $o->order_id" :id="'oc-menu-' . $o->order_id">
                            @if($canOpenOcOrders)
                                <x-ui.menu-item icon="eye" :href="route('orders.show', $o->order_id)">View order</x-ui.menu-item>
                            @endif
                            @if($canManageOcOrders)
                                <x-ui.menu-item icon="pencil" :href="route('orders.edit', $o->order_id)">Edit</x-ui.menu-item>
                                <hr class="menu__sep">
                                <form id="oc-del-{{ $o->order_id }}" method="POST" action="{{ route('orders.destroy', $o->order_id) }}">
                                    @csrf
                                    @method('DELETE')
                                    <x-ui.menu-item icon="trash" type="submit" danger
                                        data-confirm="Delete order {{ $o->order_id }}? This cannot be undone."
                                        data-confirm-label="Delete">Delete</x-ui.menu-item>
                                </form>
                            @endif
                        </x-ui.row-menu>
                        </div>
                    @endif
                </td>
            </tr>
        @endforeach
    </x-ui.table>
    <x-ui.pager :paginator="$orders" />
@endif
</div>

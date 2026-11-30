@extends('layouts.channel')
@section('breadcrumb', 'Products')
@section('title', $setting->store_name . ' Products')

@section('content')
@php
    $canManage = auth()->user()?->hasPermission('manage_opencart/listing') ?? false;
    $canEditCatalog = auth()->user()?->hasPermission('manage_catalog/product') ?? false;
    $storeName = $setting->store_name;
    $q = $filters->q;
    $catalogStatus = $filters->catalogStatus;
    $hasFilters = $q !== '' || $catalogStatus !== 'all' || $filters->railActive();
    $toggleDir = fn (string $col) => $sort !== $col ? 'asc' : ($dir === 'asc' ? 'desc' : 'asc');
    $sortUrl = function (string $col) use ($toggleDir) {
        $qp = request()->query();
        $qp['sort'] = $col;
        $qp['dir'] = $toggleDir($col);
        unset($qp['page']);

        return url()->current() . '?' . http_build_query($qp);
    };
    $indexUrl = fn (array $params = []) => route('ext.opencart.listings.index', array_merge(['store' => $setting->id], $params));
    $live = $setting->enabled && $setting->isConnected();
@endphp
<div class="cc-page" id="opencart-listings-page" data-store-name="{{ $storeName }}"
     x-data="{
        selected: [],
        ids: {{ \Illuminate\Support\Js::from($products->pluck('product_id')->map(fn ($v) => (string) $v)->values()) }}
     }">
<div class="x-list-head">
    <div>
        <h1 class="x-page-title">Products</h1>
        <p class="x-page-sub">
            @if($hasFilters)
                {{ number_format($products->total()) }} {{ $products->total() === 1 ? 'product matches' : 'products match' }}@if($statusMenu['label'] ?? null): {{ $statusMenu['label'] }}@endif
            @else
                {{ number_format($products->total()) }} {{ $products->total() === 1 ? 'product' : 'products' }} on this store &middot; {{ number_format((int) $onChannel) }} on {{ $storeName }}
            @endif
        </p>
    </div>
    @if($canManage)
        <div class="cc-head-actions">
            <x-blotter.button type="button" variant="primary" data-add-panel-open>
                <x-blotter.icon name="plus" size="14" /> Add products
            </x-blotter.button>
        </div>
    @endif
</div>

@if(($liveTabError ?? null) !== null)
    <div class="fm-note fm-note--warn" role="status">
        <div class="fm-note__body">@include('partials.channel-answer', ['channel' => $storeName, 'raw' => $liveTabError, 'settingsRoute' => null])</div>
    </div>
@endif

<div class="lsm-layout">
@include('partials.listing-status-menu', ['menu' => $statusMenu])
<div class="lsm-layout__main">

<form method="GET" action="{{ $indexUrl() }}" class="x-filters">
    @include('partials.listing-filter-hidden', ['menu' => $statusMenu])
    <x-blotter.input type="search" name="q" class="x-filters__search" value="{{ $q }}" placeholder="Name or SKU" aria-label="Search listings" />
    <div class="x-select-wrap x-filters__select x-filters__select--narrow">
        <select name="catalog_status" class="x-input" data-autosubmit aria-label="Filter by Master Catalog status">
            <option value="all" @selected($catalogStatus === 'all')>Any Master Catalog status</option>
            <option value="enabled" @selected($catalogStatus === 'enabled')>Enabled</option>
            <option value="disabled" @selected($catalogStatus === 'disabled')>Disabled</option>
        </select>
        <x-blotter.icon name="chevron-down" size="14" class="x-select-wrap__chevron" />
    </div>
    @if(!empty($orderVariations))
        @include('partials.listing-sort', ['options' => $orderVariations, 'chosen' => $order])
    @endif

    <x-blotter.button type="submit" variant="secondary">Search</x-blotter.button>
    @if($hasFilters)
        <a class="x-filters__reset" href="{{ $indexUrl() }}">Clear</a>
    @endif
</form>

@if($canManage)
@php
    $bulk = [
        'edit' => ['action' => route('ext.opencart.listings.bulk_edit', ['store' => $setting->id]), 'matching' => $products->total(),
            'selection' => $filters->selection()],
        'push' => ['action' => route('ext.opencart.listings.bulk_push', ['store' => $setting->id]), 'label' => 'Send to ' . $storeName,
            'confirm' => "Send the selected products to {$storeName}? Each goes up on its own settings, and anything not ready is named rather than sent."],
        'stock' => ['action' => route('ext.opencart.listings.bulk_push_stock', ['store' => $setting->id]), 'confirm' => "Send the stock of the selected products to {$storeName}?"],
        'price' => ['action' => route('ext.opencart.listings.bulk_push_prices', ['store' => $setting->id]), 'confirm' => "Send the price of the selected products to {$storeName}?"],
        'remove' => ['action' => route('ext.opencart.products.bulk_remove_from_store', ['store' => $setting->id]), 'label' => 'Remove from this channel', 'confirm' => "Remove the selected products from this channel? They leave this list and stop syncing. Anything already on {$storeName} stays up until you delete it there."],
    ];
    if (! $live) {
        $bulk = ['edit' => $bulk['edit'], 'remove' => $bulk['remove']];
    }
@endphp
@include('partials.channel-bulk-bar', ['bulk' => $bulk])
@endif

@if($products->count() === 0)
    <x-blotter.empty title="{{ $hasFilters ? 'Nothing matches those filters' : 'Nothing on this store yet' }}">
        <x-slot:action>
            @if($hasFilters)
                <x-blotter.button :href="$indexUrl()">Clear filters</x-blotter.button>
            @elseif($canManage)
                <x-blotter.button variant="primary" type="button" data-add-panel-open>Add products</x-blotter.button>
            @endif
        </x-slot:action>
    </x-blotter.empty>
@else
@php $colCount = 8 + ($canManage ? 1 : 0); @endphp
<x-blotter.table id="opencart-listings-table">
    <x-slot:head>
        <tr>
            @if($canManage)
            <th scope="col" class="cc-col-check">
                <label class="cc-check-hit"><input type="checkbox" class="cc-check"
                       :checked="ids.length > 0 && selected.length === ids.length"
                       x-effect="$el.indeterminate = selected.length > 0 && selected.length < ids.length"
                       @change="selected = $event.target.checked ? ids.slice() : []"
                       aria-label="Select every product on this page"></label>
            </th>
            @endif
            <th scope="col" class="cc-col-id" @if($sort === 'id') aria-sort="{{ $dir === 'asc' ? 'ascending' : 'descending' }}" @endif><a class="x-th-sort" href="{{ $sortUrl('id') }}">ID @if($sort === 'id')<x-blotter.icon name="{{ $dir === 'asc' ? 'chevron-up' : 'chevron-down' }}" size="12" />@endif</a></th>
            <th scope="col" @if($sort === 'product') aria-sort="{{ $dir === 'asc' ? 'ascending' : 'descending' }}" @endif><a class="x-th-sort" href="{{ $sortUrl('product') }}">Product @if($sort === 'product')<x-blotter.icon name="{{ $dir === 'asc' ? 'chevron-up' : 'chevron-down' }}" size="12" />@endif</a></th>
            <th scope="col" class="cc-col-qty x-td-num" @if($sort === 'quantity') aria-sort="{{ $dir === 'asc' ? 'ascending' : 'descending' }}" @endif><a class="x-th-sort x-th-sort--num" href="{{ $sortUrl('quantity') }}">Stock @if($sort === 'quantity')<x-blotter.icon name="{{ $dir === 'asc' ? 'chevron-up' : 'chevron-down' }}" size="12" />@endif</a></th>
            <th scope="col" class="cc-col-price x-td-num" @if($sort === 'price') aria-sort="{{ $dir === 'asc' ? 'ascending' : 'descending' }}" @endif><a class="x-th-sort x-th-sort--num" href="{{ $sortUrl('price') }}">Price @if($sort === 'price')<x-blotter.icon name="{{ $dir === 'asc' ? 'chevron-up' : 'chevron-down' }}" size="12" />@endif</a></th>
            <th scope="col" class="cc-col-markup">Markup</th>
            <th scope="col" class="cc-col-chanid">OpenCart ID</th>
            <th scope="col" class="cc-col-sync">Listing</th>
            <th scope="col" class="x-td-actions"><span class="x-sr">Actions</span></th>
        </tr>
    </x-slot:head>
    @php
        $marks = new \App\Channels\Listings\ListingMarks(
            'opencart', (int) $setting->id,
            $products->pluck('product_id')->map(fn ($v) => (int) $v)->all(),
            'ch_opencart_listings', 'store_id'
        );
    @endphp

    @foreach($products as $p)
        @php
            $pid = (int) $p->product_id;
            $link = $linksByProductId->get($pid);
            $listing = $listingsByProductId->get($pid);
            $listed = (bool) ($link?->opencart_product_id);
            $state = $listingStates[$pid] ?? null;
            $optRows = $variationRowsByProductId->get($pid);
            $img = trim((string) ($p->image ?? ''));
            $thumbSrc = $marks->thumb($pid, $img) ?? '';
            $listingUrl = route('ext.opencart.listings.edit', ['store' => $setting->id, 'productId' => $pid, 'back' => request()->getRequestUri()]);
        @endphp
        @include('partials.channel-error-row', ['error' => $rowErrors[$pid] ?? null, 'cols' => $colCount])
        @include('partials.channel-ready-row', ['state' => $state, 'cols' => $colCount, 'productId' => $pid])
        <tr>
            @if($canManage)
            <td class="cc-col-check">
                <label class="cc-check-hit"><input type="checkbox" class="cc-check" data-row-check value="{{ (string) $pid }}" x-model="selected" aria-label="Select product {{ $pid }}"
                       data-live="{{ $listed ? 'LISTED' : 'NOT_LISTED' }}"></label>
            </td>
            @endif
            <td class="cc-col-id" data-label="ID"><span class="x-num">{{ $pid }}</span></td>
            <td data-label="Product">
                <div class="co-item">
                    <div class="cc-thumb">
                        <span class="co-item__none">No image</span>
                        @if($thumbSrc)<img src="{{ $thumbSrc }}" alt="" loading="lazy" decoding="async" data-thumb>@endif
                    </div>
                    <div class="co-item__body">
                        <a class="x-row-link co-item__name" href="{{ $listingUrl }}">{{ ($rowTitles[$pid] ?? $p->name) ?: 'Unnamed product' }}</a>
                        <div class="co-item__meta">
                            <span class="co-item__sku">{{ $p->sku ?: 'No SKU' }}</span>
                            @if($p->brand_name)<span>{{ $p->brand_name }}</span>@endif
                        </div>
                    </div>
                </div>
            </td>
            <td class="cc-col-qty x-td-num" data-label="Stock"><span class="x-num">{{ (int) $p->quantity }}</span></td>
            <td class="cc-col-price x-td-num" data-label="Price"><x-money :php="(float) $p->price" /></td>

            @include('partials.listing-markup-cell', ['listing' => $listing])
            <td class="cc-col-chanid" data-label="OpenCart ID">
                @if($listed)
                    <span class="x-num">{{ $link->opencart_product_id }}</span>
                @else
                    <span class="x-cell-muted">Not listed</span>
                @endif
            </td>
            <td class="cc-col-sync" data-label="Listing">
                @if($state)
                    @include('partials.channel-listing-state', ['state' => $state, 'listingUrl' => $listingUrl, 'canCompare' => $canManage])
                @else
                    <x-blotter.badge tone="neutral">Not listed</x-blotter.badge>
                @endif
            </td>
            <td class="x-td-actions">
                @if($canManage || $canEditCatalog)
                @php
                    $args = ['store' => $setting->id, 'productId' => $pid];
                    $menu = [
                        'label' => "Product {$pid} actions",
                        'store' => $storeName,
                        'edit' => $listingUrl,
                        'catalog' => $canEditCatalog ? route('products.edit', $pid) : null,
                    ];
                    if ($canManage && $live) {
                        if (! $listed) {
                            $menu['push'] = ['action' => route('ext.opencart.listings.push', $args), 'label' => 'Send to ' . $storeName, 'confirm' => "Send this product to {$storeName}? It is created there with the listing's content and price rule.", 'verb' => 'Send', 'tone' => 'primary'];
                        } else {
                            $menu['update'] = ['action' => route('ext.opencart.listings.push', $args), 'label' => 'Send to ' . $storeName, 'confirm' => "Send this listing's content and price rule to the {$storeName} product? Name, description, price, stock, images and variations are updated in place.", 'verb' => 'Send', 'tone' => 'primary'];
                            $menu['stock'] = ['action' => route('ext.opencart.listings.push_stock', $args), 'label' => 'Sync stock'];
                            $menu['price'] = ['action' => route('ext.opencart.listings.push_price', $args), 'label' => 'Sync price'];
                        }
                    }
                    if ($canManage) {
                        $menu['remove'] = ['action' => route('ext.opencart.products.remove_from_store', $args), 'label' => 'Remove from this channel', 'verb' => 'Remove', 'confirm' => "Remove this product from this channel? It leaves this list and stops syncing. Anything already on {$storeName} stays up until you delete it there."];
                    }
                @endphp
                @include('partials.channel-row-menu', ['menu' => $menu])
                @endif
            </td>
        </tr>
        @if($optRows && count($optRows) > 0)
            @include('partials.channel-variation-rows', ['rows' => $optRows, 'check' => $canManage, 'trail' => ['cc-col-markup', 'cc-col-chanid', 'cc-col-sync', 'x-td-actions']])
        @endif
    @endforeach
</x-blotter.table>
<x-blotter.pager :paginator="$products" />
@endif

</div>
</div>

@if($canManage)
    <x-channel.add-panel id="opencart-add-panel" :panel="$addPanel" />
@endif
</div>
@endsection

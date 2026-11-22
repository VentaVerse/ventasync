@extends('layouts.channel')
@section('breadcrumb', 'Products')
@section('title', $setting->store_name . ' Products')

@section('content')
@php
    $canManage = auth()->user()?->hasPermission('manage_magento/listing') ?? false;
    $canEditCatalog = auth()->user()?->hasPermission('manage_catalog/product') ?? false;
    $storeName = $setting->store_name;
    $hasFilters = $q !== '' || $groupFilter !== 'all' || $catalogStatus !== 'all' || $syncStatus !== \App\Channels\Listings\StatusMenu::DEFAULT
        || $storeTab !== 'all' || ($failedFlag ?? false) || ($changeFlag ?? false);
    $nothingLive = ! $hasFilters && $products->count() === 0 && $syncStatus === \App\Channels\Listings\StatusMenu::DEFAULT && ($statusMenu['everything']['count'] ?? 0) > 0
        ? collect($statusMenu['stand'] ?? [])->firstWhere('key', 'not_uploaded')
        : null;
    $toggleDir = fn (string $col) => $sort !== $col ? 'asc' : ($dir === 'asc' ? 'desc' : 'asc');
    $sortUrl = function (string $col) use ($toggleDir) {
        $qp = request()->query();
        $qp['sort'] = $col;
        $qp['dir'] = $toggleDir($col);
        unset($qp['page']);

        return url()->current() . '?' . http_build_query($qp);
    };
    $indexUrl = fn (array $params = []) => route('ext.magento.listings.index', array_merge(['store' => $setting->id], $params));
    $live = $setting->enabled && $setting->isConnected();
@endphp
<div class="cc-page" id="magento-listings-page" data-magento-listings data-store-name="{{ $storeName }}"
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
                {{ number_format($products->total()) }} {{ $products->total() === 1 ? 'product' : 'products' }} on {{ $storeName }}
            @endif
        </p>
    </div>
    @if($canManage)
        <div class="cc-head-actions">
            <x-ui.button :href="route('ext.magento.listing-templates.index', ['store' => $setting->id])">Listing templates</x-ui.button>
            @if($live)
            <form method="POST" action="{{ route('ext.magento.listings.check', ['store' => $setting->id]) }}"
                  data-confirm="Check every linked product against {{ $storeName }}? Nothing is sent or changed on {{ $storeName }}; VentaSync updates its own records to match what it finds, 200 products at a time." data-confirm-tone="primary" data-confirm-verb="Check">
                @csrf
                <x-ui.button type="submit" variant="secondary">Check against {{ $storeName }}</x-ui.button>
            </form>
            @endif
            <x-ui.button type="button" variant="primary" data-add-panel-open>
                <x-ui.icon name="plus" size="14" /> Add products
            </x-ui.button>
        </div>
    @endif
</div>

@include('partials.channel-state-filter', [
    'bucket' => $troubleFilter ?? null,
    'count' => $products->total(),
    'clear' => route('ext.magento.listings.index', array_merge(['store' => $setting->id], request()->except(['state', 'page']))),
])

@if(($liveTabError ?? null) !== null)
    <div class="fm-note fm-note--warn" role="status">
        <div class="fm-note__body">@include('partials.channel-answer', ['channel' => $storeName, 'raw' => $liveTabError, 'settingsRoute' => null])</div>
    </div>
@endif

@php $tabQuery = request()->except('page', 'store_tab'); @endphp
<div class="x-segment-bar">
    <div class="x-segment-groups">
        <div class="x-segment-group">
            <span class="x-segment-group__k">This store</span>
            <nav class="x-segment" aria-label="This store">
                <a href="{{ $indexUrl($tabQuery) }}" class="x-segment__item {{ $storeTab === 'all' ? 'is-active' : '' }}" @if($storeTab === 'all') aria-current="true" @endif>
                    <span>All</span>
                    <span class="x-segment__count">{{ number_format((int) $catalogTotal) }}</span>
                </a>
            </nav>
        </div>
        <div class="x-segment-group">
            <span class="x-segment-group__k">On {{ $storeName }}</span>
            <nav class="x-segment" aria-label="{{ $storeName }} listing status">
                @foreach($tabDefs as $tabKey => $tabLabel)
                    @php $isActive = $storeTab === $tabKey; @endphp
                    <a href="{{ $indexUrl(array_merge($tabQuery, ['store_tab' => $tabKey])) }}" class="x-segment__item {{ $isActive ? 'is-active' : '' }}" @if($isActive) aria-current="true" @endif>
                        <span>{{ $tabLabel }}</span>
                        <span class="x-segment__count">{{ number_format((int) ($liveCounts[$tabKey] ?? 0)) }}</span>
                    </a>
                @endforeach
            </nav>
            <span class="x-segment-group__meta">
                @if($liveCheckedAt ?? null)
                    as of {{ $liveCheckedAt->format('H:i, M j') }}
                @else
                    not refreshed yet
                @endif
            </span>
            @if($canManage && $live)
                <form method="POST" action="{{ route('ext.magento.listings.refresh_status', ['store' => $setting->id]) }}" class="x-segment-group__refresh" data-slow-action>
                    @csrf
                    <x-ui.button type="submit"><x-ui.icon name="refresh-cw" size="14" /> Refresh from {{ $storeName }}</x-ui.button>
                </form>
            @endif
        </div>
    </div>
</div>

<div class="lsm-layout">
@include('partials.listing-status-menu', ['menu' => $statusMenu])
<div class="lsm-layout__main">

@php
@endphp
@include('partials.listing-stand-segment', ['menu' => $statusMenu])

<form method="GET" action="{{ $indexUrl() }}" class="x-filters">
    @if($storeTab !== 'all')
        <input type="hidden" name="store_tab" value="{{ $storeTab }}">
    @endif
    @if($syncStatus !== \App\Channels\Listings\StatusMenu::DEFAULT)
        <input type="hidden" name="sync_status" value="{{ $syncStatus }}">
    @endif
    @if(($groupFilter ?? 'all') !== 'all')
        <input type="hidden" name="group" value="{{ $groupFilter }}">
    @endif
    @if($failedFlag ?? false)
        <input type="hidden" name="failed" value="1">
    @endif
    @if($changeFlag ?? false)
        <input type="hidden" name="change" value="1">
    @endif
    <x-ui.input type="search" name="q" class="x-filters__search" value="{{ $q }}" placeholder="Name or SKU" aria-label="Search listings" />
    <div class="x-select-wrap x-filters__select x-filters__select--narrow">
        <select name="catalog_status" class="x-input" data-autosubmit aria-label="Filter by Master Catalog status">
            <option value="all" @selected($catalogStatus === 'all')>Any Master Catalog status</option>
            <option value="enabled" @selected($catalogStatus === 'enabled')>Enabled</option>
            <option value="disabled" @selected($catalogStatus === 'disabled')>Disabled</option>
        </select>
        <x-ui.icon name="chevron-down" size="14" class="x-select-wrap__chevron" />
    </div>
    @if(!empty($orderVariations))
        @include('partials.listing-sort', ['options' => $orderVariations, 'chosen' => $order])
    @endif

    <x-ui.button type="submit" variant="secondary">Search</x-ui.button>
    @if($hasFilters)
        <a class="x-filters__reset" href="{{ $indexUrl() }}">Clear</a>
    @endif
</form>

@if($canManage && $live)
@php
    $bulk = [
        'push' => ['action' => route('ext.magento.listings.bulk_push', ['store' => $setting->id]), 'label' => 'Send to ' . $storeName,
            'confirm' => "Send the selected products to {$storeName}? Each goes up on its own settings, and anything not ready is named rather than sent."],
        'stock' => ['action' => route('ext.magento.listings.bulk_push_stock', ['store' => $setting->id]), 'confirm' => "Send the stock of the selected products to {$storeName}?"],
        'price' => ['action' => route('ext.magento.listings.bulk_push_prices', ['store' => $setting->id]), 'confirm' => "Send the price of the selected products to {$storeName}?"],
        'switch' => [
            ['action' => route('ext.magento.listings.bulk_toggle', ['store' => $setting->id]), 'verb' => 'draft', 'codes' => 'publish', 'label' => 'Set :n to draft on ' . $storeName, 'button' => 'Set to draft on ' . $storeName, 'fields' => ['action' => 'draft'], 'confirm' => "Set the selected products to draft on {$storeName}? Customers stop seeing them. They can be published at any time."],
            ['action' => route('ext.magento.listings.bulk_toggle', ['store' => $setting->id]), 'verb' => 'publish', 'codes' => 'draft,private,pending', 'label' => 'Publish :n on ' . $storeName, 'button' => 'Publish on ' . $storeName, 'fields' => ['action' => 'publish'], 'confirm' => "Publish the selected products on {$storeName}? Customers see them at once."],
        ],
        'template' => ['action' => route('ext.magento.listing-templates.preview', ['store' => $setting->id]), 'label' => 'Apply template'],
        'link' => ['action' => route('ext.magento.listings.check', ['store' => $setting->id]), 'label' => 'Link IDs'],
        'delete' => ['action' => route('ext.magento.products.bulk_delete', ['store' => $setting->id]), 'label' => 'Delete from ' . $storeName, 'confirm' => "Delete the selected products from {$storeName}? They are removed at the store and this cannot be undone."],
        'remove' => ['action' => route('ext.magento.products.bulk_remove_from_store', ['store' => $setting->id]), 'label' => 'Remove from this channel', 'confirm' => "Remove the selected products from this channel? They leave this list and their groups and stop syncing. Anything already on {$storeName} stays up until you delete it there."],
    ];
@endphp
@include('partials.channel-bulk-bar', ['bulk' => $bulk])
@endif

@if($nothingLive)
    <x-ui.empty title="Nothing live on this store yet">
        <x-slot:action>
            <x-ui.button :href="$nothingLive['url']">{{ $nothingLive['label'] }}</x-ui.button>
        </x-slot:action>
    </x-ui.empty>
@elseif($products->count() === 0)
    <x-ui.empty title="{{ $hasFilters ? 'Nothing matches those filters' : 'Nothing on this store yet' }}">
        <x-slot:action>
            @if($hasFilters)
                <x-ui.button :href="$indexUrl()">Clear filters</x-ui.button>
            @elseif($canManage)
                <x-ui.button variant="primary" type="button" data-add-panel-open>Add products</x-ui.button>
            @endif
        </x-slot:action>
    </x-ui.empty>
@else
@php $colCount = 7 + ($canManage ? 1 : 0); @endphp
<x-ui.table id="magento-listings-table">
    <x-slot:head>
        <tr>
            @if($canManage)
            <th scope="col" class="cc-col-check">
                <input type="checkbox" class="cc-check"
                       :checked="ids.length > 0 && selected.length === ids.length"
                       x-effect="$el.indeterminate = selected.length > 0 && selected.length < ids.length"
                       @change="selected = $event.target.checked ? ids.slice() : []"
                       aria-label="Select every product on this page">
            </th>
            @endif
            <th scope="col" class="cc-col-id" @if($sort === 'id') aria-sort="{{ $dir === 'asc' ? 'ascending' : 'descending' }}" @endif><a class="x-th-sort" href="{{ $sortUrl('id') }}">ID @if($sort === 'id')<x-ui.icon name="{{ $dir === 'asc' ? 'chevron-up' : 'chevron-down' }}" size="12" />@endif</a></th>
            <th scope="col" @if($sort === 'product') aria-sort="{{ $dir === 'asc' ? 'ascending' : 'descending' }}" @endif><a class="x-th-sort" href="{{ $sortUrl('product') }}">Product @if($sort === 'product')<x-ui.icon name="{{ $dir === 'asc' ? 'chevron-up' : 'chevron-down' }}" size="12" />@endif</a></th>
            <th scope="col" class="cc-col-qty x-td-num" @if($sort === 'quantity') aria-sort="{{ $dir === 'asc' ? 'ascending' : 'descending' }}" @endif><a class="x-th-sort x-th-sort--num" href="{{ $sortUrl('quantity') }}">Stock @if($sort === 'quantity')<x-ui.icon name="{{ $dir === 'asc' ? 'chevron-up' : 'chevron-down' }}" size="12" />@endif</a></th>
            <th scope="col" class="cc-col-price x-td-num" @if($sort === 'price') aria-sort="{{ $dir === 'asc' ? 'ascending' : 'descending' }}" @endif><a class="x-th-sort x-th-sort--num" href="{{ $sortUrl('price') }}">Price @if($sort === 'price')<x-ui.icon name="{{ $dir === 'asc' ? 'chevron-up' : 'chevron-down' }}" size="12" />@endif</a></th>
            <th scope="col" class="cc-col-chanid">Magento ID</th>
            <th scope="col" class="cc-col-sync">Listing</th>
            <th scope="col" class="x-td-actions"><span class="x-sr">Actions</span></th>
        </tr>
    </x-slot:head>
    @php
        $marks = new \App\Channels\Listings\ListingMarks(
            'magento', \App\Channels\Listings\ListingStore::id('magento'),
            $products->pluck('product_id')->map(fn ($v) => (int) $v)->all(),
            'ch_magento_listings', 'store_id'
        );
    @endphp

    @foreach($products as $p)
        @php
            $pid = (int) $p->product_id;
            $link = $linksByProductId->get($pid);
            $listing = $listingsByProductId->get($pid);
            $listed = (bool) ($link?->magento_product_id);
            $state = $listingStates[$pid] ?? null;
            $pGroups = $groupsByProductId->get($pid, []);
            $optRows = $variationRowsByProductId->get($pid);
            $img = trim((string) ($p->image ?? ''));
            $thumbSrc = $marks->thumb((int) $p->product_id, $img) ?? '';
            $rowLiveStatus = $listed ? ($listing?->live_status) : null;
            $listingUrl = route('ext.magento.listings.edit', ['store' => $setting->id, 'productId' => $pid, 'back' => request()->getRequestUri()]);
        @endphp
        @include('partials.channel-error-row', ['error' => $rowErrors[$pid] ?? null, 'cols' => $colCount])
        @include('partials.channel-ready-row', ['state' => ($listingStates ?? [])[(int) $p->product_id] ?? null, 'cols' => $colCount, 'productId' => (int) $p->product_id])
        <tr>
            @if($canManage)
            <td class="cc-col-check">
                <input type="checkbox" class="cc-check" data-row-check value="{{ (string) $pid }}" x-model="selected" aria-label="Select product {{ $pid }}"
                       data-live="{{ $listed ? ($rowLiveStatus ?? '') : 'NOT_LISTED' }}">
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
                        <a class="x-row-link co-item__name" href="{{ $listingUrl }}">{{ ($rowTitles[(int) $p->product_id] ?? $p->name) ?: 'Unnamed product' }}</a>
                        <div class="co-item__meta">
                            <span class="co-item__sku">{{ $p->sku ?: 'No SKU' }}</span>
                            @if($p->brand_name)<span>{{ $p->brand_name }}</span>@endif
                            @if(($groupFilter ?? 'all') === 'all' && count($pGroups) > 0)<a class="co-item__var" href="{{ route('ext.magento.product-groups.edit', ['store' => (int) request()->route('store'), 'group' => $pGroups[0]['id']]) }}">Product group: {{ $pGroups[0]['name'] }}</a>@endif
                        </div>
                    </div>
                </div>
            </td>
            <td class="cc-col-qty x-td-num" data-label="Stock"><span class="x-num">{{ (int) $p->quantity }}</span></td>
            <td class="cc-col-price x-td-num" data-label="Price"><x-money :php="(float) $p->price" /></td>
            <td class="cc-col-chanid" data-label="Magento ID">
                @if($listed)
                    <span class="x-num">{{ $link->magento_product_id }}</span>
                @else
                    <span class="x-cell-muted">Not listed</span>
                @endif
            </td>
            <td class="cc-col-sync" data-label="Listing">
                @if($state)
                    @include('partials.channel-listing-state', ['state' => $state, 'listingUrl' => $listingUrl, 'canCompare' => $canManage])
                @elseif($listed)
                    <x-ui.badge tone="neutral">Not checked yet</x-ui.badge>
                @else
                    <x-ui.badge tone="neutral">Not listed</x-ui.badge>
                @endif
            </td>
            <td class="x-td-actions">
                @if($canManage || $canEditCatalog)
                @php
                    $magentoArgs = ['store' => $setting->id, 'productId' => $pid];
                    $menu = [
                        'label' => "Product {$pid} actions",
                        'store' => $storeName,
                        'edit' => $listingUrl,
                        'catalog' => $canEditCatalog ? route('products.edit', $pid) : null,
                    ];
                    if ($canManage && $live) {
                        if (!$listed) {
                            $menu['push'] = ['action' => route('ext.magento.listings.push', $magentoArgs), 'label' => 'Send to ' . $storeName, 'confirm' => "Send this product to {$storeName}? It is created there with the listing's content and price rule.", 'verb' => 'Send', 'tone' => 'primary'];
                            $menu['link'] = ['action' => route('ext.magento.listings.check', ['store' => $setting->id]), 'fields' => ['product_ids[]' => $pid]];
                        } else {
                            $menu['update'] = ['action' => route('ext.magento.listings.push', $magentoArgs), 'label' => 'Send to ' . $storeName, 'confirm' => "Send this listing's content and price rule to the live {$storeName} product? Name, description, price, stock, images and variations are updated in place.", 'verb' => 'Send', 'tone' => 'primary'];
                            $menu['stock'] = ['action' => route('ext.magento.listings.push_stock', $magentoArgs), 'label' => 'Sync stock'];
                            $menu['price'] = ['action' => route('ext.magento.listings.push_price', $magentoArgs), 'label' => 'Sync price'];
                            if ($rowLiveStatus === \Extensions\Magento\Models\MagentoListing::STATUS_PUBLISH) {
                                $menu['switch'] = ['action' => route('ext.magento.listings.toggle', $magentoArgs), 'label' => 'Set to draft on ' . $storeName, 'fields' => ['action' => 'draft'], 'confirm' => "Set this product to draft on {$storeName}? Customers stop seeing it. It can be published at any time.", 'verb' => 'Set to draft'];
                            } elseif (in_array($rowLiveStatus, [\Extensions\Magento\Models\MagentoListing::STATUS_DRAFT, \Extensions\Magento\Models\MagentoListing::STATUS_PRIVATE, \Extensions\Magento\Models\MagentoListing::STATUS_PENDING], true)) {
                                $menu['switch'] = ['action' => route('ext.magento.listings.toggle', $magentoArgs), 'label' => 'Publish on ' . $storeName, 'fields' => ['action' => 'publish'], 'confirm' => "Publish this product on {$storeName}? Customers see it at once.", 'verb' => 'Publish', 'tone' => 'primary'];
                            }
                            $menu['check'] = ['action' => route('ext.magento.listings.check', ['store' => $setting->id]), 'label' => 'Check against ' . $storeName, 'fields' => ['product_ids[]' => $pid]];
                            $menu['unlink'] = ['action' => route('ext.magento.products.unlink', $magentoArgs), 'confirm' => "Unlink this product from {$storeName}? Only the link is removed. The store product stays up and can be linked again later."];
                            $menu['delete'] = ['action' => route('ext.magento.products.delete', $magentoArgs), 'confirm' => "Delete this product from {$storeName}? It is removed at the store and this cannot be undone."];
                        }
                    }
                    if ($canManage) {
                        $menu['remove'] = ['action' => route('ext.magento.products.remove_from_store', $magentoArgs), 'label' => 'Remove from this channel', 'verb' => 'Remove', 'confirm' => "Remove this product from this channel? It leaves this list and its group and stops syncing. Anything already on {$storeName} stays up until you delete it there."];
                    }
                @endphp
                @include('partials.channel-row-menu', ['menu' => $menu])
                @endif
            </td>
        </tr>
        @if($optRows && count($optRows) > 0)
            @include('partials.channel-variation-rows', ['rows' => $optRows, 'check' => $canManage, 'trail' => ['cc-col-chanid', 'cc-col-sync', 'x-td-actions']])
        @endif
    @endforeach
</x-ui.table>
<x-ui.pager :paginator="$products" />
@endif

</div>
</div>

<div id="magento-listings-progress" class="modal-backdrop">
    <div class="modal co-modal co-modal--sm" role="dialog" aria-modal="true" aria-labelledby="magento-listings-progress-title" aria-describedby="magento-listings-progress-note">
        <div class="cc-progress" role="status" aria-live="polite">
            <span class="co-spinner co-spinner--lg" aria-hidden="true"></span>
            <div>
                <div class="cc-progress__title" id="magento-listings-progress-title" data-progress-title>Talking to {{ $storeName }}</div>
                <div class="cc-progress__note" id="magento-listings-progress-note">Please keep this tab open.</div>
            </div>
        </div>
    </div>
</div>

@if($canManage)
    <x-channel.add-panel
        id="magento-add-panel"
        :search-url="route('ext.magento.products.catalog_search', ['store' => $setting->id])"
        :add-url="route('ext.magento.products.add_to_store', ['store' => $setting->id, 'productId' => '__PID__'])"
        sub="Search your Master Catalog. Each product you add joins this store's list, ready to configure and push to {{ $storeName }}."
        toggle-label="Show products already on this store"
        in-label="On this store"
        scope="this store"
        empty-default="Every enabled product is already on this store."
        empty-all="Your Master Catalog has no enabled products."
        list-label="Master Catalog products" />
@endif
</div>
@endsection

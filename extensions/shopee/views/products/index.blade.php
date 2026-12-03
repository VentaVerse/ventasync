@php
    $canManageShopee = auth()->user()?->hasPermission('manage_shopee/product') ?? false;
    $canEditCatalog = auth()->user()?->hasPermission('manage_catalog/product') ?? false;

    $q = $filters->q;
    $catalogStatus = $filters->catalogStatus;

    $hasFilters = $q !== ''
        || ($shopeeTab ?? 'all') !== 'all'
        || $filters->railActive()
        || $catalogStatus !== 'all';

    $sort = (string) ($sort ?? 'id');
    $dir = (string) ($dir ?? 'asc');

    $sortUrl = function (string $col) use ($sort, $dir) {
        $qp = request()->query();
        $qp['sort'] = $col;
        $qp['dir'] = $sort === $col && $dir === 'asc' ? 'desc' : 'asc';
        unset($qp['page']);
        return url()->current() . '?' . http_build_query($qp);
    };
    $sortMark = fn (string $col) => $sort === $col ? ($dir === 'asc' ? 'ascending' : 'descending') : null;

    $line = $hasFilters
        ? number_format($products->total()) . ' ' . ($products->total() === 1 ? 'product matches' : 'products match') . (($statusMenu['label'] ?? null) ? ': ' . $statusMenu['label'] : '') . '.'
        : number_format($catalogTotal ?? $products->total()) . ' ' . (($catalogTotal ?? $products->total()) === 1 ? 'product' : 'products') . ' on this store, ' . number_format((int) ($onChannel ?? 0)) . ' on Shopee.';
    $states = ['success' => 'good', 'warning' => 'warn', 'info' => 'info', 'danger' => 'bad', 'neutral' => 'neutral'];
@endphp
<x-channel.page title="Products" :line="$line">
    @if($canManageShopee)
        <x-slot:actions>
            <x-ui.button variant="primary" icon="plus" data-add-panel-open>Add products</x-ui.button>
        </x-slot:actions>
    @endif
    @if(($liveTabError ?? null) !== null)
        <x-slot:banners>
            <x-ui.banner state="warn">@include('partials.channel-answer', ['channel' => 'Shopee', 'raw' => $liveTabError, 'settingsRoute' => 'ext.shopee.index', 'kit' => true])</x-ui.banner>
        </x-slot:banners>
    @endif

<div class="chp" id="shopee-listings-page">

@if(($liveTabError ?? null) === null && ($liveCounts ?? null) !== null)
    @include('ext-shopee::products._scope_strips', ['stripRoute' => 'ext.shopee.products.index', 'stripParams' => []])
@endif

@include('partials.channel-state-filter', [
    'bucket' => $troubleFilter ?? null,
    'count' => $products->total(),
    'clear' => route('ext.shopee.products.index', request()->except(['state', 'page'])),
])

<div class="lsm-layout">
@include('partials.listing-status-menu', ['menu' => $statusMenu])
<div class="lsm-layout__main">

<div class="ltools chp-tools">
    <form method="GET" action="{{ route('ext.shopee.products.index') }}" class="ltools__search ltools__search--wide" id="shopee-listings-filter" role="search" aria-label="Shopee products">
        @if(($shopeeTab ?? 'all') !== 'all')
            <input type="hidden" name="shopee_tab" value="{{ $shopeeTab }}">
        @endif
        @include('partials.listing-filter-hidden', ['menu' => $statusMenu])
        <label class="lsearch">
            <span class="sr-only">Search listings</span>
            <x-ui.icon name="search" />
            <input class="input" type="search" name="q" value="{{ $q }}" placeholder="Name or SKU" maxlength="200">
        </label>
        <label class="lfilter">
            <span class="sr-only">Filter by Master Catalog status</span>
            <select name="catalog_status" class="select" data-autosubmit>
                <option value="all" @selected($catalogStatus === 'all')>Any Master Catalog status</option>
                <option value="enabled" @selected($catalogStatus === 'enabled')>Enabled</option>
                <option value="disabled" @selected($catalogStatus === 'disabled')>Disabled</option>
            </select>
        </label>
        @if(!empty($orderVariations))
            @include('partials.listing-sort', ['options' => $orderVariations, 'chosen' => $order])
        @endif
        <x-ui.button type="submit">Search</x-ui.button>
    </form>
    @if($hasFilters)
        <x-ui.button variant="ghost" class="ltools__clear" :href="route('ext.shopee.products.index')">Clear</x-ui.button>
    @endif
</div>

@if($products->count() === 0)
    <section class="sheet" aria-label="Shopee products">
        <x-ui.empty :icon="$hasFilters ? 'search' : 'box'"
            :title="$hasFilters ? 'Nothing matches those filters' : (($shopeeTab ?? 'all') !== 'all' ? 'Nothing holds this status' : 'No products on this store yet')"
            :line="$hasFilters
                ? 'Try clearing the search, or the filters on the left.'
                : ((($shopeeTab ?? 'all') !== 'all')
                    ? 'No listing on this store holds this status right now.'
                    : 'This store carries nothing yet. Add products from your Master Catalog and they will land here, ready to configure and push to Shopee.')">
            @if($hasFilters)
                <x-ui.button :href="route('ext.shopee.products.index')">Clear filters</x-ui.button>
            @elseif(($shopeeTab ?? 'all') !== 'all')
                <x-ui.button :href="route('ext.shopee.products.index')">Show every status</x-ui.button>
            @elseif($canManageShopee)
                <x-ui.button variant="primary" icon="plus" data-add-panel-open>Add products</x-ui.button>
            @endif
        </x-ui.empty>
    </section>
@else
@php
    $colCount = 9 + ($canManageShopee ? 1 : 0);
    $marks = new \App\Channels\Listings\ListingMarks(
        'shopee', \App\Channels\Listings\ListingStore::id('shopee'),
        $products->pluck('product_id')->map(fn ($v) => (int) $v)->all(),
        'ch_shopee_listings', 'store_id'
    );
@endphp
<x-ui.table caption="Products on this Shopee store" class="chp-table" id="shopee-listings-table">
    @if($canManageShopee)
        <x-slot:bulk>
            @php
                $bulk = [
                    'edit' => ['action' => route('ext.shopee.listings.bulk_edit'), 'matching' => $products->total(),
                        'selection' => ($shopeeTab ?? 'all') === 'all' && ($troubleFilter ?? null) === null ? $filters->selection() : null],
                    'push' => ['action' => route('ext.shopee.products.bulk_push'), 'label' => 'Send to Shopee',
                        'confirm' => 'Send the selected products to Shopee? Each goes up on its own settings, and anything not ready is named rather than sent.'],
                    'stock' => ['action' => route('ext.shopee.products.bulk_sync_quantity'), 'confirm' => 'Send the stock of the selected products to Shopee?'],
                    'price' => ['action' => route('ext.shopee.products.bulk_sync_price'), 'confirm' => 'Send the price of the selected products to Shopee?'],
                    'switch' => [
                        ['action' => route('ext.shopee.products.bulk_toggle'), 'verb' => 'unlist', 'codes' => 'NORMAL', 'label' => 'Delist :n from Shopee', 'button' => 'Delist from Shopee', 'fields' => ['action' => 'unlist'], 'confirm' => 'Delist the selected items from Shopee? Customers stop seeing them immediately. They stay here and can be published again at any time.'],
                        ['action' => route('ext.shopee.products.bulk_toggle'), 'verb' => 'list', 'codes' => 'UNLIST', 'label' => 'Publish :n on Shopee', 'button' => 'Publish on Shopee', 'fields' => ['action' => 'list'], 'confirm' => 'Publish the selected items on Shopee? Customers see them again immediately.'],
                    ],
                    'link' => ['action' => route('ext.shopee.products.check'), 'label' => 'Link IDs'],
                    'delete' => ['action' => route('ext.shopee.products.bulk_delete'), 'label' => 'Delete from Shopee', 'confirm' => 'Delete the selected products from Shopee? The listings are removed at the marketplace and this cannot be undone.'],
                    'remove' => ['action' => route('ext.shopee.products.bulk_remove_from_store'), 'label' => 'Remove from this channel', 'confirm' => 'Remove the selected products from this channel? They leave this store\'s list and stop syncing. Anything already on Shopee stays up until you delete it there.'],
                ];
            @endphp
            @include('partials.channel-bulk-bar', ['bulk' => $bulk])
        </x-slot:bulk>
    @endif
    <x-slot:head>
        <tr>
            @if($canManageShopee)
                <th class="col-check"><label class="checkcell"><x-ui.checkbox bare label="Select every product on this page" data-all-check /></label></th>
            @endif
            <th class="chp-id hide-phone" @if($sortMark('id')) aria-sort="{{ $sortMark('id') }}" @endif><a class="osort" href="{{ $sortUrl('id') }}">ID @if($sortMark('id'))<x-ui.icon :name="$dir === 'asc' ? 'arrow-up' : 'arrow-down'" />@endif</a></th>
            <th class="chp-prod" @if($sortMark('product')) aria-sort="{{ $sortMark('product') }}" @endif><a class="osort" href="{{ $sortUrl('product') }}">Product @if($sortMark('product'))<x-ui.icon :name="$dir === 'asc' ? 'arrow-up' : 'arrow-down'" />@endif</a></th>
            <th class="num chp-qty" @if($sortMark('quantity')) aria-sort="{{ $sortMark('quantity') }}" @endif><a class="osort" href="{{ $sortUrl('quantity') }}">Stock @if($sortMark('quantity'))<x-ui.icon :name="$dir === 'asc' ? 'arrow-up' : 'arrow-down'" />@endif</a></th>
            <th class="num chp-price hide-phone" @if($sortMark('price')) aria-sort="{{ $sortMark('price') }}" @endif><a class="osort" href="{{ $sortUrl('price') }}">Price @if($sortMark('price'))<x-ui.icon :name="$dir === 'asc' ? 'arrow-up' : 'arrow-down'" />@endif</a></th>
            <th class="chp-markup hide-phone">Markup</th>
            <th class="chp-chanid hide-phone">Shopee ID</th>
            <th class="chp-stat hide-phone">Master Catalog</th>
            <th class="chp-sync">Listing</th>
            <th class="col-menu"><span class="sr-only">Actions</span></th>
        </tr>
    </x-slot:head>

    @foreach($products as $p)
        @php
            $links = $shopeeLinks->get($p->product_id, collect());
            $link = $links->first();
            $optRows = isset($variationRowsByProductId) ? $variationRowsByProductId->get($p->product_id) : null;
            $variationCount = $optRows ? count($optRows) : 0;

            $img = trim((string) ($p->image ?? ''));
            $thumbSrc = $marks->thumb((int) $p->product_id, $img) ?? '';

            $pName = (string) ($rowTitles[(int) $p->product_id] ?? $p->name);
            $rowState = $listingStates[(int) $p->product_id] ?? null;
        @endphp
        @include('partials.channel-error-row', ['error' => $rowErrors[(int) $p->product_id] ?? null, 'cols' => $colCount])
        @include('partials.channel-ready-row', ['state' => ($listingStates ?? [])[(int) $p->product_id] ?? null, 'cols' => $colCount, 'productId' => (int) $p->product_id])
        <tr data-product="{{ (int) $p->product_id }}">
            @if($canManageShopee)
                <td class="col-check">
                    <label class="checkcell"><input type="checkbox" class="check" data-row-check value="{{ (string) $p->product_id }}"
                           data-live="{{ $link ? ($liveStatuses[(int) $link->shopee_item_id] ?? '') : 'NOT_LISTED' }}"
                           aria-label="Select product {{ $p->product_id }}"></label>
                </td>
            @endif

            <td class="chp-id hide-phone" data-label="ID"><span class="mono">{{ $p->product_id }}</span></td>

            <td data-label="Product">
                <div class="pname">
                    @if($thumbSrc)
                        <img class="thumb" src="{{ $thumbSrc }}" alt="" loading="lazy" decoding="async" width="36" height="36" data-thumb>
                    @else
                        <span class="thumb thumb--none" aria-hidden="true"><x-ui.icon name="image" /></span>
                    @endif
                    <span class="pname__text">
                        <a class="pname__name rowlink" href="{{ route('products.edit', $p->product_id) }}">{{ $pName ?: 'Unnamed product' }}</a>
                        <span class="pname__sub">
                            <span class="mono">{{ $p->sku ?: 'No SKU' }}</span>
                            @if($p->brand_name)<span>{{ $p->brand_name }}</span>@endif
                            @if($variationCount > 0)<span class="pname__vars">{{ $variationCount === 1 ? '1 variation' : number_format($variationCount) . ' variations' }}</span>@endif
                        </span>
                    </span>
                </div>
            </td>

            <td class="num chp-qty" data-label="Stock"><span class="mono">{{ (int) $p->quantity }}</span></td>

            <td class="num chp-price hide-phone" data-label="Price"><span class="mono"><x-money :php="(float) ($rowPrices[(int) $p->product_id] ?? $p->price)" /></span></td>

            @include('partials.listing-markup-cell', ['listing' => $pageListings->get((int) $p->product_id)])

            <td class="chp-chanid hide-phone" data-label="Shopee ID">
                @if($link)
                    @php $liveUrl = \Extensions\Shopee\Models\ShopeeStore::publicListingUrl($link->shopee_item_id); @endphp
                    @if($liveUrl)
                        <a class="link mono" href="{{ $liveUrl }}" target="_blank" rel="noopener">{{ $link->shopee_item_id }}<span class="sr-only"> (opens Shopee in a new tab)</span></a>
                    @else
                        <span class="mono">{{ $link->shopee_item_id }}</span>
                    @endif
                @else
                    <span class="ink-3">Not listed</span>
                @endif
            </td>

            <td class="chp-stat hide-phone" data-label="Master Catalog">
                <x-ui.badge :state="(int) $p->status === 1 ? 'good' : 'neutral'">{{ (int) $p->status === 1 ? 'Enabled' : 'Disabled' }}</x-ui.badge>
            </td>

            <td class="chp-sync" data-label="Listing">
                <span class="chp-state">
                    @if($rowState === null)
                        <x-ui.badge state="neutral">Not listed</x-ui.badge>
                    @elseif($rowState->state === \App\Channels\Listings\ListingState::UNKNOWN && $link && ($liveCounts ?? null) === null)
                        <x-ui.badge state="good">Listed</x-ui.badge>
                    @elseif($rowState->state === \App\Channels\Listings\ListingState::UNKNOWN)
                        <x-ui.badge state="neutral" title="Press Refresh from Shopee to read its status">{{ $rowState->label() }}</x-ui.badge>
                    @elseif($rowState->state === \App\Channels\Listings\ListingState::NOT_LISTED)
                        <x-ui.badge :state="$states[$rowState->tone()] ?? 'neutral'">{{ $rowState->label() }}</x-ui.badge>
                    @else
                        <x-ui.badge :state="$states[$rowState->tone()] ?? 'neutral'" :title="$rowState->checkedAt ? 'Checked ' . $rowState->checkedAt->diffForHumans() : null">{{ $rowState->label() }}</x-ui.badge>
                        @if($rowState->reasons)
                            <x-channel.help label="What Shopee says">{{ implode(' ', $rowState->reasons) }}</x-channel.help>
                        @endif
                    @endif
                </span>
                @if($rowState?->driftLabel() && $canManageShopee)
                    @include('partials.catalog-change-button', ['href' => route('ext.shopee.listings.edit', [$p->product_id, 'compare' => 1, 'back' => request()->getRequestUri()])])
                @endif
            </td>

            <td class="col-menu">
                @if($canManageShopee || $canEditCatalog)
                @php
                    $menu = [
                        'label' => "Product {$p->product_id} actions",
                        'store' => 'Shopee',
                        'edit' => route('ext.shopee.listings.edit', [$p->product_id, 'back' => request()->getRequestUri()]),
                        'catalog' => $canEditCatalog ? route('products.edit', $p->product_id) : null,
                    ];
                    if ($canManageShopee) {
                        if (!$link) {
                            $menu['push'] = ($rowState?->ready ?? false)
                                ? ['action' => route('ext.shopee.products.push_direct', $p->product_id), 'label' => 'Send to Shopee', 'attrs' => ['data-push-review' => route('ext.shopee.products.push_review', $p->product_id)]]
                                : ['href' => route('ext.shopee.listings.edit', [$p->product_id, 'back' => request()->getRequestUri()]), 'label' => 'Send to Shopee', 'title' => 'Not ready yet. The listing page names what is still missing.'];
                            $menu['link'] = ['action' => route('ext.shopee.products.check'), 'fields' => ['product_ids[]' => $p->product_id]];
                        } else {
                            $menu['update'] = ['action' => route('ext.shopee.listings.push_update', $p->product_id), 'label' => 'Send to Shopee', 'confirm' => "Send this listing's content and settings to the live Shopee item? Title, description, package, category, couriers, attributes, price and stock are updated.", 'verb' => 'Send', 'tone' => 'primary'];
                            $menu['stock'] = ['action' => route('ext.shopee.products.sync_quantity', $p->product_id), 'label' => 'Sync stock'];
                            $menu['price'] = ['action' => route('ext.shopee.products.sync_price', $p->product_id), 'label' => 'Sync price'];
                            if ($rowState?->state === \App\Channels\Listings\ListingState::LIVE) {
                                $menu['switch'] = ['action' => route('ext.shopee.listings.toggle', $p->product_id), 'label' => 'Delist from Shopee', 'fields' => ['action' => 'unlist'], 'confirm' => 'Delist this item from Shopee? Customers stop seeing it immediately. It can be published again at any time.', 'verb' => 'Delist'];
                            } elseif ($rowState?->state === \App\Channels\Listings\ListingState::INACTIVE) {
                                $menu['switch'] = ($parcelGaps[$p->product_id] ?? null) !== null
                                    ? ['href' => route('products.edit', $p->product_id), 'label' => 'Add weight and size, then publish', 'title' => 'Shopee will refuse to publish without ' . $parcelGaps[$p->product_id]]
                                    : ['action' => route('ext.shopee.listings.toggle', $p->product_id), 'label' => 'Publish on Shopee', 'fields' => ['action' => 'list'], 'confirm' => 'Publish this item on Shopee? Customers see it again immediately.', 'verb' => 'Publish', 'tone' => 'primary'];
                            }
                            $menu['check'] = ['action' => route('ext.shopee.products.check'), 'label' => 'Check against Shopee', 'fields' => ['product_ids[]' => $p->product_id]];
                            $menu['unlink'] = ['action' => route('ext.shopee.products.unlink', $p->product_id), 'confirm' => 'Unlink this product from Shopee? Only the link is removed. The Shopee listing stays up and can be linked again later.'];
                            $menu['delete'] = ['action' => route('ext.shopee.products.delete', $p->product_id), 'confirm' => 'Delete this listing from Shopee? The listing is removed at the marketplace and this cannot be undone.'];
                        }
                        $menu['remove'] = ['action' => route('ext.shopee.products.remove_from_store', $p->product_id), 'label' => 'Remove from this channel', 'verb' => 'Remove', 'confirm' => $link
                            ? "Remove this product from this channel? It leaves this store's list and stops syncing. It is on Shopee (item {$link->shopee_item_id}) and stays up, still orderable, until you remove it there. Use Delete from Shopee for that."
                            : "Remove this product from this channel? It leaves this store's list and stops syncing. Nothing on Shopee is changed."];
                    }
                @endphp
                @include('partials.channel-row-menu', ['menu' => $menu])
                @endif
            </td>
        </tr>
        @if($variationCount > 0)
            @include('partials.channel-variation-rows', ['rows' => $optRows, 'check' => $canManageShopee, 'trail' => ['chp-markup hide-phone', 'chp-chanid hide-phone', 'chp-stat hide-phone', 'chp-sync', 'col-menu']])
        @endif
    @endforeach
</x-ui.table>

@include('partials.channel-pages', ['paginator' => $products])

@endif

</div>
</div>

<x-channel.progress id="shopee-listings-progress" title="Talking to Shopee" />

@if($canManageShopee)
    <x-channel.add-panel id="shopee-add-panel" :panel="$addPanel" />
    @include('ext-shopee::products._push_review_modal')
@endif

</div>
</x-channel.page>

@php
    $canManage = auth()->user()?->hasPermission('manage_opencart/listing') ?? false;
    $canEditCatalog = auth()->user()?->hasPermission('manage_catalog/product') ?? false;
    $storeName = $setting->store_name;
    $q = $filters->q;
    $catalogStatus = $filters->catalogStatus;
    $hasFilters = $q !== '' || $catalogStatus !== 'all' || $filters->railActive();
    $sortUrl = function (string $col) use ($sort, $dir) {
        $qp = request()->query();
        $qp['sort'] = $col;
        $qp['dir'] = $sort === $col && $dir === 'asc' ? 'desc' : 'asc';
        unset($qp['page']);

        return url()->current() . '?' . http_build_query($qp);
    };
    $sortMark = fn (string $col) => $sort === $col ? ($dir === 'asc' ? 'ascending' : 'descending') : null;
    $indexUrl = fn (array $params = []) => route('ext.opencart.listings.index', array_merge(['store' => $setting->id], $params));
    $live = $setting->enabled && $setting->isConnected();
    $line = $hasFilters
        ? number_format($products->total()) . ' ' . ($products->total() === 1 ? 'product matches' : 'products match') . (($statusMenu['label'] ?? null) ? ': ' . $statusMenu['label'] : '') . '.'
        : number_format($products->total()) . ' ' . ($products->total() === 1 ? 'product' : 'products') . ' on this store, ' . number_format((int) $onChannel) . ' on ' . $storeName . '.';
@endphp
<x-channel.page title="Products" :line="$line">
    @if($canManage)
        <x-slot:actions>
            <x-ui.button variant="primary" icon="plus" data-add-panel-open>Add products</x-ui.button>
        </x-slot:actions>
    @endif
    @if(($liveTabError ?? null) !== null)
        <x-slot:banners>
            <x-ui.banner state="warn">@include('partials.channel-answer', ['channel' => $storeName, 'raw' => $liveTabError, 'settingsRoute' => null, 'kit' => true])</x-ui.banner>
        </x-slot:banners>
    @endif

<div class="chp" id="opencart-listings-page" data-store-name="{{ $storeName }}">

<div class="lsm-layout">
@include('partials.listing-status-menu', ['menu' => $statusMenu])
<div class="lsm-layout__main">

<div class="ltools chp-tools">
    <form method="GET" action="{{ $indexUrl() }}" class="ltools__search ltools__search--wide" role="search" aria-label="{{ $storeName }} products">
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
        <x-ui.button variant="ghost" class="ltools__clear" :href="$indexUrl()">Clear</x-ui.button>
    @endif
</div>

@if($products->count() === 0)
    <section class="sheet" aria-label="{{ $storeName }} products">
        <x-ui.empty :icon="$hasFilters ? 'search' : 'box'" :title="$hasFilters ? 'Nothing matches those filters' : 'Nothing on this store yet'">
            @if($hasFilters)
                <x-ui.button :href="$indexUrl()">Clear filters</x-ui.button>
            @elseif($canManage)
                <x-ui.button variant="primary" icon="plus" data-add-panel-open>Add products</x-ui.button>
            @endif
        </x-ui.empty>
    </section>
@else
@php
    $colCount = 8 + ($canManage ? 1 : 0);
    $marks = new \App\Channels\Listings\ListingMarks(
        'opencart', (int) $setting->id,
        $products->pluck('product_id')->map(fn ($v) => (int) $v)->all(),
        'ch_opencart_listings', 'store_id'
    );
@endphp
<x-ui.table :caption="'Products on ' . $storeName" class="chp-table" id="opencart-listings-table">
    @if($canManage)
        <x-slot:bulk>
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
        </x-slot:bulk>
    @endif
    <x-slot:head>
        <tr>
            @if($canManage)
                <th class="col-check"><label class="checkcell"><x-ui.checkbox bare label="Select every product on this page" data-all-check /></label></th>
            @endif
            <th class="chp-id hide-phone" @if($sortMark('id')) aria-sort="{{ $sortMark('id') }}" @endif><a class="osort" href="{{ $sortUrl('id') }}">ID @if($sortMark('id'))<x-ui.icon :name="$dir === 'asc' ? 'arrow-up' : 'arrow-down'" />@endif</a></th>
            <th class="chp-prod" @if($sortMark('product')) aria-sort="{{ $sortMark('product') }}" @endif><a class="osort" href="{{ $sortUrl('product') }}">Product @if($sortMark('product'))<x-ui.icon :name="$dir === 'asc' ? 'arrow-up' : 'arrow-down'" />@endif</a></th>
            <th class="num chp-qty" @if($sortMark('quantity')) aria-sort="{{ $sortMark('quantity') }}" @endif><a class="osort" href="{{ $sortUrl('quantity') }}">Stock @if($sortMark('quantity'))<x-ui.icon :name="$dir === 'asc' ? 'arrow-up' : 'arrow-down'" />@endif</a></th>
            <th class="num chp-price hide-phone" @if($sortMark('price')) aria-sort="{{ $sortMark('price') }}" @endif><a class="osort" href="{{ $sortUrl('price') }}">Price @if($sortMark('price'))<x-ui.icon :name="$dir === 'asc' ? 'arrow-up' : 'arrow-down'" />@endif</a></th>
            <th class="chp-markup hide-phone">Markup</th>
            <th class="chp-chanid hide-phone">OpenCart ID</th>
            <th class="chp-sync">Listing</th>
            <th class="col-menu"><span class="sr-only">Actions</span></th>
        </tr>
    </x-slot:head>

    @foreach($products as $p)
        @php
            $pid = (int) $p->product_id;
            $link = $linksByProductId->get($pid);
            $listing = $listingsByProductId->get($pid);
            $listed = (bool) ($link?->opencart_product_id);
            $state = $listingStates[$pid] ?? null;
            $optRows = $variationRowsByProductId->get($pid);
            $variationCount = $optRows ? count($optRows) : 0;
            $img = trim((string) ($p->image ?? ''));
            $thumbSrc = $marks->thumb($pid, $img) ?? '';
            $listingUrl = route('ext.opencart.listings.edit', ['store' => $setting->id, 'productId' => $pid, 'back' => request()->getRequestUri()]);
        @endphp
        @include('partials.channel-error-row', ['error' => $rowErrors[$pid] ?? null, 'cols' => $colCount])
        @include('partials.channel-ready-row', ['state' => $state, 'cols' => $colCount, 'productId' => $pid])
        <tr data-product="{{ $pid }}">
            @if($canManage)
                <td class="col-check">
                    <label class="checkcell"><input type="checkbox" class="check" data-row-check value="{{ (string) $pid }}" aria-label="Select product {{ $pid }}"
                           data-live="{{ $listed ? 'LISTED' : 'NOT_LISTED' }}"></label>
                </td>
            @endif
            <td class="chp-id hide-phone" data-label="ID"><span class="mono">{{ $pid }}</span></td>
            <td data-label="Product">
                <div class="pname">
                    @if($thumbSrc)
                        <img class="thumb" src="{{ $thumbSrc }}" alt="" loading="lazy" decoding="async" width="36" height="36" data-thumb>
                    @else
                        <span class="thumb thumb--none" aria-hidden="true"><x-ui.icon name="image" /></span>
                    @endif
                    <span class="pname__text">
                        <a class="pname__name rowlink" href="{{ $listingUrl }}">{{ ($rowTitles[$pid] ?? $p->name) ?: 'Unnamed product' }}</a>
                        <span class="pname__sub">
                            <span class="mono">{{ $p->sku ?: 'No SKU' }}</span>
                            @if($p->brand_name)<span>{{ $p->brand_name }}</span>@endif
                            @if($variationCount > 0)<span class="pname__vars">{{ $variationCount === 1 ? '1 variation' : number_format($variationCount) . ' variations' }}</span>@endif
                        </span>
                    </span>
                </div>
            </td>
            <td class="num chp-qty" data-label="Stock"><span class="mono">{{ (int) $p->quantity }}</span></td>
            <td class="num chp-price hide-phone" data-label="Price"><span class="mono"><x-money :php="(float) $p->price" /></span></td>

            @include('partials.listing-markup-cell', ['listing' => $listing])
            <td class="chp-chanid hide-phone" data-label="OpenCart ID">
                @if($listed)
                    <span class="mono">{{ $link->opencart_product_id }}</span>
                @else
                    <span class="ink-3">Not listed</span>
                @endif
            </td>
            <td class="chp-sync" data-label="Listing">
                <span class="chp-state">
                    @if($state)
                        @include('partials.channel-listing-state', ['state' => $state, 'listingUrl' => $listingUrl, 'canCompare' => $canManage])
                    @else
                        <x-ui.badge state="neutral">Not listed</x-ui.badge>
                    @endif
                </span>
            </td>
            <td class="col-menu">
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
        @if($variationCount > 0)
            @include('partials.channel-variation-rows', ['rows' => $optRows, 'check' => $canManage, 'trail' => ['chp-markup hide-phone', 'chp-chanid hide-phone', 'chp-sync', 'col-menu']])
        @endif
    @endforeach
</x-ui.table>
@include('partials.channel-pages', ['paginator' => $products])
@endif

</div>
</div>

@if($canManage)
    <x-channel.add-panel id="opencart-add-panel" :panel="$addPanel" />
@endif
</div>
</x-channel.page>

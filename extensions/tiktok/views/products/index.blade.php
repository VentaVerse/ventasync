@php
    $canManage = auth()->user()?->hasPermission('manage_tiktok/product') ?? false;
    $canEditCatalog = auth()->user()?->hasPermission('manage_catalog/product') ?? false;

    $q = $filters->q;
    $catalogStatus = $filters->catalogStatus;
    $hasFilters = $q !== ''
        || $tiktokTab !== 'all'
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
        : number_format($catalogTotal ?? $products->total()) . ' ' . (($catalogTotal ?? $products->total()) === 1 ? 'product' : 'products') . ' on this store, ' . number_format((int) ($onChannel ?? 0)) . ' on TikTok Shop.';
    $states = ['success' => 'good', 'warning' => 'warn', 'info' => 'info', 'danger' => 'bad', 'neutral' => 'neutral'];
@endphp
<x-channel.page title="Products" :line="$line">
    @if($canManage)
        <x-slot:actions>
            <x-ui.button variant="primary" icon="plus" data-add-panel-open>Add products</x-ui.button>
        </x-slot:actions>
    @endif
    @if(($liveTabError ?? null) !== null)
        <x-slot:banners>
            <x-ui.banner state="warn">@include('partials.channel-answer', ['channel' => 'TikTok Shop', 'raw' => $liveTabError, 'settingsRoute' => 'ext.tiktok.index', 'kit' => true]) The live tabs and statuses are unavailable right now; the list below is unaffected.</x-ui.banner>
        </x-slot:banners>
    @endif

<div class="chp" id="tiktok-listings-page">

@if(($liveTabError ?? null) === null && ($liveCounts ?? null) !== null)
    @php
        $tabDefs = \Extensions\TikTok\Services\TikTok\TikTokLiveListing::TABS;
        $tabQuery = request()->except('page', 'tiktok_tab');
        $scopeLinks = [[
            'label' => 'All',
            'count' => (int) ($catalogTotal ?? $products->total()),
            'url' => route('ext.tiktok.products.index', $tabQuery),
            'current' => $tiktokTab === 'all',
        ]];
        foreach ($tabDefs as $tabKey => [$tabLabel, $tabStatus]) {
            if ($tabKey === 'all') {
                continue;
            }
            $scopeLinks[] = [
                'label' => $tabLabel,
                'count' => (int) ($liveCounts[$tabKey] ?? 0),
                'url' => route('ext.tiktok.products.index', array_merge($tabQuery, ['tiktok_tab' => $tabKey])),
                'current' => $tiktokTab === $tabKey,
            ];
        }
    @endphp
    <div class="ltools chp-scope">
        <x-fulfillment.segments :links="$scopeLinks" label="TikTok Shop listing status" />
        <span class="chp-scope__when">
            @if($liveCheckedAt ?? null)
                As of <span class="mono">{{ $liveCheckedAt->format('H:i, M j') }}</span>
            @else
                Not refreshed yet
            @endif
        </span>
        @if($canManage)
            <form method="POST" action="{{ route('ext.tiktok.products.refresh_status') }}" class="chp-scope__refresh" data-slow-action>
                @csrf
                <x-ui.button type="submit">Refresh from TikTok Shop</x-ui.button>
            </form>
        @endif
    </div>
@endif

@include('partials.channel-state-filter', [
    'bucket' => $troubleFilter ?? null,
    'count' => $products->total(),
    'clear' => route('ext.tiktok.products.index', request()->except(['state', 'page'])),
])

<div class="lsm-layout">
@include('partials.listing-status-menu', ['menu' => $statusMenu])
<div class="lsm-layout__main">

<div class="ltools chp-tools">
    <form method="GET" action="{{ route('ext.tiktok.products.index') }}" class="ltools__search ltools__search--wide" role="search" aria-label="TikTok Shop products">
        @if($tiktokTab !== 'all')
            <input type="hidden" name="tiktok_tab" value="{{ $tiktokTab }}">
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
        <x-ui.button variant="ghost" class="ltools__clear" :href="route('ext.tiktok.products.index')">Clear</x-ui.button>
    @endif
</div>

@if($products->count() === 0)
    <section class="sheet" aria-label="TikTok Shop products">
        <x-ui.empty :icon="$hasFilters ? 'search' : 'box'"
            :title="$hasFilters ? 'Nothing matches those filters' : ($tiktokTab !== 'all' ? 'Nothing holds this status' : 'No products on this store yet')"
            :line="$hasFilters
                ? 'Try clearing the search, or the filters on the left.'
                : ($tiktokTab !== 'all'
                    ? 'No listing on this store holds this status right now.'
                    : 'This store carries nothing yet. Add products from your Master Catalog and they will land here, ready to configure and push to TikTok Shop.')">
            @if($hasFilters)
                <x-ui.button :href="route('ext.tiktok.products.index')">Clear filters</x-ui.button>
            @elseif($tiktokTab !== 'all')
                <x-ui.button :href="route('ext.tiktok.products.index')">Show every status</x-ui.button>
            @elseif($canManage)
                <x-ui.button variant="primary" icon="plus" data-add-panel-open>Add products</x-ui.button>
            @endif
        </x-ui.empty>
    </section>
@else
@php
    $colCount = 8 + ($canManage ? 1 : 0);
    $marks = new \App\Channels\Listings\ListingMarks(
        'tiktok', \App\Channels\Listings\ListingStore::id('tiktok'),
        $products->pluck('product_id')->map(fn ($v) => (int) $v)->all(),
        'ch_tiktok_listings', 'store_id'
    );
    $stateClass = \App\Channels\Listings\ListingState::class;
@endphp
<x-ui.table caption="Products on this TikTok Shop store" class="chp-table" id="tiktok-listings-table">
    @if($canManage)
        <x-slot:bulk>
            @php
                $bulk = [
                    'edit' => ['action' => route('ext.tiktok.listings.bulk_edit'), 'matching' => $products->total(),
                        'selection' => $tiktokTab === 'all' && ($troubleFilter ?? null) === null ? $filters->selection() : null],
                    'push' => ['action' => route('ext.tiktok.products.bulk_push'), 'label' => 'Send to TikTok Shop',
                        'confirm' => 'Send the selected products to TikTok Shop? Each goes up on its own settings, and anything not ready is named rather than sent.'],
                    'stock' => ['action' => route('ext.tiktok.products.bulk_push_stock'), 'confirm' => 'Send the stock of the selected products to TikTok Shop?'],
                    'price' => ['action' => route('ext.tiktok.products.bulk_push_price'), 'confirm' => 'Send the price of the selected products to TikTok Shop?'],
                    'switch' => [
                        ['action' => route('ext.tiktok.products.bulk_toggle'), 'verb' => 'deactivate', 'codes' => 'ACTIVATE', 'label' => 'Deactivate :n on TikTok Shop', 'button' => 'Deactivate on TikTok Shop', 'fields' => ['action' => 'deactivate'], 'confirm' => 'Deactivate the selected products on TikTok Shop? Customers stop seeing them. They can be activated again at any time.'],
                        ['action' => route('ext.tiktok.products.bulk_toggle'), 'verb' => 'activate', 'codes' => 'SELLER_DEACTIVATED', 'label' => 'Activate :n on TikTok Shop', 'button' => 'Activate on TikTok Shop', 'fields' => ['action' => 'activate'], 'confirm' => 'Activate the selected products on TikTok Shop? Customers see them again once TikTok applies it.'],
                    ],
                    'link' => ['action' => route('ext.tiktok.products.check'), 'label' => 'Link IDs'],
                    'delete' => ['action' => route('ext.tiktok.products.bulk_delete'), 'label' => 'Delete from TikTok Shop', 'confirm' => 'Delete the selected products from TikTok Shop? They are removed at the marketplace and this cannot be undone.'],
                    'remove' => ['action' => route('ext.tiktok.products.bulk_remove_from_store'), 'label' => 'Remove from this channel', 'confirm' => 'Remove the selected products from this channel? They leave this store\'s list and stop syncing. Anything already on TikTok Shop stays up until you delete it there.'],
                ];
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
            <th class="chp-chanid hide-phone">TikTok ID</th>
            <th class="chp-sync">Listing</th>
            <th class="col-menu"><span class="sr-only">Actions</span></th>
        </tr>
    </x-slot:head>

    @foreach($products as $p)
        @php
            $pid = (int) $p->product_id;
            $listing = $listingsByProductId->get($pid);
            $ttId = $listing?->tiktok_product_id;
            $listed = (bool) $ttId;
            $optRows = $variationRowsByProductId->get($pid);
            $variationCount = $optRows ? count($optRows) : 0;
            $img = trim((string) ($p->image ?? ''));
            $thumbSrc = $marks->thumb((int) $p->product_id, $img) ?? '';
            $rowLiveStatus = null;
            if ($listed && $liveCounts !== null) {
                $rowLiveStatus = $liveStatuses[(string) $ttId] ?? null;
            }
            $rowState = ($listingStates ?? [])[$pid] ?? null;
            $pName = (string) ($rowTitles[(int) $pid] ?? $p->name);
            $rowLabel = $pName !== '' ? $pName : (string) ($p->sku ?: 'product ' . $pid);
            $editUrl = route('ext.tiktok.listings.edit', ['productId' => $pid, 'back' => request()->getRequestUri()]);
        @endphp
        @include('partials.channel-error-row', ['error' => ($rowErrors ?? [])[(int) $pid] ?? null, 'cols' => $colCount])
        @include('partials.channel-ready-row', ['state' => ($listingStates ?? [])[(int) $p->product_id] ?? null, 'cols' => $colCount, 'productId' => (int) $p->product_id])
        <tr data-product="{{ $pid }}">
            @if($canManage)
                <td class="col-check">
                    <label class="checkcell"><input type="checkbox" class="check" data-row-check value="{{ (string) $pid }}"
                           data-live="{{ $listed ? ($rowLiveStatus ?? '') : 'NOT_LISTED' }}"
                           aria-label="Select product {{ $pid }}"></label>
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
                        <a class="pname__name rowlink" href="{{ $editUrl }}">{{ $pName ?: 'Unnamed product' }}</a>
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
            <td class="chp-chanid hide-phone" data-label="TikTok ID">
                @if($listed)
                    <span class="mono">{{ $ttId }}</span>
                @else
                    <span class="ink-3">Not listed</span>
                @endif
            </td>
            <td class="chp-sync" data-label="Listing">
                <span class="chp-state">
                    @if($rowState === null)
                        <x-ui.badge state="neutral">Not listed</x-ui.badge>
                    @elseif($rowState->state === $stateClass::UNKNOWN && $listed && ($liveCounts ?? null) === null)
                        <x-ui.badge state="good">Listed</x-ui.badge>
                    @elseif($rowState->state === $stateClass::UNKNOWN)
                        <x-ui.badge state="neutral" title="Press Refresh from TikTok Shop to read its status">{{ $rowState->label() }}</x-ui.badge>
                    @elseif($rowState->state === $stateClass::NOT_LISTED)
                        <x-ui.badge :state="$states[$rowState->tone()] ?? 'neutral'">{{ $rowState->label() }}</x-ui.badge>
                    @else
                        <x-ui.badge :state="$states[$rowState->tone()] ?? 'neutral'" :title="$rowState->checkedAt ? 'Checked ' . $rowState->checkedAt->diffForHumans() : null">{{ $rowState->label() }}</x-ui.badge>
                        @if($rowState->reasons)
                            <x-channel.help label="What TikTok Shop says">{{ implode(' ', $rowState->reasons) }}</x-channel.help>
                        @endif
                    @endif
                </span>
                @if($rowState?->driftLabel() && (auth()->user()?->hasPermission('manage_tiktok/listing') ?? false))
                    @include('partials.catalog-change-button', ['href' => $editUrl . (str_contains($editUrl, '?') ? '&' : '?') . 'compare=1'])
                @endif
            </td>
            <td class="col-menu">
                @if($canManage || $canEditCatalog)
                @php
                    $menu = [
                        'label' => "Product {$pid} actions",
                        'store' => 'TikTok Shop',
                        'edit' => $editUrl,
                        'catalog' => $canEditCatalog ? route('products.edit', $pid) : null,
                    ];
                    if ($canManage) {
                        if (!$listed) {
                            $menu['push'] = ['href' => route('ext.tiktok.listings.edit', [$pid, 'back' => request()->getRequestUri()]), 'label' => 'Send to TikTok Shop'];
                            $menu['link'] = ['action' => route('ext.tiktok.products.check'), 'fields' => ['product_ids[]' => $pid]];
                        } else {
                            $menu['update'] = ['action' => route('ext.tiktok.listings.push_update', $pid), 'label' => 'Send to TikTok Shop', 'confirm' => "Send this listing's content and settings to the live TikTok Shop product? Title, description, package, category, brand, attributes, price and stock are updated.", 'verb' => 'Send', 'tone' => 'primary'];
                            $menu['stock'] = ['action' => route('ext.tiktok.products.push_stock', $pid), 'label' => 'Sync stock'];
                            $menu['price'] = ['action' => route('ext.tiktok.products.push_price', $pid), 'label' => 'Sync price'];
                            if ($rowState?->state === $stateClass::LIVE) {
                                $menu['switch'] = ['action' => route('ext.tiktok.listings.toggle', $pid), 'label' => 'Deactivate on TikTok Shop', 'fields' => ['action' => 'deactivate'], 'confirm' => 'Deactivate this product on TikTok Shop? Customers stop seeing it. It can be activated again at any time.', 'verb' => 'Deactivate'];
                            } elseif ($rowState?->state === $stateClass::INACTIVE) {
                                $menu['switch'] = ['action' => route('ext.tiktok.listings.toggle', $pid), 'label' => 'Activate on TikTok Shop', 'fields' => ['action' => 'activate'], 'confirm' => 'Activate this product on TikTok Shop? Customers see it again once TikTok applies it.', 'verb' => 'Activate', 'tone' => 'primary'];
                            }
                            $menu['check'] = ['action' => route('ext.tiktok.products.check'), 'label' => 'Check against TikTok Shop', 'fields' => ['product_ids[]' => $pid]];
                            $menu['unlink'] = ['action' => route('ext.tiktok.products.unlink', $pid), 'confirm' => 'Unlink this product from TikTok Shop? Only the link is removed. The TikTok Shop product stays up and can be linked again later.'];
                            $menu['delete'] = ['action' => route('ext.tiktok.products.delete', $pid), 'confirm' => 'Delete this product from TikTok Shop? It is removed at the marketplace and this cannot be undone.'];
                        }
                        $menu['remove'] = ['action' => route('ext.tiktok.products.remove_from_store', $pid), 'label' => 'Remove from this channel', 'verb' => 'Remove', 'confirm' => $listed
                            ? "Remove {$rowLabel} from this channel? It leaves this store's list and stops syncing. It is on TikTok Shop (product {$ttId}) and stays up, still orderable, until you remove it there. Use Delete from TikTok Shop for that."
                            : "Remove {$rowLabel} from this channel? It leaves this store's list and stops syncing. Nothing on TikTok Shop is changed."];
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

<x-channel.progress id="tiktok-listings-progress" title="Talking to TikTok Shop" />

@if($canManage)
    <x-channel.add-panel id="tiktok-add-panel" :panel="$addPanel" />
@endif

</div>
</x-channel.page>

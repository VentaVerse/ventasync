@php
    $canManageLazada = auth()->user()?->hasPermission('manage_lazada/product') ?? false;
    $canEditCatalog = auth()->user()?->hasPermission('manage_catalog/product') ?? false;

    $q = $filters->q;
    $catalogStatus = $filters->catalogStatus;
    $sort = (string) ($sort ?? 'id');
    $dir = (string) ($dir ?? 'desc');

    $hasFilters = $q !== ''
        || ($lazadaTab ?? 'all') !== 'all'
        || $filters->railActive()
        || $catalogStatus !== 'all';

    $sortUrl = function (string $col) use ($sort, $dir) {
        $qp = request()->query();
        $qp['sort'] = $col;
        $qp['dir'] = $sort === $col && $dir === 'asc' ? 'desc' : 'asc';
        unset($qp['page']);
        return url()->current() . '?' . http_build_query($qp);
    };
    $sortMark = fn (string $col) => $sort === $col ? ($dir === 'asc' ? 'ascending' : 'descending') : null;
    $sortIcon = fn (string $col) => $sort === $col ? ($dir === 'asc' ? 'arrow-up' : 'arrow-down') : null;

    $line = $hasFilters
        ? number_format($paginator->total()) . ' ' . ($paginator->total() === 1 ? 'product matches' : 'products match') . (($statusMenu['label'] ?? null) ? ': ' . $statusMenu['label'] : '') . '.'
        : number_format($catalogTotal) . ' ' . ($catalogTotal === 1 ? 'product' : 'products') . ' on this store, ' . number_format((int) ($onChannel ?? 0)) . ' on Lazada.';
    $states = ['success' => 'good', 'warning' => 'warn', 'info' => 'info', 'danger' => 'bad', 'neutral' => 'neutral'];
@endphp
<x-channel.page title="Products" :line="$line">
    @if($canManageLazada)
        <x-slot:actions>
            <x-ui.button variant="primary" icon="plus" data-add-panel-open>Add products</x-ui.button>
        </x-slot:actions>
    @endif
    @if(($liveTabError ?? null) !== null)
        <x-slot:banners>
            <x-ui.banner state="warn">@include('partials.channel-answer', ['channel' => 'Lazada', 'raw' => $liveTabError, 'settingsRoute' => 'ext.lazada.index', 'kit' => true])</x-ui.banner>
        </x-slot:banners>
    @endif

<div class="chp" id="lazada-listings-page">

@if(($liveTabError ?? null) === null && ($liveCounts ?? null) !== null)
    @php
        $liveTabDefs = [
            'active' => 'Active',
            'inactive' => 'Inactive',
            'pending' => 'Pending QC',
            'violation' => 'Rejected',
            'soldout' => 'Sold out',
            'deleted' => 'Deleted',
        ];
        $tabQuery = request()->except('page', 'lazada_tab');
        $scopeLinks = [[
            'label' => 'All',
            'count' => (int) ($catalogTotal ?? $products->total()),
            'url' => route('ext.lazada.products.index', $tabQuery),
            'current' => ($lazadaTab ?? 'all') === 'all',
        ]];
        foreach ($liveTabDefs as $tabKey => $tabLabel) {
            $scopeLinks[] = [
                'label' => $tabLabel,
                'count' => (int) ($liveCounts[$tabKey] ?? 0),
                'url' => route('ext.lazada.products.index', array_merge($tabQuery, ['lazada_tab' => $tabKey])),
                'current' => ($lazadaTab ?? 'all') === $tabKey,
            ];
        }
    @endphp
    <div class="ltools chp-scope">
        <x-fulfillment.segments :links="$scopeLinks" label="Lazada listing status" />
        <span class="chp-scope__when">
            @if($liveCheckedAt ?? null)
                As of <span class="mono">{{ $liveCheckedAt->format('H:i, M j') }}</span>
            @else
                Not refreshed yet
            @endif
        </span>
        @if($canManageLazada)
            <form method="POST" action="{{ route('ext.lazada.products.refresh_status') }}" class="chp-scope__refresh" data-slow-action>
                @csrf
                <x-ui.button type="submit">Refresh from Lazada</x-ui.button>
            </form>
        @endif
    </div>
@endif

@include('partials.channel-state-filter', [
    'bucket' => $troubleFilter ?? null,
    'count' => $products->total(),
    'clear' => route('ext.lazada.products.index', request()->except(['state', 'page'])),
])

<div class="lsm-layout">
@include('partials.listing-status-menu', ['menu' => $statusMenu])
<div class="lsm-layout__main">

<div class="ltools chp-tools">
    <form method="GET" action="{{ route('ext.lazada.products.index') }}" class="ltools__search ltools__search--wide" id="lazada-listings-filter" role="search" aria-label="Lazada products">
        @if(($lazadaTab ?? 'all') !== 'all')
            <input type="hidden" name="lazada_tab" value="{{ $lazadaTab }}">
        @endif
        @include('partials.listing-filter-hidden', ['menu' => $statusMenu])
        <label class="lsearch">
            <span class="sr-only">Search listings</span>
            <x-ui.icon name="search" />
            <input class="input" type="search" name="q" value="{{ $q }}" placeholder="Name, SKU or Lazada ID" maxlength="200">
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
        <x-ui.button variant="ghost" class="ltools__clear" :href="route('ext.lazada.products.index')">Clear</x-ui.button>
    @endif
</div>

@if($products->count() === 0)
    <section class="sheet" aria-label="Lazada products">
        <x-ui.empty :icon="$hasFilters ? 'search' : 'box'"
            :title="$hasFilters ? 'Nothing matches those filters' : (($lazadaTab ?? 'all') !== 'all' ? 'Nothing holds this status' : 'No products on this store yet')"
            :line="$hasFilters
                ? 'Try clearing the search, or the filters on the left.'
                : ((($lazadaTab ?? 'all') !== 'all')
                    ? 'No listing on this store holds this status right now.'
                    : 'This store carries nothing yet. Add products from your Master Catalog and they will land here, ready to configure and push to Lazada.')">
            @if($hasFilters)
                <x-ui.button :href="route('ext.lazada.products.index')">Clear filters</x-ui.button>
            @elseif(($lazadaTab ?? 'all') !== 'all')
                <x-ui.button :href="route('ext.lazada.products.index')">Show every status</x-ui.button>
            @elseif($canManageLazada)
                <x-ui.button variant="primary" icon="plus" data-add-panel-open>Add products</x-ui.button>
            @endif
        </x-ui.empty>
    </section>
@else
@php $colCount = 8 + ($canManageLazada ? 1 : 0); @endphp
<x-ui.table caption="Products on this Lazada store" class="chp-table" id="lazada-listings-table">
    @if($canManageLazada)
        <x-slot:bulk>
            @php
                $bulk = [
                    'edit' => ['action' => route('ext.lazada.listings.bulk_edit'), 'matching' => $products->total(),
                        'selection' => ($lazadaTab ?? 'all') === 'all' && ($troubleFilter ?? null) === null ? $filters->selection() : null],
                    'push' => ['action' => route('ext.lazada.products.bulk_push'), 'label' => 'Send to Lazada',
                        'confirm' => 'Send the selected products to Lazada? Each goes up on its own settings, and anything not ready is named rather than sent.'],
                    'stock' => ['action' => route('ext.lazada.products.bulk_sync_quantity'), 'confirm' => 'Send the stock of the selected products to Lazada?'],
                    'price' => ['action' => route('ext.lazada.products.bulk_sync_price'), 'confirm' => 'Send the price of the selected products to Lazada?'],
                    'switch' => [
                        ['action' => route('ext.lazada.products.bulk_toggle'), 'verb' => 'deactivate', 'codes' => 'active', 'label' => 'Deactivate :n on Lazada', 'button' => 'Deactivate on Lazada', 'fields' => ['action' => 'deactivate'], 'confirm' => 'Deactivate the selected items on Lazada? Customers stop seeing them. They stay here and can be activated again at any time.'],
                        ['action' => route('ext.lazada.products.bulk_toggle'), 'verb' => 'activate', 'codes' => 'inactive', 'label' => 'Activate :n on Lazada', 'button' => 'Activate on Lazada', 'fields' => ['action' => 'activate'], 'confirm' => 'Activate the selected items on Lazada? Customers see them again once Lazada applies it.'],
                    ],
                    'link' => ['action' => route('ext.lazada.products.check'), 'label' => 'Link IDs'],
                    'delete' => ['action' => route('ext.lazada.products.bulk_delete'), 'label' => 'Delete from Lazada', 'confirm' => 'Delete the selected listings from Lazada? The listings are removed at the marketplace and this cannot be undone.'],
                    'remove' => ['action' => route('ext.lazada.products.bulk_remove_from_store'), 'label' => 'Remove from this channel', 'confirm' => 'Remove the selected products from this channel? They leave this store\'s list and stop syncing. Anything already on Lazada stays up until you delete it there.'],
                ];
            @endphp
            @include('partials.channel-bulk-bar', ['bulk' => $bulk])
        </x-slot:bulk>
    @endif
    <x-slot:head>
        <tr>
            @if($canManageLazada)
                <th class="col-check"><label class="checkcell"><x-ui.checkbox bare label="Select every listing on this page" data-all-check /></label></th>
            @endif
            <th class="chp-id hide-phone" @if($sortMark('id')) aria-sort="{{ $sortMark('id') }}" @endif><a class="osort" href="{{ $sortUrl('id') }}">ID @if($sortIcon('id'))<x-ui.icon :name="$sortIcon('id')" />@endif</a></th>
            <th class="chp-prod" @if($sortMark('product')) aria-sort="{{ $sortMark('product') }}" @endif><a class="osort" href="{{ $sortUrl('product') }}">Product @if($sortIcon('product'))<x-ui.icon :name="$sortIcon('product')" />@endif</a></th>
            <th class="num chp-qty" @if($sortMark('quantity')) aria-sort="{{ $sortMark('quantity') }}" @endif><a class="osort" href="{{ $sortUrl('quantity') }}">Stock @if($sortIcon('quantity'))<x-ui.icon :name="$sortIcon('quantity')" />@endif</a></th>
            <th class="num chp-price hide-phone">Price</th>
            <th class="chp-markup hide-phone">Markup</th>
            <th class="chp-chanid hide-phone" @if($sortMark('lazada_item_id')) aria-sort="{{ $sortMark('lazada_item_id') }}" @endif><a class="osort" href="{{ $sortUrl('lazada_item_id') }}">Lazada ID @if($sortIcon('lazada_item_id'))<x-ui.icon :name="$sortIcon('lazada_item_id')" />@endif</a></th>
            <th class="chp-sync" @if($sortMark('lazada_status')) aria-sort="{{ $sortMark('lazada_status') }}" @endif><a class="osort" href="{{ $sortUrl('lazada_status') }}">Listing @if($sortIcon('lazada_status'))<x-ui.icon :name="$sortIcon('lazada_status')" />@endif</a></th>
            <th class="col-menu"><span class="sr-only">Actions</span></th>
        </tr>
    </x-slot:head>

    @foreach($products as $row)
        @php
            $pid = (int) $row->product_id;
            $listing = $row->listing_id ? $listingsById->get((int) $row->listing_id) : null;
            $rowState = $listingStates[$pid] ?? null;
            $stateClass = \App\Channels\Listings\ListingState::class;

            $thumbSrc = $productThumbsById->get($pid);
            $pName = (string) ($rowTitles[(int) $row->product_id] ?? $row->name ?? '');
            $pSku = (string) ($row->sku ?? '');
            $pQty = (int) ($row->quantity ?? 0);
            $pStatus = (int) ($row->status ?? 0);
            $pMfg = (string) ($row->brand_name ?? '');

            $isDeleted = !is_null($row->lazada_deleted_at);
            $hasItemId = !is_null($row->lazada_item_id) && (string) $row->lazada_item_id !== '';
            $isUnlinked = !is_null($row->unlinked_at);

            $hasSyncInfo = !is_null($row->last_synced_at) || !is_null($row->last_sync_ok);
            $syncFailed = $hasSyncInfo && !is_null($row->last_sync_ok) && !$row->last_sync_ok;

            $optRows = isset($variationRowsByProductId) ? $variationRowsByProductId->get($pid) : null;
            $variationCount = $optRows ? count($optRows) : 0;

            $editUrl = route('ext.lazada.products.edit', ['productId' => $pid, 'back' => request()->getRequestUri()]);

            $rowLabel = $pName !== '' ? $pName : ($pSku !== '' ? $pSku : 'product ' . $pid);
        @endphp
        @include('partials.channel-error-row', ['error' => ($rowErrors ?? [])[(int) $pid] ?? null, 'cols' => $colCount])
        @include('partials.channel-ready-row', ['state' => $rowState, 'cols' => $colCount, 'productId' => (int) $pid])
        <tr data-product="{{ $pid }}">
            @if($canManageLazada)
                <td class="col-check">
                    @if($listing)
                        <label class="checkcell"><input type="checkbox" class="check" data-row-check value="{{ (string) $pid }}"
                               data-live="{{ $hasItemId ? (string) ($listing->live_status ?? '') : 'NOT_LISTED' }}"
                               aria-label="Select {{ $rowLabel }}"></label>
                    @endif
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
                        @if($canManageLazada)
                            <a class="pname__name rowlink" href="{{ $editUrl }}">{{ $pName ?: 'Unnamed product' }}</a>
                        @else
                            <span class="pname__name">{{ $pName ?: 'Unnamed product' }}</span>
                        @endif
                        <span class="pname__sub">
                            <x-ui.badge :state="$pStatus ? 'good' : 'neutral'">{{ $pStatus ? 'Enabled' : 'Disabled' }}</x-ui.badge>
                            <span class="mono">{{ $pSku ?: 'No SKU' }}</span>
                            @if($pMfg !== '')<span>{{ $pMfg }}</span>@endif
                            @if($isUnlinked)<span>Unlinked</span>@endif
                            @if($variationCount > 0)<span class="pname__vars">{{ $variationCount === 1 ? '1 variation' : number_format($variationCount) . ' variations' }}</span>@endif
                        </span>
                    </span>
                </div>
            </td>

            <td class="num chp-qty" data-label="Stock"><span class="mono">{{ $pQty }}</span></td>

            <td class="num chp-price hide-phone" data-label="Price"><span class="mono"><x-money :php="(float) $row->price" /></span></td>

            @include('partials.listing-markup-cell', ['listing' => $listing])

            <td class="chp-chanid hide-phone" data-label="Lazada ID">
                @if($hasItemId)
                    <span class="mono">{{ $row->lazada_item_id }}</span>
                @else
                    <span class="ink-3">Not listed</span>
                @endif
            </td>

            <td class="chp-sync" data-label="Listing">
                <span class="chp-state">
                    @if($rowState === null)
                        <x-ui.badge state="neutral">Not listed</x-ui.badge>
                    @elseif($rowState->state === $stateClass::UNKNOWN && $hasItemId && ($liveCounts ?? null) === null)
                        <x-ui.badge state="good">Listed</x-ui.badge>
                    @elseif($rowState->state === $stateClass::UNKNOWN)
                        <x-ui.badge state="neutral" title="Press Refresh from Lazada to read its status">{{ $rowState->label() }}</x-ui.badge>
                    @elseif($rowState->state === $stateClass::NOT_LISTED)
                        <x-ui.badge :state="$states[$rowState->tone()] ?? 'neutral'">{{ $rowState->label() }}</x-ui.badge>
                    @else
                        <x-ui.badge :state="$states[$rowState->tone()] ?? 'neutral'" :title="$rowState->checkedAt ? 'Checked ' . $rowState->checkedAt->diffForHumans() : null">{{ $rowState->label() }}</x-ui.badge>
                        @if($rowState->reasons)
                            <x-channel.help label="What Lazada says">{{ implode(' ', $rowState->reasons) }}</x-channel.help>
                        @endif
                    @endif
                </span>
                @if($rowState?->driftLabel() && $canManageLazada)
                    @include('partials.catalog-change-button', ['href' => $editUrl . (str_contains($editUrl, '?') ? '&' : '?') . 'compare=1'])
                @endif
            </td>

            <td class="col-menu">
                @if($canManageLazada)
                @php
                    $menu = [
                        'label' => "{$rowLabel} actions",
                        'store' => 'Lazada',
                        'edit' => $editUrl,
                        'catalog' => $canEditCatalog ? route('products.edit', $pid) : null,
                    ];
                    if ($canManageLazada) {
                        if (!$listing || !$hasItemId || $isUnlinked) {
                            $menu['push'] = ['href' => $editUrl, 'label' => 'Send to Lazada'];
                            if ($listing) {
                                $menu['link'] = ['action' => route('ext.lazada.products.check'), 'fields' => ['product_ids[]' => $pid]];
                            }
                        } else {
                            $menu['update'] = ['action' => route('ext.lazada.products.upload', $pid), 'label' => 'Send to Lazada', 'confirm' => $listing->lazada_deleted_at
                                ? "Lazada last reported item {$listing->lazada_item_id} as gone. Sending asks Lazada first: if the item is still there it is updated, and only if it is gone is the product listed again as a new item."
                                : "Send this listing's content and settings to the live Lazada item? Name, description, package, category, brand, attributes, price and stock are updated.", 'verb' => 'Send', 'tone' => 'primary'];
                            $menu['stock'] = ['action' => route('ext.lazada.products.sync_quantity', $pid), 'label' => 'Sync stock'];
                            $menu['price'] = ['action' => route('ext.lazada.products.sync_price', $pid), 'label' => 'Sync price'];
                            if ($rowState?->state === $stateClass::LIVE) {
                                $menu['switch'] = ['action' => route('ext.lazada.listings.toggle', $pid), 'label' => 'Deactivate on Lazada', 'fields' => ['action' => 'deactivate'], 'confirm' => "Deactivate {$rowLabel} on Lazada? Customers stop seeing it. It can be activated again at any time.", 'verb' => 'Deactivate'];
                            } elseif ($rowState?->state === $stateClass::INACTIVE) {
                                $menu['switch'] = ['action' => route('ext.lazada.listings.toggle', $pid), 'label' => 'Activate on Lazada', 'fields' => ['action' => 'activate'], 'confirm' => "Activate {$rowLabel} on Lazada? Customers see it again once Lazada applies it.", 'verb' => 'Activate', 'tone' => 'primary'];
                            }
                            $menu['check'] = ['action' => route('ext.lazada.products.check'), 'label' => 'Check against Lazada', 'fields' => ['product_ids[]' => $pid]];
                            $menu['unlink'] = ['action' => route('ext.lazada.products.unlink', $pid), 'confirm' => "Unlink {$rowLabel} from Lazada? Only the link is removed. The Lazada listing stays up and can be linked again later."];
                            $menu['delete'] = ['action' => route('ext.lazada.products.delete_lazada', $pid), 'confirm' => "Delete {$rowLabel} from Lazada? The listing is removed at the marketplace and this cannot be undone."];
                        }
                        if ($listing) {
                            $menu['remove'] = ['action' => route('ext.lazada.products.remove_from_store', $pid), 'label' => 'Remove from this channel', 'verb' => 'Remove', 'confirm' => $hasItemId && !$isUnlinked
                                ? "Remove {$rowLabel} from this channel? It leaves this store's list and stops syncing. It is on Lazada (item {$listing->lazada_item_id}) and stays up, still orderable, until you remove it there. Use Delete from Lazada for that."
                                : "Remove {$rowLabel} from this channel? It leaves this store's list and stops syncing. Nothing on Lazada is changed."];
                        }
                    }
                @endphp
                @include('partials.channel-row-menu', ['menu' => $menu])
                @endif
            </td>
        </tr>
        @if($variationCount > 0)
            @include('partials.channel-variation-rows', ['rows' => $optRows, 'check' => $canManageLazada, 'trail' => ['chp-markup hide-phone', 'chp-chanid hide-phone', 'chp-sync', 'col-menu']])
        @endif
    @endforeach
</x-ui.table>

@include('partials.channel-pages', ['paginator' => $paginator])

@endif

</div>
</div>

<x-channel.progress id="lazada-listings-progress" title="Talking to Lazada" />

@if($canManageLazada)
    @include('ext-lazada::products._add-panel')
@endif

</div>
</x-channel.page>

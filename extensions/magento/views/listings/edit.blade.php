@php
    $canManage = auth()->user()?->hasPermission('manage_magento/listing') ?? false;
    $storeName = $setting->store_name;
    $onStore = $link && $link->magento_product_id;
    $statusWords = \Extensions\Magento\Services\Magento\MagentoListingMirror::STATUS_MAP;
    [$statusLabel, $statusTone] = $live && $live['status'] ? ($statusWords[$live['status']] ?? [ucfirst($live['status']), 'neutral']) : ['Unknown', 'neutral'];
    $corePrice = (float) $product->price;
    $coreDescription = (string) ($product->description ?? '');
    $noSku = $sku === '';
    $live_ = $setting->enabled && $setting->isConnected();
    $toggleUrl = route('ext.magento.listings.toggle', ['store' => $setting->id, 'productId' => $product->product_id]);
    $listingsUrl = \App\Support\BackTo::safe(request('back'), route('ext.magento.listings.index', ['store' => $setting->id]));
    $catalogChange = ($listing instanceof \Extensions\Magento\Models\MagentoListing && $listing->exists) ? $listing->catalogChange() : [];
    $found = $onStore && $live && $live['state'] === 'found';
    $kitTone = ['success' => 'good', 'warning' => 'warn', 'danger' => 'bad', 'info' => 'info', 'neutral' => 'neutral'];
    $stripState = $onStore
        ? ['label' => $found ? ($statusLabel ?? 'Unknown') : (!$live_ ? 'Store turned off' : ($liveError ? $storeName . ' did not answer' : 'Not found on ' . $storeName)),
           'tone' => $found ? ($statusTone ?? 'neutral') : ($liveError ? 'danger' : 'warning')]
        : ['label' => 'Not on ' . $storeName, 'tone' => 'neutral'];
    $failed = $errors->any();
    $title = ($product->name ?? '') !== '' ? $product->name : 'Product ' . $product->product_id;
    $stamp = new \Illuminate\Support\HtmlString('<span>' . e($storeName) . '</span><span aria-hidden="true">&middot;</span><span>SKU <span class="mono">' . e($noSku ? 'none' : $sku) . '</span></span>');
    $canDraft = $found && $live['status'] === \Extensions\Magento\Models\MagentoListing::STATUS_PUBLISH;
    $canPublish = $found && $live['status'] === \Extensions\Magento\Models\MagentoListing::STATUS_DRAFT;
    $hasVerbs = $canManage && $live_ && ($onStore || !$noSku) && ($canDraft || $canPublish);
@endphp
<x-channel.page :title="$title" :stamp="$stamp" :trail="[['Products', $listingsUrl]]">
    <x-slot:actions>
        @if($hasVerbs)
            <x-ui.row-menu label="More actions for this listing" id="listing-more">
                @if($canDraft)
                    <form method="POST" action="{{ $toggleUrl }}" data-guard-stale data-confirm="Set this product to draft on {{ $storeName }}? Customers stop seeing it. It can be published at any time." data-confirm-label="Set to draft" data-busy="Updating {{ $storeName }}">
                        @csrf
                        <input type="hidden" name="action" value="draft">
                        <x-ui.menu-item type="submit" icon="eye">Set to draft on {{ $storeName }}</x-ui.menu-item>
                    </form>
                @elseif($canPublish)
                    <form method="POST" action="{{ $toggleUrl }}" data-guard-stale data-confirm="Publish this product on {{ $storeName }}? Customers see it at once." data-confirm-label="Publish" data-busy="Publishing on {{ $storeName }}">
                        @csrf
                        <input type="hidden" name="action" value="publish">
                        <x-ui.menu-item type="submit" icon="eye">Publish on {{ $storeName }}</x-ui.menu-item>
                    </form>
                @endif
            </x-ui.row-menu>
        @endif
        @if($canManage)
            <x-ui.button type="submit" form="listing-form" :variant="$setting->enabled ? 'secondary' : 'primary'">Save listing</x-ui.button>
            @if($setting->enabled)
                <x-ui.button type="submit" form="listing-form" name="push_after" value="1" variant="primary">{{ 'Save and push to ' . $storeName }}</x-ui.button>
            @endif
        @else
            <x-ui.button :href="$listingsUrl">Back</x-ui.button>
        @endif
    </x-slot:actions>
    @if($canManage)
        <x-slot:savebar>
            @include('partials.listing-savebar', ['form' => 'listing-form', 'push' => $setting->enabled ? 'Save and push to ' . $storeName : null])
        </x-slot:savebar>
    @endif
    @if($failed || ! $canManage)
        <x-slot:banners>
            @if($failed)
                <x-ui.banner state="bad" data-save-failed><strong>Nothing was saved. Check the fields marked below.</strong></x-ui.banner>
            @endif
            @unless($canManage)
                <x-ui.banner state="info">You can read this. Editing needs the Magento listing manage permission.</x-ui.banner>
            @endunless
        </x-slot:banners>
    @endif

    <form id="listing-form" method="POST" action="{{ route('ext.magento.listings.update', ['store' => $setting->id, 'productId' => $product->product_id]) }}" data-guard-unsaved data-save-mode="page" novalidate @if($failed) data-start-dirty @endif>
        <input type="hidden" name="back" value="{{ \App\Support\BackTo::safe(request('back'), '') }}">
        @csrf
        @method('PUT')
        <div class="pform pform--record pform--main-first chp-editor">
            <div class="pform__main">

                <section class="sheet" aria-labelledby="wl-content-title">
                    <div class="sheet__head"><h2 class="sheet__title" id="wl-content-title">Content on this store</h2></div>
                    <div class="stack">
                        <x-channel.field label="Name" for="wl-name" name="name">
                            <x-channel.input id="wl-name" name="name" :value="old('name', \App\Channels\Listings\ListingContent::editable($listing->name ?? null, (string) $product->name))" maxlength="255" :disabled="!$canManage" />
                        </x-channel.field>
                        @include('partials.channel-description-pick', [
                            'id' => 'wl-prefix', 'label' => 'Description prefix', 'name' => 'description_prefix_id',
                            'selected' => (int) old('description_prefix_id', $listing->description_prefix_id ?? 0),
                            'options' => $descriptionTemplates, 'canManage' => $canManage,
                        ])
                        @include('partials.channel-description-compose', [
                            'id' => 'wl-description', 'label' => 'Description', 'name' => 'description',
                            'value' => old('description', \App\Channels\Listings\ListingContent::editable($listing->description ?? null, (string) $coreDescription)),
                            'rich' => true, 'disabled' => !$canManage, 'rows' => 6, 'maxlength' => null,
                            'prefixFor' => 'wl-prefix', 'suffixFor' => 'wl-suffix',
                            'prefix' => $listing->description_prefix_id ?? null, 'suffix' => $listing->description_suffix_id ?? null,
                            'options' => $descriptionTemplates,
                        ])
                        @include('partials.channel-description-pick', [
                            'id' => 'wl-suffix', 'label' => 'Description suffix', 'name' => 'description_suffix_id',
                            'selected' => (int) old('description_suffix_id', $listing->description_suffix_id ?? 0),
                            'options' => $descriptionTemplates, 'canManage' => $canManage,
                        ])
                    </div>
                </section>

                @include('partials.channel-images-card', [
                    'anchor' => 'wl-images', 'storeName' => $storeName, 'tiles' => $tiles, 'catalogTiles' => $catalogTiles,
                    'fetchesOverWeb' => false,
                    'editable' => true, 'canManage' => $canManage, 'browseUrl' => $browseUrl,
                ])

                @include('partials.channel-video-card', [
                    'anchor' => 'wl-video', 'storeName' => $storeName,
                    'productId' => (int) $product->product_id,
                    'uploadUrl' => route('products.video.upload'),
                    'canManage' => $canManage,
                ] + \App\Channels\Listings\ListingVideo::cardData((int) $product->product_id, $listing ?? null))

                @include('partials.listing-variations-card', [
                    'title' => 'Variations on ' . $storeName, 'storeName' => $storeName, 'canManage' => $canManage,
                ])
            </div>

            <aside class="pform__side" aria-label="Status, price, category and parcel">
                @if($onStore || $listing?->live_checked_at || ! empty($catalogChange))
                <section class="sheet card" aria-labelledby="wl-status-title">
                    <div class="sheet__head"><h2 class="sheet__title" id="wl-status-title">On {{ $storeName }}</h2></div>
                    <div class="kvs">
                        @if($onStore)
                            <div class="kv"><span>Store product ID</span><span class="mono">{{ $link->magento_product_id }}</span></div>
                        @endif
                    </div>
                    @if($listing?->live_checked_at)
                        <p class="note note--after">Store status last read {{ $listing->live_checked_at->diffForHumans() }}.</p>
                    @endif
                    @if($catalogChange)
                        <div class="chp-card-act">@include('partials.catalog-change-button')</div>
                    @endif
                </section>
                @endif

                @include('partials.listing-price-card', [
                    'id' => 'wl', 'storeName' => $storeName, 'canManage' => $canManage,
                    'markupPercent' => $markupPercent, 'markupFixed' => $markupFixed,
                    'price' => $listing->price ?? null, 'corePrice' => $corePrice,
                    'pushPrice' => $pushPrice, 'hasVariations' => $hasVariations,
                ])

                <section class="sheet card" aria-labelledby="wl-category-title">
                    <div class="sheet__head"><h2 class="sheet__title" id="wl-category-title">Category on {{ $storeName }}</h2></div>
                    @php $pickedCategory = (int) old('magento_category_id', $shownCategoryId ?? 0); @endphp
                    @include('partials.category-tree-pick', [
                        'refreshUrl' => (! isset($canManage) || $canManage) ? route('ext.magento.listings.refresh_list', ['store' => \App\Channels\Listings\ListingStore::id('magento'), 'list' => 'categories']) : null,
                        'name' => 'magento_category_id',
                        'id' => 'wl-category',
                        'label' => 'Category',
                        'value' => $pickedCategory,
                        'valueLabel' => '',
                        'channel' => 'magento',
                        'storeId' => $setting->id,
                        'searchUrl' => route('ext.magento.listings.category_search', ['store' => $setting->id]),
                        'childrenUrl' => route('ext.magento.listings.category_children', ['store' => $setting->id]),
                        'pathUrl' => route('ext.magento.listings.category_path', ['store' => $setting->id]),
                        'canManage' => $canManage,
                        'required' => false,
                    ])
                </section>

                @include('partials.listing-parcel-card', [
                    'id' => 'wl', 'canManage' => $canManage, 'listing' => $listing, 'catalog' => $product,
                ])
            </aside>
        </div>
    </form>

    <x-channel.progress id="magento-listing-busy" title="Working" data-busy-overlay />

    @include('partials.channel-description-pick-modal', ['storeUrl' => route('ext.magento.description-templates.store', ['store' => $setting->id])])

    @if(!empty($catalogChange))
        @include('partials.catalog-change-panel', [
            'listing' => $listing,
            'storeLabel' => \App\Support\StoreLabel::of('Magento', $setting->store_name),
            'saveUrl' => route('ext.magento.listings.catalog_change_save', ['store' => $setting->id, 'productId' => $listing->product_id]),
            'ignoreUrl' => route('ext.magento.listings.catalog_change_ignore', ['store' => $setting->id, 'productId' => $listing->product_id]),
            'back' => request()->boolean('compare') ? \App\Support\BackTo::safe(request('back'), request()->getRequestUri()) : request()->getRequestUri(),
            'canManage' => $canManage,
        ])
    @endif
</x-channel.page>

@php
    $canManage = auth()->user()?->hasPermission('manage_tiktok/listing') ?? false;
    $canEditCatalog = auth()->user()?->hasPermission('manage_catalog/product') ?? false;
    $listed = (bool) $truth;
    [$statusLabel, $statusTone] = ($live && ($listingState ?? null))
        ? [$listingState->label(), $listingState->tone()]
        : [null, null];

    $corePrice = (float) $product->price;
    $missing = $readinessMissing;
    $coreDescription = (string) ($product->description ?? '');

    $backUrl = \App\Support\BackTo::safe(request('back'), route('ext.tiktok.products.index'));
    $catalogChange = ($listing?->exists) ? $listing->catalogChange() : [];
    $failed = $errors->any();
    $kitTone = ['success' => 'good', 'warning' => 'warn', 'danger' => 'bad', 'info' => 'info', 'neutral' => 'neutral'];
    $state = $listed
        ? ['label' => $statusLabel ?? ($liveError ? 'TikTok Shop did not answer' : 'Unknown'), 'tone' => $kitTone[$statusTone ?? 'neutral'] ?? 'neutral']
        : ['label' => 'Not on TikTok Shop', 'tone' => 'neutral'];
    $title = ($product->name ?? '') !== '' ? $product->name : 'Product ' . $product->product_id;
    $stamp = new \Illuminate\Support\HtmlString('<span>TikTok Shop</span><span aria-hidden="true">&middot;</span><span>SKU <span class="mono">' . e(($product->sku ?? '') !== '' ? $product->sku : 'none') . '</span></span>');
    $hasVerbs = $canManage && $listed && $live && in_array($live['status'] ?? null, ['ACTIVATE', 'SELLER_DEACTIVATED'], true);
@endphp
<x-channel.page :title="$title" :stamp="$stamp" :trail="[['Products', $backUrl]]">
    <x-slot:actions>
        @if($hasVerbs)
            <x-ui.row-menu label="More actions for this listing" id="listing-more">
                @if($live['status'] === 'ACTIVATE')
                    <form method="POST" action="{{ route('ext.tiktok.listings.toggle', $product->product_id) }}"
                          data-guard-stale data-confirm="Deactivate this product on TikTok Shop? Customers stop seeing it. It can be activated again at any time." data-confirm-label="Deactivate">
                        @csrf
                        <input type="hidden" name="action" value="deactivate">
                        <x-ui.menu-item type="submit" icon="eye">Deactivate on TikTok Shop</x-ui.menu-item>
                    </form>
                @elseif($live['status'] === 'SELLER_DEACTIVATED')
                    <form method="POST" action="{{ route('ext.tiktok.listings.toggle', $product->product_id) }}"
                          data-guard-stale data-confirm="Activate this product on TikTok Shop? Customers see it again once TikTok applies it." data-confirm-label="Activate">
                        @csrf
                        <input type="hidden" name="action" value="activate">
                        <x-ui.menu-item type="submit" icon="eye">Activate on TikTok Shop</x-ui.menu-item>
                    </form>
                @endif
            </x-ui.row-menu>
        @endif
        @if($canManage)
            <x-ui.button type="submit" form="listing-form">Save listing</x-ui.button>
            <x-ui.button type="submit" form="listing-form" name="push_after" value="1" variant="primary">Save and push to TikTok Shop</x-ui.button>
        @else
            <x-ui.button :href="$backUrl">Back</x-ui.button>
        @endif
    </x-slot:actions>
    @if($canManage)
        <x-slot:savebar>
            @include('partials.listing-savebar', ['form' => 'listing-form', 'push' => 'Save and push to TikTok Shop'])
        </x-slot:savebar>
    @endif
    @if($failed || ! $canManage)
        <x-slot:banners>
            @if($failed)
                <x-ui.banner state="bad" data-save-failed><strong>Nothing was saved. Check the fields marked below.</strong></x-ui.banner>
            @endif
            @unless($canManage)
                <x-ui.banner state="info">You can read this. Editing needs the TikTok manage permission.</x-ui.banner>
            @endunless
        </x-slot:banners>
    @endif

    <form id="listing-form" method="POST" action="{{ route('ext.tiktok.listings.update', $product->product_id) }}" data-guard-unsaved data-save-mode="page" novalidate @if($failed) data-start-dirty @endif>
        <input type="hidden" name="back" value="{{ \App\Support\BackTo::safe(request('back'), '') }}">
        @csrf
        @method('PUT')
        <div class="pform pform--record pform--main-first chp-editor">
            <div class="pform__main">

                <section class="sheet" aria-labelledby="tl-content-title">
                    <div class="sheet__head"><h2 class="sheet__title" id="tl-content-title">Content on this channel</h2></div>
                    <div class="stack">
                        <x-channel.field label="Title" for="tl-title" name="title">
                            <x-channel.input id="tl-title" name="title" :value="old('title', \App\Channels\Listings\ListingContent::editable($listing->title ?? null, (string) $product->name))" maxlength="255" :disabled="!$canManage" />
                        </x-channel.field>
                        @include('partials.channel-description-pick', [
                            'id' => 'tl-prefix', 'label' => 'Description prefix', 'name' => 'description_prefix_id',
                            'selected' => (int) old('description_prefix_id', $listing->description_prefix_id ?? 0),
                            'options' => $descriptionTemplates, 'canManage' => $canManage,
                        ])
                        @include('partials.channel-description-compose', [
                            'id' => 'tl-description', 'label' => 'Description', 'name' => 'description',
                            'value' => old('description', \App\Channels\Listings\ListingContent::editable($listing->description ?? null, (string) $coreDescription)),
                            'rich' => true, 'disabled' => !$canManage, 'rows' => 6, 'maxlength' => null,
                            'prefixFor' => 'tl-prefix', 'suffixFor' => 'tl-suffix',
                            'prefix' => $listing->description_prefix_id ?? null, 'suffix' => $listing->description_suffix_id ?? null,
                            'options' => $descriptionTemplates,
                        ])
                        @include('partials.channel-description-pick', [
                            'id' => 'tl-suffix', 'label' => 'Description suffix', 'name' => 'description_suffix_id',
                            'selected' => (int) old('description_suffix_id', $listing->description_suffix_id ?? 0),
                            'options' => $descriptionTemplates, 'canManage' => $canManage,
                        ])
                    </div>
                </section>

                <section class="sheet"
                         id="tl-attributes"
                         data-attributes-fetch
                         data-attributes-url="{{ route('ext.tiktok.attributes.fetch') }}"
                         data-attributes-field="tiktok_category_id"
                         data-attributes-source="#tl-category-value"
                         aria-labelledby="tl-attributes-title"
                         @if(empty($attrRows) && !$attrTemplate) hidden @endif>
                    <div class="sheet__head">
                        <h2 class="sheet__title" id="tl-attributes-title">Category attributes <x-channel.help label="About the attributes">What TikTok Shop asks for this category. Answers are saved with the listing and go with every push; TikTok refuses a push without the required ones.</x-channel.help></h2>
                    </div>
                    <div data-attributes-target>
                        @include('ext-tiktok::listings._attributes', [
                            'rows' => $attrRows, 'saved' => $savedAttributes, 'template' => $attrTemplate, 'canManage' => $canManage,
                        ])
                    </div>
                </section>

                @include('partials.channel-images-card', [
                    'anchor' => 'tl-images', 'storeName' => 'TikTok Shop', 'tiles' => $tiles, 'catalogTiles' => $catalogTiles,
                    'fetchesOverWeb' => false,
                    'editable' => true, 'canManage' => $canManage, 'browseUrl' => $browseUrl,
                ])

                @include('partials.channel-video-card', [
                    'anchor' => 'tl-video', 'storeName' => 'TikTok Shop',
                    'productId' => (int) $product->product_id,
                    'uploadUrl' => route('products.video.upload'),
                    'canManage' => $canManage,
                ] + \App\Channels\Listings\ListingVideo::cardData((int) $product->product_id, $listing ?? null))

                @include('partials.listing-variations-card', [
                    'title' => 'Variations on TikTok Shop', 'storeName' => 'TikTok Shop', 'canManage' => $canManage,
                ])
            </div>

            <aside class="pform__side" aria-label="Status, price, category and parcel">
                @if($listed || ! empty($catalogChange))
                <section class="sheet card" aria-labelledby="tl-status-title">
                    <div class="sheet__head"><h2 class="sheet__title" id="tl-status-title">On TikTok Shop</h2></div>
                    <div class="kvs">
                        @if($listed)
                            <div class="kv"><span>TikTok product ID</span><span class="mono">{{ $truth->tiktok_product_id }}</span></div>
                        @endif
                    </div>
                    @if($catalogChange)
                        <div class="chp-card-act">@include('partials.catalog-change-button')</div>
                    @endif
                </section>
                @endif

                @include('partials.listing-price-card', [
                    'id' => 'tl', 'storeName' => 'TikTok Shop', 'canManage' => $canManage,
                    'markupPercent' => $shown->markup_percent, 'markupFixed' => $shown->markup_fixed,
                    'price' => $listing->price ?? null, 'corePrice' => $corePrice,
                    'pushPrice' => $pushPrice, 'hasVariations' => $hasVariations,
                ])

                <section class="sheet card" id="tl-category-section" aria-labelledby="tl-category-title">
                    <div class="sheet__head"><h2 class="sheet__title" id="tl-category-title">Category and brand</h2></div>
                    <div class="stack">
                        @include('partials.category-tree-pick', [
                            'refreshUrl' => (! isset($canManage) || $canManage) ? route('ext.tiktok.listings.refresh_list', ['store' => \App\Channels\Listings\ListingStore::id('tiktok'), 'list' => 'categories']) : null,
                            'name' => 'tiktok_category_id',
                            'id' => 'tl-category',
                            'label' => 'TikTok category',
                            'value' => (int) old('tiktok_category_id', $shown->tiktok_category_id ?? 0),
                            'valueLabel' => $category ? $category->name : '',
                            'channel' => 'tiktok',
                            'storeId' => 0,
                            'searchUrl' => route('ext.tiktok.products.searchCategories'),
                            'childrenUrl' => route('ext.tiktok.products.category_children'),
                            'pathUrl' => route('ext.tiktok.products.category_path'),
                            'canManage' => $canManage,
                            'required' => true,
                            'requiredWord' => 'Pick a TikTok category from the list.',
                        ])
                        <x-channel.field label="Brand" for="tl-brand" name="brand_id" hint="TikTok Shop's own brand list, searched by name. Leave it empty for no brand.">
                            <div class="gf-combo" data-category-combo data-combo-mode="remote" data-combo-plain-label
                                 data-combo-search-url="{{ route('ext.tiktok.products.brandsSearch') }}"
                                 data-combo-extra-param="category_id" data-combo-extra-source="#tl-category-value">
                                <div class="gf-combo__field">
                                    <input type="hidden" name="brand_id" data-combo-value value="{{ old('brand_id', $listing->brand_id ?? '') }}">
                                    <input type="hidden" name="brand_name" value="{{ old('brand_name', $listing->brand_name ?? '') }}" data-combo-label-store>
                                    <x-channel.input id="tl-brand" type="search" autocomplete="off" data-combo-input
                                                value="{{ old('brand_name', $listing->brand_name ?? '') }}"
                                                placeholder="Type to search TikTok brands" :disabled="!$canManage" />
                                    <div class="gf-combo__results" data-combo-results role="listbox" aria-label="TikTok brands" hidden></div>
                                </div>
                            </div>
                        </x-channel.field>
                    </div>
                </section>

                @include('partials.listing-parcel-card', [
                    'id' => 'tl', 'canManage' => $canManage, 'listing' => $listing, 'catalog' => $product,
                ])
            </aside>
        </div>
    </form>

    @include('partials.channel-description-pick-modal', ['storeUrl' => route('ext.tiktok.description-templates.store', ['store' => $storeId])])

    @if(!empty($catalogChange))
        @include('partials.catalog-change-panel', [
            'listing' => $listing,
            'storeLabel' => \App\Support\StoreLabel::of('TikTok', \Extensions\TikTok\Models\TikTokStore::query()->find($listing->store_id)?->store_name),
            'saveUrl' => route('ext.tiktok.listings.catalog_change_save', $listing->product_id),
            'ignoreUrl' => route('ext.tiktok.listings.catalog_change_ignore', $listing->product_id),
            'back' => request()->boolean('compare') ? \App\Support\BackTo::safe(request('back'), request()->getRequestUri()) : request()->getRequestUri(),
            'canManage' => $canManage,
        ])
    @endif
</x-channel.page>

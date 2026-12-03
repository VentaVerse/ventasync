@php
    $canManage = auth()->user()?->hasPermission('manage_shopee/product') ?? false;
    $canEditCatalog = auth()->user()?->hasPermission('manage_catalog/product') ?? false;

    $corePrice = (float) $product->price;
    $pushPrice = $shown->itemPriceFor($corePrice, $hasVariations);

    $selectedCategoryId = (int) old('shopee_category_id', $shown->shopee_category_id ?? 0);
    $oldLogisticIds = old('logistic_ids');
    $savedLogisticIds = array_map('intval', $shown->logistic_ids ?? []);

    $coreDescription = \App\Support\Catalog\DescriptionText::of((string) ($product->description ?? ''));

    $missing = $readinessMissing;
    $backUrl = \App\Support\BackTo::safe(request('back'), route('ext.shopee.products.index'));
    $catalogChange = ($listing && $listing->exists) ? $listing->catalogChange() : [];
    $failed = $errors->any();
    $liveUrl = $link ? \Extensions\Shopee\Models\ShopeeStore::publicListingUrl($link->shopee_item_id) : null;
    $title = $product->name !== '' ? $product->name : 'Product ' . $product->product_id;
    $stamp = new \Illuminate\Support\HtmlString('<span>Shopee</span><span aria-hidden="true">&middot;</span><span>SKU <span class="mono">' . e($product->sku !== '' && $product->sku !== null ? $product->sku : 'none') . '</span></span>');
    $hasVerbs = $canManage && $link;
@endphp
<x-channel.page :title="$title" :stamp="$stamp" :trail="[['Products', $backUrl]]">
    <x-slot:actions>
        @if($hasVerbs)
            <x-ui.row-menu label="More actions for this listing" id="listing-more">
                @if($live && $live['item_status'] === 'NORMAL')
                    <form method="POST" action="{{ route('ext.shopee.listings.toggle', $product->product_id) }}"
                          data-confirm="Delist this item from Shopee? Customers stop seeing it immediately. It stays here and can be published again at any time." data-confirm-label="Unlist">
                        @csrf
                        <input type="hidden" name="action" value="unlist">
                        <x-ui.menu-item type="submit" icon="eye">Delist from Shopee</x-ui.menu-item>
                    </form>
                @elseif($live && $live['item_status'] === 'UNLIST')
                    <form method="POST" action="{{ route('ext.shopee.listings.toggle', $product->product_id) }}"
                          data-confirm="Publish this item on Shopee? Customers see it again immediately." data-confirm-label="Relist">
                        @csrf
                        <input type="hidden" name="action" value="list">
                        <x-ui.menu-item type="submit" icon="eye">Publish on Shopee</x-ui.menu-item>
                    </form>
                @endif
                @if(($coverage['missing'] ?? collect())->isNotEmpty())
                    <form method="POST" action="{{ route('ext.shopee.listings.push_missing_variations', $product->product_id) }}" data-slow-action
                          data-guard-stale data-confirm="Add the missing variations to the live Shopee listing? What is already live is not touched; new tier options are appended and the new variations go up priced by this listing's rule." data-confirm-label="Add variations">
                        @csrf
                        <x-ui.menu-item type="submit" icon="plus">Push missing variations</x-ui.menu-item>
                    </form>
                @endif
                <form method="POST" action="{{ route('ext.shopee.listings.reread_variations', $product->product_id) }}" data-slow-action>
                    @csrf
                    <x-ui.menu-item type="submit" icon="history">Re-read variations from Shopee</x-ui.menu-item>
                </form>
            </x-ui.row-menu>
        @endif
        @if($canManage)
            <x-ui.button type="submit" form="listing-form">Save listing</x-ui.button>
            <x-ui.button type="submit" form="listing-form" name="push_after" value="1" variant="primary">Save and push to Shopee</x-ui.button>
        @else
            <x-ui.button :href="$backUrl">Back</x-ui.button>
        @endif
    </x-slot:actions>
    @if($canManage)
        <x-slot:savebar>
            @include('partials.listing-savebar', ['form' => 'listing-form', 'push' => 'Save and push to Shopee'])
        </x-slot:savebar>
    @endif
    @if($failed || ! $canManage)
        <x-slot:banners>
            @if($failed)
                <x-ui.banner state="bad" data-save-failed><strong>Nothing was saved. Check the fields marked below.</strong></x-ui.banner>
            @endif
            @unless($canManage)
                <x-ui.banner state="info">You can read this. Editing needs the Shopee manage permission.</x-ui.banner>
            @endunless
        </x-slot:banners>
    @endif

    <form id="listing-form" method="POST" action="{{ route('ext.shopee.listings.update', $product->product_id) }}" data-guard-unsaved data-save-mode="page" novalidate @if($failed) data-start-dirty @endif>
        <input type="hidden" name="back" value="{{ \App\Support\BackTo::safe(request('back'), '') }}">
        @csrf
        <div class="pform pform--record pform--main-first chp-editor">
            <div class="pform__main">

                <section class="sheet" aria-labelledby="sl-content-title">
                    <div class="sheet__head"><h2 class="sheet__title" id="sl-content-title">Content on this channel</h2></div>
                    <div class="stack">
                        <x-channel.field label="Title" for="sl-name" name="item_name">
                            <x-channel.input id="sl-name" name="item_name" maxlength="255"
                                        :value="old('item_name', \App\Channels\Listings\ListingContent::editable($listing->item_name ?? null, (string) $product->name))"
                                        :disabled="!$canManage" />
                        </x-channel.field>
                        @include('partials.channel-description-pick', [
                            'id' => 'sl-prefix', 'label' => 'Description prefix', 'name' => 'description_prefix_id',
                            'selected' => (int) old('description_prefix_id', $listing->description_prefix_id ?? 0),
                            'options' => $descriptionTemplates, 'canManage' => $canManage,
                        ])
                        @include('partials.channel-description-compose', [
                            'id' => 'sl-description', 'label' => 'Description', 'name' => 'description',
                            'value' => old('description', \App\Channels\Listings\ListingContent::editable($listing->description ?? null, (string) $coreDescription)),
                            'rich' => true, 'disabled' => !$canManage, 'rows' => 6, 'maxlength' => null,
                            'prefixFor' => 'sl-prefix', 'suffixFor' => 'sl-suffix',
                            'prefix' => $listing->description_prefix_id ?? null, 'suffix' => $listing->description_suffix_id ?? null,
                            'options' => $descriptionTemplates,
                        ])
                        @include('partials.channel-description-pick', [
                            'id' => 'sl-suffix', 'label' => 'Description suffix', 'name' => 'description_suffix_id',
                            'selected' => (int) old('description_suffix_id', $listing->description_suffix_id ?? 0),
                            'options' => $descriptionTemplates, 'canManage' => $canManage,
                        ])
                    </div>
                </section>

                <section class="sheet"
                         data-attributes-fetch
                         data-attributes-url="{{ route('ext.shopee.attributes.fetch') }}"
                         data-attributes-field="shopee_category_id"
                         id="sl-attributes"
                         data-attributes-source="#sl-category-value"
                         aria-labelledby="sl-attributes-title"
                         @if(empty($attrRows) && !$attrTemplate) hidden @endif>
                    <div class="sheet__head">
                        <h2 class="sheet__title" id="sl-attributes-title">Category attributes <x-channel.help label="About the attributes">What Shopee asks for this category. Answers are saved with the listing and go with every push. Required ones block nothing here, but Shopee refuses a push without them.</x-channel.help></h2>
                    </div>
                    <div data-attributes-target>
                        @include('ext-shopee::listings._attributes', [
                            'attributes' => $attrRows,
                            'saved' => $savedAttributes,
                            'template' => $attrTemplate,
                            'canManage' => $canManage,
                        ])
                    </div>
                </section>

                @include('partials.channel-images-card', [
                    'anchor' => 'sl-images', 'storeName' => 'Shopee', 'tiles' => $tiles, 'catalogTiles' => $catalogTiles,
                    'fetchesOverWeb' => false,
                    'editable' => true, 'canManage' => $canManage, 'browseUrl' => $browseUrl,
                ])

                @include('partials.channel-video-card', [
                    'anchor' => 'sl-video', 'storeName' => 'Shopee',
                    'productId' => (int) $product->product_id,
                    'uploadUrl' => route('products.video.upload'),
                    'canManage' => $canManage,
                ] + \App\Channels\Listings\ListingVideo::cardData((int) $product->product_id, $listing ?? null))

                @include('partials.listing-variations-card', [
                    'title' => 'Variations on Shopee', 'storeName' => 'Shopee', 'canManage' => $canManage,
                ])
            </div>

            <aside class="pform__side" aria-label="Status, price, category, parcel and couriers">
                @if($link || ! empty($catalogChange))
                <section class="sheet card" aria-labelledby="sl-status-title">
                    <div class="sheet__head"><h2 class="sheet__title" id="sl-status-title">On Shopee</h2></div>
                    <div class="kvs">
                        @if($link)
                            <div class="kv"><span>Item ID</span><span>
                                @if($liveUrl)
                                    <a class="link mono" href="{{ $liveUrl }}" target="_blank" rel="noopener">{{ $link->shopee_item_id }}<span class="sr-only"> (opens Shopee in a new tab)</span></a>
                                @else
                                    <span class="mono">{{ $link->shopee_item_id }}</span>
                                @endif
                            </span></div>
                        @endif
                    </div>
                    @if($catalogChange)
                        <div class="chp-card-act">@include('partials.catalog-change-button')</div>
                    @endif
                </section>
                @endif

                @include('partials.listing-price-card', [
                    'id' => 'sl', 'storeName' => 'Shopee', 'canManage' => $canManage,
                    'markupPercent' => $shown->markup_percent, 'markupFixed' => $shown->markup_fixed,
                    'price' => $hasVariations ? null : ($listing->price ?? null),
                    'corePrice' => $corePrice, 'pushPrice' => $pushPrice, 'hasVariations' => $hasVariations,
                ])

                <section class="sheet card" id="sl-category-section" aria-labelledby="sl-category-title">
                    <div class="sheet__head"><h2 class="sheet__title" id="sl-category-title">Category and brand</h2></div>
                    <div class="stack">
                        @include('partials.category-tree-pick', [
                            'refreshUrl' => (! isset($canManage) || $canManage) ? route('ext.shopee.listings.refresh_list', ['store' => \App\Channels\Listings\ListingStore::id('shopee'), 'list' => 'categories']) : null,
                            'name' => 'shopee_category_id',
                            'id' => 'sl-category',
                            'label' => 'Shopee category',
                            'value' => $selectedCategoryId,
                            'valueLabel' => '',
                            'channel' => 'shopee',
                            'storeId' => 0,
                            'searchUrl' => route('ext.shopee.categories.search'),
                            'childrenUrl' => route('ext.shopee.products.category_children'),
                            'pathUrl' => route('ext.shopee.products.category_path'),
                            'canManage' => $canManage,
                            'required' => true,
                            'requiredWord' => 'Pick a Shopee category from the list.',
                        ])
                        @php
                            $slBrandId = (int) old('shopee_brand_id', $shown->shopee_brand_id ?? 0);
                            $slBrandName = $slBrandId > 0
                                ? (string) (optional($initialBrands->firstWhere('brand_id', $slBrandId))->name ?? '')
                                : '';
                        @endphp
                        <x-channel.field label="Brand" for="sl-brand" name="shopee_brand_id"
                                    hint="Only brands Shopee registers for the chosen category are offered. Leave it empty for No brand.">
                            <div class="gf-combo"
                                 data-category-combo
                                 data-combo-mode="remote"
                                 data-combo-plain-label
                                 data-combo-search-url="{{ route('ext.shopee.brands.search') }}"
                                 data-combo-extra-param="category_id"
                                 data-combo-extra-source="#sl-category-value"
                                 data-combo-extra-empty="Pick a category first. Every brand list belongs to one."
                                 data-combo-warm>
                                <div class="gf-combo__field">
                                    <input type="hidden" name="shopee_brand_id" data-combo-value
                                           value="{{ $slBrandId > 0 ? $slBrandId : '' }}">
                                    <x-channel.input id="sl-brand" type="search" autocomplete="off"
                                                data-combo-input
                                                value="{{ $slBrandName }}"
                                                placeholder="Type to search this category's brands"
                                                :disabled="!$canManage" />
                                    <div class="gf-combo__results" data-combo-results role="listbox"
                                         aria-label="Shopee brands" hidden></div>
                                    <div class="gf-combo__progress" data-combo-progress role="status" aria-live="polite" hidden>
                                        <span class="gf-combo__bar" aria-hidden="true"></span>
                                        <span data-combo-progress-text></span>
                                    </div>
                                </div>
                            </div>
                        </x-channel.field>
                    </div>
                </section>

                @include('partials.listing-parcel-card', [
                    'id' => 'sl', 'canManage' => $canManage, 'listing' => $listing, 'catalog' => $product,
                    'weightMin' => '0.01',
                ])

                <section class="sheet card" id="sl-only" aria-labelledby="sl-only-title">
                    <div class="sheet__head"><h2 class="sheet__title" id="sl-only-title">Only on Shopee</h2></div>
                    @php
                        $courierPicked = is_array($oldLogisticIds) ? array_map('intval', $oldLogisticIds) : array_map('intval', $savedLogisticIds);
                    @endphp
                    @include('ext-shopee::listings._couriers', [
                        'id' => 'sl-couriers',
                        'logistics' => $logistics ?? [],
                        'selected' => $courierPicked,
                        'canManage' => $canManage,
                        'required' => true,
                        'refreshUrl' => $canManage ? route('ext.shopee.listings.refresh_list', ['store' => \App\Channels\Listings\ListingStore::id('shopee'), 'list' => 'couriers']) : null,
                    ])
                </section>
            </aside>
        </div>
    </form>

    @include('partials.channel-description-pick-modal', ['storeUrl' => route('ext.shopee.description-templates.store', ['store' => $storeId])])

    @if(!empty($catalogChange))
        @include('catalog.products.partials.wysiwyg')
        @include('partials.catalog-change-panel', [
            'listing' => $listing,
            'storeLabel' => \App\Support\StoreLabel::of('Shopee', \Extensions\Shopee\Models\ShopeeStore::query()->find($listing->store_id)?->store_name),
            'saveUrl' => route('ext.shopee.listings.catalog_change_save', $listing->product_id),
            'ignoreUrl' => route('ext.shopee.listings.catalog_change_ignore', $listing->product_id),
            'back' => request()->boolean('compare') ? \App\Support\BackTo::safe(request('back'), request()->getRequestUri()) : request()->getRequestUri(),
            'canManage' => $canManage,
        ])
    @endif
</x-channel.page>

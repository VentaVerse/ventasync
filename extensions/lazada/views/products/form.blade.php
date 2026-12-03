@php
    $effectiveFixed = old('markup_fixed', $listing->markup_fixed);
    $effectivePercent = old('markup_percent', $listing->markup_percent);

    $noBrand = old('no_brand');
    if ($noBrand === null) {
        $brandOverrideShown = $effectiveBrandOverride ?? $listing->brand_name_override;
        $noBrand = (!empty($brandOverrideShown)
            && strtolower(trim((string) $brandOverrideShown)) === 'no brand') ? 1 : 0;
    }
    $noBrand = (int) $noBrand;

    $brandId = old('brand_id', $effectiveBrandId ?? $listing->brand_id);
    $brandName = $noBrand ? 'No Brand' : (old('brand_name') ?? ($selectedBrandName ?? ''));

    $productName = ($productRow->name ?? null)
        ? html_entity_decode((string) $productRow->name, ENT_QUOTES | ENT_HTML5, 'UTF-8')
        : '';
    $basePrice = isset($productRow->price) ? (float) $productRow->price : null;

    $hasVariations = ($variants ?? collect())->count() > 0;
    $pushPrice = \Extensions\Lazada\Services\Lazada\LazadaPushPayload::computeFinalPrice(
        $hasVariations
            ? (float) $basePrice
            : \Extensions\Lazada\Services\Lazada\LazadaPushPayload::startingPrice($listing, (float) $basePrice),
        is_numeric($effectiveFixed) ? (float) $effectiveFixed : null,
        is_numeric($effectivePercent) ? (float) $effectivePercent : null
    );

    $coreDescription = (string) ($productRow->description ?? '');

    $jsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;
    $catalogFieldValues = $productRow ? [
        'name'             => (string) ($productRow->name ?? ''),
        'description'      => $productRow->description
            ? strip_tags(html_entity_decode((string) $productRow->description, ENT_QUOTES | ENT_HTML5, 'UTF-8'))
            : '',
        'meta_title'       => (string) ($productRow->meta_title ?? ''),
        'meta_description' => (string) ($productRow->meta_description ?? ''),
        'sku'              => (string) ($productRow->sku ?? ''),
        'upc'              => (string) ($productRow->upc ?? ''),
        'ean'              => (string) ($productRow->ean ?? ''),
        'jan'              => (string) ($productRow->jan ?? ''),
        'isbn'             => (string) ($productRow->isbn ?? ''),
        'mpn'              => (string) ($productRow->mpn ?? ''),
        'weight'           => (string) ($productRow->weight ?? ''),
        'length'           => (string) ($productRow->length ?? ''),
        'width'            => (string) ($productRow->width ?? ''),
        'height'           => (string) ($productRow->height ?? ''),
        'price'            => (string) ($productRow->price ?? ''),
        'quantity'         => (string) ($productRow->quantity ?? ''),
    ] : [];

    $canManage = true;
    $backUrl = \App\Support\BackTo::safe(request('back'), route('ext.lazada.products.index'));
    $catalogChange = $listing->catalogChange();
    $failed = $errors->any();
    $lzLinked = !empty($listing->lazada_item_id);
    $kitTone = ['success' => 'good', 'warning' => 'warn', 'danger' => 'bad', 'info' => 'info', 'neutral' => 'neutral'];
    $lzState = $lzLinked
        ? ['label' => ($listingState ?? null) ? $listingState->label() : (($liveError ?? null) !== null ? 'Lazada did not answer' : 'Unknown'),
           'tone' => $kitTone[($listingState ?? null) ? $listingState->tone() : 'neutral'] ?? 'neutral']
        : ['label' => 'Not on Lazada', 'tone' => 'neutral'];
    $title = $productName !== '' ? $productName : 'Listing ' . $listing->id;
    $stamp = new \Illuminate\Support\HtmlString('<span>Lazada</span>'
        . ($listing->product_id ? '<span aria-hidden="true">&middot;</span><span>Master Catalog product <a class="link mono" href="' . e(route('products.edit', $listing->product_id)) . '">' . e((string) $listing->product_id) . '</a></span>' : ''));
    $hasVerbs = $lzLinked && ($live ?? null) !== null && in_array(($live['status'] ?? ''), ['active', 'inactive'], true);
@endphp
<x-channel.page :title="$title" :stamp="$stamp" :trail="[['Products', $backUrl]]">
    <x-slot:actions>
        @if($hasVerbs)
            <x-ui.row-menu label="More actions for this listing" id="listing-more">
                @if(($live['status'] ?? '') === 'active')
                    <form method="POST" action="{{ route('ext.lazada.listings.toggle', $listing->product_id) }}"
                          data-guard-stale data-confirm="Deactivate this item on Lazada? Customers stop seeing it immediately. It stays here and can be activated again." data-confirm-label="Deactivate">
                        @csrf
                        <input type="hidden" name="action" value="deactivate">
                        <x-ui.menu-item type="submit" icon="eye">Deactivate on Lazada</x-ui.menu-item>
                    </form>
                @elseif(($live['status'] ?? '') === 'inactive')
                    <form method="POST" action="{{ route('ext.lazada.listings.toggle', $listing->product_id) }}"
                          data-guard-stale data-confirm="Activate this item on Lazada? Customers see it again once Lazada applies it." data-confirm-label="Activate">
                        @csrf
                        <input type="hidden" name="action" value="activate">
                        <x-ui.menu-item type="submit" icon="eye">Activate on Lazada</x-ui.menu-item>
                    </form>
                @endif
            </x-ui.row-menu>
        @endif
        <x-ui.button type="submit" form="lazada-listing">Save listing</x-ui.button>
        <x-ui.button type="submit" form="lazada-listing" name="push" value="1" variant="primary">Save and push to Lazada</x-ui.button>
    </x-slot:actions>
    <x-slot:savebar>
        @include('partials.listing-savebar', ['form' => 'lazada-listing', 'push' => 'Save and push to Lazada', 'pushName' => 'push'])
    </x-slot:savebar>
    @if($failed)
        <x-slot:banners>
            <x-ui.banner state="bad" data-save-failed><strong>Nothing was saved. Check the fields marked below.</strong></x-ui.banner>
        </x-slot:banners>
    @endif

    <form id="lazada-listing" method="POST"
          action="{{ route('ext.lazada.products.update', $listing->product_id) }}"
          data-slow-action="push" data-guard-unsaved data-save-mode="page" novalidate @if($failed) data-start-dirty @endif>
        @csrf
        @method('PUT')
        <input type="hidden" name="back" value="{{ \App\Support\BackTo::safe(request('back'), '') }}">

        <div class="pform pform--record pform--main-first chp-editor">
            <div class="pform__main">
                <section class="sheet" aria-labelledby="lz-content-title">
                    <div class="sheet__head"><h2 class="sheet__title" id="lz-content-title">Content on this channel</h2></div>
                    <div class="stack">
                        <x-channel.field label="Title" for="lz-item-name" name="item_name">
                            <x-channel.input id="lz-item-name" name="item_name" maxlength="255"
                                        :value="old('item_name', \App\Channels\Listings\ListingContent::editable($listing->item_name ?? null, (string) $productName))" />
                        </x-channel.field>
                        @include('partials.channel-description-pick', [
                            'id' => 'lz-prefix', 'label' => 'Description prefix', 'name' => 'description_prefix_id',
                            'selected' => (int) old('description_prefix_id', $listing->description_prefix_id ?? 0),
                            'options' => $descriptionTemplates, 'canManage' => true,
                        ])
                        @include('partials.channel-description-compose', [
                            'id' => 'lz-description', 'label' => 'Description', 'name' => 'description',
                            'value' => old('description', \App\Channels\Listings\ListingContent::editable($listing->description ?? null, (string) $coreDescription)),
                            'rich' => true, 'disabled' => false, 'rows' => 6, 'maxlength' => 20000,
                            'prefixFor' => 'lz-prefix', 'suffixFor' => 'lz-suffix',
                            'prefix' => $listing->description_prefix_id ?? null, 'suffix' => $listing->description_suffix_id ?? null,
                            'options' => $descriptionTemplates,
                        ])
                        @include('partials.channel-description-pick', [
                            'id' => 'lz-suffix', 'label' => 'Description suffix', 'name' => 'description_suffix_id',
                            'selected' => (int) old('description_suffix_id', $listing->description_suffix_id ?? 0),
                            'options' => $descriptionTemplates, 'canManage' => true,
                        ])
                    </div>
                </section>

                <section class="sheet"
                         id="lz-attributes"
                         data-attributes-fetch
                         data-attributes-url="{{ route('ext.lazada.products.attributes_fetch', $listing->product_id) }}"
                         data-attributes-field="primary_category_id"
                         data-attributes-source="#lazada-listing [data-combo-value]"
                         data-attributes-reread-button="[data-attributes-reread]"
                         data-attributes-read-at="[data-template-read-at]"
                         data-attributes-empty="Pick a Lazada category above and its attributes appear here."
                         aria-labelledby="lz-attributes-title"
                         @if(!$template && $listing->primary_category_id) data-attributes-autoload @endif>
                    <div class="sheet__head"><h2 class="sheet__title" id="lz-attributes-title">Category attributes</h2></div>
                    <div data-attributes-target data-savebar-part="attributes">
                        @if(empty($listing->primary_category_id))
                            <p class="note chp-note">Pick a Lazada category above and its attributes appear here.</p>
                        @elseif(!$template)
                            <p class="note chp-note">Reading this category's attributes from Lazada.</p>
                        @else
                            @include('ext-lazada::products._attributes', [
                                'template' => $template,
                                'attributes' => $attributes,
                                'saved' => $saved,
                                'suggested' => $suggested,
                                'productOwnAttrs' => $productOwnAttrs,
                                'catalogSourceFields' => $catalogSourceFields,
                            ])
                        @endif
                    </div>
                </section>

                <script type="application/json" data-catalog-fields>{!! json_encode($catalogFieldValues, $jsonFlags) !!}</script>

                @include('partials.channel-images-card', [
                    'anchor' => 'lz-images', 'storeName' => 'Lazada', 'tiles' => $tiles, 'catalogTiles' => $catalogTiles,
                    'fetchesOverWeb' => false,
                    'editable' => true, 'canManage' => true, 'browseUrl' => $browseUrl,
                ])

                @include('partials.channel-video-card', [
                    'anchor' => 'lz-video', 'storeName' => 'Lazada',
                    'productId' => (int) $listing->product_id,
                    'uploadUrl' => route('products.video.upload'),
                    'canManage' => true,
                ] + \App\Channels\Listings\ListingVideo::cardData((int) $listing->product_id, $listing ?? null))

                @include('partials.listing-variations-card', [
                    'title' => 'Variations on Lazada', 'storeName' => 'Lazada', 'canManage' => true,
                ])
            </div>

            <aside class="pform__side" aria-label="Status, price, category, brand and parcel">
                <section class="sheet card" aria-labelledby="lz-status-title">
                    <div class="sheet__head"><h2 class="sheet__title" id="lz-status-title">On Lazada</h2></div>
                    @if(!empty($productRow))
                        @php
                            $summaryParts = [];
                            if (!empty($productRow->sku)) $summaryParts[] = 'SKU ' . $productRow->sku;
                            if ($basePrice !== null) $summaryParts[] = \App\Support\Money::base($basePrice);
                        @endphp
                        <div class="pname lz-summary">
                            @if(!empty($productImageUrl))
                                <img class="thumb" src="{{ $productImageUrl }}" alt="" loading="lazy" decoding="async" width="36" height="36">
                            @else
                                <span class="thumb thumb--none" aria-hidden="true"><x-ui.icon name="image" /></span>
                            @endif
                            <span class="pname__text">
                                <span class="pname__name">{{ $productName !== '' ? $productName : 'Unnamed product' }}</span>
                                <span class="pname__sub"><span class="mono">{{ $summaryParts ? implode(' / ', $summaryParts) : 'No identifiers set' }}</span></span>
                            </span>
                        </div>
                    @endif
                    <div class="kvs">
                        @if($lzLinked)
                            <div class="kv"><span>Item ID</span><span class="mono">{{ $listing->lazada_item_id }}</span></div>
                        @endif
                    </div>
                    @if($catalogChange)
                        <div class="chp-card-act">@include('partials.catalog-change-button')</div>
                    @endif
                </section>

                @include('partials.listing-price-card', [
                    'id' => 'lz', 'storeName' => 'Lazada', 'canManage' => true,
                    'markupPercent' => $effectivePercent, 'markupFixed' => $effectiveFixed,
                    'price' => $listing->price, 'corePrice' => (float) $basePrice,
                    'pushPrice' => $pushPrice, 'hasVariations' => $hasVariations,
                ])

                <section class="sheet card" id="lz-category-section" aria-labelledby="lz-category-title">
                    <div class="sheet__head"><h2 class="sheet__title" id="lz-category-title">Category and brand</h2></div>
                    <div class="stack">
                        @include('partials.category-tree-pick', [
                            'refreshUrl' => (! isset($canManage) || $canManage) ? route('ext.lazada.products.refresh_list', ['store' => \App\Channels\Listings\ListingStore::id('lazada'), 'list' => 'categories']) : null,
                            'name' => 'primary_category_id',
                            'id' => 'lz-category',
                            'label' => 'Lazada category',
                            'value' => (int) old('primary_category_id', $effectiveCategoryId ?? $listing->primary_category_id),
                            'valueLabel' => '',
                            'channel' => 'lazada',
                            'storeId' => 0,
                            'searchUrl' => route('ext.lazada.products.category_search'),
                            'childrenUrl' => route('ext.lazada.products.category_children'),
                            'pathUrl' => route('ext.lazada.products.category_path'),
                            'canManage' => true,
                            'required' => true,
                            'requiredWord' => 'Pick a Lazada category from the list.',
                        ])
                        <div class="lz-read">
                            <span class="note" data-template-read-at>@if($template && $template->fetched_at) Attributes read from Lazada {{ $template->fetched_at->format('Y-m-d H:i') }}. @elseif($listing->primary_category_id) Attributes not read from Lazada yet. @else Attributes appear once a category is picked. @endif</span>
                            <x-ui.button size="row" data-attributes-reread :disabled="empty($listing->primary_category_id)">Re-read the template</x-ui.button>
                        </div>

                        <x-channel.field label="Brand" for="lz-brand" name="brand_id" :required="true"
                                    hint="Start typing and pick a match, or say there is no brand. Lazada rejects a name it does not know.">
                            <div class="lz-brand" data-brand-picker data-brand-url="{{ route('ext.lazada.brands.autocomplete') }}"
                                 data-must-pick="Pick a brand from the list, or press No brand."
                                 data-must-pick-value="[data-brand-id]"
                                 data-must-pick-unless="[data-brand-none-flag]">
                                <input type="hidden" name="brand_id" data-brand-id value="{{ $brandId }}">
                                <input type="hidden" name="no_brand" data-brand-none-flag value="{{ $noBrand ? 1 : 0 }}">

                                <input id="lz-brand" class="input" list="lz-brand-list" autocomplete="off"
                                       data-brand-input value="{{ $brandName }}"
                                       placeholder="Type to search Lazada brands">
                                <datalist id="lz-brand-list" data-brand-list></datalist>

                                <p class="note lz-brand__id">Matched brand ID <span class="mono" data-brand-picked>{{ $brandId ?: 'None' }}</span></p>
                                <div class="lz-brand__acts">
                                    <x-ui.button size="row" data-brand-none>No brand</x-ui.button>
                                    <x-ui.button size="row" data-list-refresh="{{ route('ext.lazada.products.refresh_list', ['store' => \App\Channels\Listings\ListingStore::id('lazada'), 'list' => 'brands']) }}">Refresh</x-ui.button>
                                    <a class="link" href="{{ route('ext.lazada.brands.index') }}" target="_blank" rel="noopener">Browse the brand list</a>
                                </div>
                                <p class="note chp-say" role="status" aria-live="polite" data-list-refresh-say></p>
                            </div>
                        </x-channel.field>

                        @if(!empty($productRow?->brand_name))
                            <p class="note chp-note">
                                This product's brand is <strong>{{ $productRow->brand_name }}</strong>.
                                @if(!empty($brandSuggestion['brand_id']))
                                    The closest Lazada brand is <strong>{{ $brandSuggestion['brand_name'] }}</strong> (<span class="mono">{{ $brandSuggestion['brand_id'] }}</span>).
                                @else
                                    No Lazada brand matches that name. Fetch the brand list and try again, or use No brand.
                                @endif
                            </p>
                        @endif
                    </div>
                </section>

                @include('partials.listing-parcel-card', [
                    'id' => 'lz', 'canManage' => true, 'listing' => $listing, 'catalog' => $productRow,
                ])
            </aside>
        </div>
    </form>

    <x-channel.progress id="lazada-page-progress" title="Talking to Lazada" />

    @include('partials.channel-description-pick-modal', ['storeUrl' => route('ext.lazada.description-templates.store', ['store' => $storeId])])

    @if(!empty($catalogChange))
        @include('partials.catalog-change-panel', [
            'listing' => $listing,
            'storeLabel' => \App\Support\StoreLabel::of('Lazada', \Extensions\Lazada\Models\LazadaStore::query()->find($listing->store_id)?->store_name),
            'saveUrl' => route('ext.lazada.products.catalog_change_save', $listing->product_id),
            'ignoreUrl' => route('ext.lazada.products.catalog_change_ignore', $listing->product_id),
            'back' => request()->boolean('compare') ? \App\Support\BackTo::safe(request('back'), request()->getRequestUri()) : request()->getRequestUri(),
            'canManage' => (bool) (auth()->user()?->hasPermission('manage_lazada/product') ?? false),
        ])
    @endif
</x-channel.page>

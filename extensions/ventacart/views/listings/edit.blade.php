@php
    $canManage = auth()->user()?->hasPermission('manage_ventacart/listing') ?? false;
    $storeName = $setting->store_name;
    $onStore = $link && $link->ventacart_product_id;

    $statusWords = [
        \Extensions\VentaCart\Models\VentaCartListing::STATUS_ACTIVE => ['Active', 'good'],
        \Extensions\VentaCart\Models\VentaCartListing::STATUS_INACTIVE => ['Unlisted', 'warn'],
        \Extensions\VentaCart\Models\VentaCartListing::STATUS_MISSING => ['Not on the store', 'neutral'],
    ];
    [$statusLabel, $statusTone] = $live && $live['status'] ? ($statusWords[$live['status']] ?? [ucfirst($live['status']), 'neutral']) : ['Unknown', 'neutral'];

    $corePrice = (float) $product->price;
    $coreDescription = (string) ($product->description ?? '');
    $noSku = $sku === '';
    $found = $onStore && $live && $live['state'] === 'found';
    $state = $onStore
        ? ['label' => $found ? $statusLabel : (!$setting->enabled ? 'Store turned off' : ($liveError ? $storeName . ' did not answer' : 'Not found on ' . $storeName)),
           'tone' => $found ? $statusTone : ($liveError ? 'bad' : 'warn')]
        : ['label' => 'Not on ' . $storeName, 'tone' => 'neutral'];

    $backUrl = \App\Support\BackTo::safe(request('back'), route('ext.ventacart.listings.index', $setting->id));
    $catalogChange = ($listing && $listing->exists) ? $listing->catalogChange() : [];
    $failed = $errors->any();
    $title = ($product->name ?? '') !== '' ? $product->name : 'Product ' . $product->product_id;
    $stamp = new \Illuminate\Support\HtmlString('<span>' . e($storeName) . '</span><span aria-hidden="true">&middot;</span><span>SKU <span class="mono">' . e($noSku ? 'none' : $sku) . '</span></span>');
    $canToggle = $canManage && $setting->enabled && ($onStore || !$noSku) && $found
        && in_array($live['status'], [\Extensions\VentaCart\Models\VentaCartListing::STATUS_ACTIVE, \Extensions\VentaCart\Models\VentaCartListing::STATUS_INACTIVE], true);
    $canPush = $canManage && $setting->enabled;
@endphp
<x-channel.page :title="$title" :stamp="$stamp" :trail="[['Products', $backUrl]]">
    <x-slot:actions>
        @if($canToggle)
            <x-ui.row-menu label="More actions for this listing" id="listing-more">
                @if($live['status'] === \Extensions\VentaCart\Models\VentaCartListing::STATUS_ACTIVE)
                    <form method="POST" action="{{ route('ext.ventacart.listings.toggle', [$setting->id, $product->product_id]) }}"
                          data-guard-stale data-confirm="Unlist this product on {{ $storeName }}? Customers stop seeing it. It can be relisted at any time."
                          data-confirm-label="Unlist" data-busy="Unlisting on {{ $storeName }}">
                        @csrf
                        <input type="hidden" name="action" value="unlist">
                        <x-ui.menu-item type="submit" icon="eye">Unlist on {{ $storeName }}</x-ui.menu-item>
                    </form>
                @else
                    <form method="POST" action="{{ route('ext.ventacart.listings.toggle', [$setting->id, $product->product_id]) }}"
                          data-guard-stale data-confirm="Relist this product on {{ $storeName }}? Customers see it again at once."
                          data-confirm-label="Relist" data-busy="Relisting on {{ $storeName }}">
                        @csrf
                        <input type="hidden" name="action" value="relist">
                        <x-ui.menu-item type="submit" icon="eye">Relist on {{ $storeName }}</x-ui.menu-item>
                    </form>
                @endif
            </x-ui.row-menu>
        @endif
        @if($canManage)
            <x-ui.button type="submit" form="listing-form" :variant="$canPush ? 'secondary' : 'primary'">Save listing</x-ui.button>
            @if($canPush)
                <x-ui.button type="submit" form="listing-form" name="push_after" value="1" variant="primary">{{ 'Save and push to ' . $storeName }}</x-ui.button>
            @endif
        @else
            <x-ui.button :href="$backUrl">Back</x-ui.button>
        @endif
    </x-slot:actions>
    @if($canManage)
        <x-slot:savebar>
            @include('partials.listing-savebar', ['form' => 'listing-form', 'push' => $canPush ? 'Save and push to ' . $storeName : null])
        </x-slot:savebar>
    @endif
    @if($failed || ! $canManage)
        <x-slot:banners>
            @if($failed)
                <x-ui.banner state="bad" data-save-failed><strong>Nothing was saved. Check the fields marked below.</strong></x-ui.banner>
            @endif
            @unless($canManage)
                <x-ui.banner state="info">You can read this. Editing needs the VentaCart listing manage permission.</x-ui.banner>
            @endunless
        </x-slot:banners>
    @endif

    <form id="listing-form" method="POST" action="{{ route('ext.ventacart.listings.update', [$setting->id, $product->product_id]) }}" data-guard-unsaved data-save-mode="page" novalidate @if($failed) data-start-dirty @endif>
        <input type="hidden" name="back" value="{{ \App\Support\BackTo::safe(request('back'), '') }}">
        @csrf
        @method('PUT')
        <div class="pform pform--record pform--main-first chp-editor">
            <div class="pform__main">

                <section class="sheet" aria-labelledby="vl-content-title">
                    <div class="sheet__head"><h2 class="sheet__title" id="vl-content-title">Content on this store</h2></div>
                    <div class="stack">
                        <x-channel.field label="Name" for="vl-name" name="name">
                            <x-channel.input id="vl-name" name="name" :value="old('name', \App\Channels\Listings\ListingContent::editable($listing->name ?? null, (string) $product->name))" maxlength="255" :disabled="!$canManage" />
                        </x-channel.field>
                        @include('partials.channel-description-pick', [
                            'id' => 'vl-prefix', 'label' => 'Description prefix', 'name' => 'description_prefix_id',
                            'selected' => (int) old('description_prefix_id', $listing->description_prefix_id ?? 0),
                            'options' => $descriptionTemplates, 'canManage' => $canManage,
                        ])
                        @include('partials.channel-description-compose', [
                            'id' => 'vl-description', 'label' => 'Description', 'name' => 'description',
                            'value' => old('description', \App\Channels\Listings\ListingContent::editable($listing->description ?? null, (string) $coreDescription)),
                            'rich' => true, 'disabled' => !$canManage, 'rows' => 6, 'maxlength' => null,
                            'prefixFor' => 'vl-prefix', 'suffixFor' => 'vl-suffix',
                            'prefix' => $listing->description_prefix_id ?? null, 'suffix' => $listing->description_suffix_id ?? null,
                            'options' => $descriptionTemplates,
                        ])
                        @include('partials.channel-description-pick', [
                            'id' => 'vl-suffix', 'label' => 'Description suffix', 'name' => 'description_suffix_id',
                            'selected' => (int) old('description_suffix_id', $listing->description_suffix_id ?? 0),
                            'options' => $descriptionTemplates, 'canManage' => $canManage,
                        ])
                    </div>
                </section>

                @include('partials.channel-images-card', [
                    'anchor' => 'vl-images', 'storeName' => $storeName, 'tiles' => $tiles, 'catalogTiles' => $catalogTiles,
                    'fetchesOverWeb' => true,
                    'editable' => true, 'canManage' => $canManage, 'browseUrl' => $browseUrl,
                ])

                @include('partials.channel-video-card', [
                    'anchor' => 'vl-video', 'storeName' => $storeName,
                    'productId' => (int) $product->product_id,
                    'uploadUrl' => route('products.video.upload'),
                    'canManage' => $canManage,
                ] + \App\Channels\Listings\ListingVideo::cardData((int) $product->product_id, $listing ?? null))

                @include('partials.listing-variations-card', [
                    'title' => 'Variations on ' . $storeName, 'storeName' => $storeName, 'canManage' => $canManage,
                ])

                <section class="sheet" id="vl-only" aria-labelledby="vl-only-title">
                    <div class="sheet__head"><h2 class="sheet__title" id="vl-only-title">Only on {{ $storeName }}</h2></div>
                    <h3 class="chp-sub">Search engines <x-channel.help label="About the meta fields">What search engines show for the product's page on the store. Empty fields follow the Master Catalog's.</x-channel.help></h3>
                    <div class="stack">
                        <x-channel.field label="Meta title" for="vl-meta-title" name="meta_title">
                            <x-channel.input id="vl-meta-title" name="meta_title" :value="old('meta_title', $listing->meta_title ?? '')" :placeholder="$product->meta_title ?? $product->name" maxlength="255" :disabled="!$canManage" />
                        </x-channel.field>
                        <x-channel.field label="Meta description" for="vl-meta-description" name="meta_description">
                            <x-channel.input id="vl-meta-description" name="meta_description" :value="old('meta_description', $listing->meta_description ?? '')" :placeholder="\Illuminate\Support\Str::limit((string) ($product->meta_description ?? ''), 120)" maxlength="500" :disabled="!$canManage" />
                        </x-channel.field>
                    </div>
                </section>
            </div>

            <aside class="pform__side" aria-label="Status, price, category and parcel">
                @if($onStore || $listing?->live_checked_at || ! empty($catalogChange))
                <section class="sheet card" aria-labelledby="vl-status-title">
                    <div class="sheet__head"><h2 class="sheet__title" id="vl-status-title">On {{ $storeName }}</h2></div>
                    <div class="kvs">
                        @if($onStore)
                            <div class="kv"><span>Store product ID</span><span class="mono">{{ $link->ventacart_product_id }}</span></div>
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
                    'id' => 'vl', 'storeName' => $storeName, 'canManage' => $canManage,
                    'markupPercent' => $markupPercent, 'markupFixed' => $markupFixed,
                    'price' => $listing?->price, 'corePrice' => $corePrice,
                    'pushPrice' => $pushPrice, 'hasVariations' => $hasVariations,
                ])

                <section class="sheet card" aria-labelledby="vl-category-title">
                    <div class="sheet__head"><h2 class="sheet__title" id="vl-category-title">Category on {{ $storeName }}</h2></div>
                    @include('partials.category-tree-pick', [
                        'refreshUrl' => (! isset($canManage) || $canManage) ? route('ext.ventacart.listings.refresh_list', ['store' => \App\Channels\Listings\ListingStore::id('ventacart'), 'list' => 'categories']) : null,
                        'name' => 'ventacart_category_id',
                        'id' => 'vl-category',
                        'label' => 'Category',
                        'value' => (int) old('ventacart_category_id', $shownCategoryId),
                        'valueLabel' => '',
                        'channel' => 'ventacart',
                        'storeId' => $setting->id,
                        'searchUrl' => route('ext.ventacart.listings.category_search', ['store' => $setting->id]),
                        'childrenUrl' => route('ext.ventacart.listings.category_children', ['store' => $setting->id]),
                        'pathUrl' => route('ext.ventacart.listings.category_path', ['store' => $setting->id]),
                        'canManage' => $canManage,
                        'required' => false,
                    ])
                </section>

                @include('partials.listing-parcel-card', [
                    'id' => 'vl', 'canManage' => $canManage, 'listing' => $listing, 'catalog' => $product,
                ])
            </aside>
        </div>
    </form>

    <x-channel.progress id="ventacart-listing-busy" title="Working" data-busy-overlay />
    @include('partials.channel-description-pick-modal', ['storeUrl' => route('ext.ventacart.description-templates.store', ['store' => $setting->id])])

    @if(!empty($catalogChange))
        @include('partials.catalog-change-panel', [
            'listing' => $listing,
            'storeLabel' => \App\Support\StoreLabel::of('VentaCart', $storeName),
            'saveUrl' => route('ext.ventacart.listings.catalog_change_save', [$setting->id, $listing->product_id]),
            'ignoreUrl' => route('ext.ventacart.listings.catalog_change_ignore', [$setting->id, $listing->product_id]),
            'back' => request()->boolean('compare') ? \App\Support\BackTo::safe(request('back'), request()->getRequestUri()) : request()->getRequestUri(),
            'canManage' => $canManage,
        ])
    @endif
</x-channel.page>

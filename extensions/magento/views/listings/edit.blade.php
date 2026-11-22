@extends('layouts.channel')
@section('title', $setting->store_name . ' Listing')
@section('breadcrumb', ($product->name ?? '') !== '' ? $product->name : 'Listing')

@section('own-errors', true)

@section('content')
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
@endphp
<div class="fm-page">

    <div class="fm-flash" role="status" aria-live="polite">
        @if($errors->any())
            <div class="fm-note fm-note--fail">
                <div class="fm-note__body">Nothing was saved. Check the fields marked below.</div>
            </div>
        @endif
    </div>
    <div class="fm-head">
        <div class="fm-head__main">
            <a class="fm-back" href="{{ $listingsUrl }}" data-guard-leave><x-ui.icon name="chevron-left" size="14" /> Products</a>
            <h1 class="fm-title">{{ ($product->name ?? '') !== '' ? $product->name : 'Product ' . $product->product_id }}</h1>
            <div class="fm-stamps">
                <span class="fm-stamp"><span class="fm-stamp__k">Store</span><span class="fm-stamp__v">{{ $storeName }}</span></span>
                <span class="fm-stamp"><span class="fm-stamp__k">SKU</span><span class="fm-stamp__v">{{ $noSku ? 'none' : $sku }}</span></span>
                @if($onStore)
                    <span class="fm-stamp"><span class="fm-stamp__k">Store product ID</span><span class="fm-stamp__v">{{ $link->magento_product_id }}</span></span>
                @endif
                @php $catalogChange = ($listing instanceof \Extensions\Magento\Models\MagentoListing && $listing->exists) ? $listing->catalogChange() : []; @endphp
                @if($catalogChange)
                    @include('partials.catalog-change-button')
                @endif
            </div>
        </div>
    </div>

    @php
        $found = $onStore && $live && $live['state'] === 'found';

        $stripFigures = [];
        if ($found) {
            $stripFigures[] = ['k' => 'Price on ' . $storeName, 'v' => $live['price'] !== null ? \App\Support\Money::base((float) $live['price']) : 'none'];
            $stripFigures[] = ['k' => 'Stock on ' . $storeName, 'v' => (string) ($live['quantity'] ?? 'by variation')];
            $stripFigures[] = ['k' => 'Images on ' . $storeName, 'v' => (string) $live['images']];
            if (($live['name'] ?? '') !== '' && $live['name'] !== $product->name) {
                $stripFigures[] = ['k' => 'Name on ' . $storeName, 'v' => \Illuminate\Support\Str::limit($live['name'], 40)];
            }
        }

        $stripState = $onStore
            ? ['label' => $found ? ($statusLabel ?? 'Unknown') : (!$live_ ? 'Store turned off' : ($liveError ? $storeName . ' did not answer' : 'Not found on ' . $storeName)),
               'tone' => $found ? ($statusTone ?? 'neutral') : ($liveError ? 'danger' : 'warning')]
            : ['label' => 'Not on ' . $storeName, 'tone' => 'neutral'];

        $wcPushedAt = $listing?->last_pushed_at;
        $wcSource = (string) ($listing->last_push_source ?? '');
        $stripLastPush = $wcPushedAt
            ? ['when' => $wcPushedAt->diffForHumans(), 'from' => match (true) {
                $wcSource === 'listing' => 'this listing',
                str_starts_with($wcSource, 'group:') => 'the ' . substr($wcSource, 6) . ' group',
                default => null,
            }]
            : null;
    @endphp

    <x-channel.listing-strip :channel="$storeName" :health="false" :linked="(bool) $onStore">
        @if($canManage && $live_ && ($onStore || !$noSku))
            <x-slot:verbs>
                @if($found && $live['status'] === \Extensions\Magento\Models\MagentoListing::STATUS_PUBLISH)
                    <form method="POST" action="{{ $toggleUrl }}" data-guard-stale data-confirm="Set this product to draft on {{ $storeName }}? Customers stop seeing it. It can be published at any time." data-confirm-verb="Set to draft" data-busy="Updating {{ $storeName }}">
                        @csrf
                        <input type="hidden" name="action" value="draft">
                        <x-ui.button type="submit" size="sm">Set to draft on {{ $storeName }}</x-ui.button>
                    </form>
                @elseif($found && in_array($live['status'], [\Extensions\Magento\Models\MagentoListing::STATUS_DRAFT, \Extensions\Magento\Models\MagentoListing::STATUS_PRIVATE, \Extensions\Magento\Models\MagentoListing::STATUS_PENDING], true))
                    <form method="POST" action="{{ $toggleUrl }}" data-guard-stale data-confirm="Publish this product on {{ $storeName }}? Customers see it at once." data-confirm-tone="primary" data-confirm-verb="Publish" data-busy="Publishing on {{ $storeName }}">
                        @csrf
                        <input type="hidden" name="action" value="publish">
                        <x-ui.button type="submit" variant="oncolor" size="sm">Publish on {{ $storeName }}</x-ui.button>
                    </form>
                @endif
            </x-slot:verbs>
        @endif

    </x-channel.listing-strip>

    <form id="listing-form" method="POST" action="{{ route('ext.magento.listings.update', ['store' => $setting->id, 'productId' => $product->product_id]) }}" data-guard-unsaved>
        <input type="hidden" name="back" value="{{ \App\Support\BackTo::safe(request('back'), '') }}">
        @csrf
        @method('PUT')
        <x-channel.listing-body>
            <x-slot:main>
                @include('partials.listing-template-fill', ['canManage' => $canManage])

                @include('partials.listing-group-band', [
                    'canManage' => $canManage,
                ])

                <section class="fm-section">
                    <div class="fm-section__head"><h2 class="fm-section__title">Content on this store</h2></div>
                    <div class="fm-fields">
                        <x-ui.field label="Name" for="wl-name" name="name" wide>
                            <x-ui.input id="wl-name" name="name" :value="old('name', \App\Channels\Listings\ListingContent::editable($listing->name ?? null, (string) $product->name))" maxlength="255" :disabled="!$canManage" />
                        </x-ui.field>
                        @include('partials.channel-description-pick', [
                            'id' => 'wl-prefix', 'label' => 'Prefix description', 'name' => 'description_prefix_id',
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
                            'id' => 'wl-suffix', 'label' => 'Suffix description', 'name' => 'description_suffix_id',
                            'selected' => (int) old('description_suffix_id', $listing->description_suffix_id ?? 0),
                            'options' => $descriptionTemplates, 'canManage' => $canManage,
                        ])
                    </div>
                </section>

                <section class="fm-section">
                    <div class="fm-section__head"><h2 class="fm-section__title">Category on {{ $storeName }}</h2></div>
                    @php $pickedCategory = (int) old('magento_category_id', $shownCategoryId ?? 0); @endphp
                    <div class="fm-fields">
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

                @include('partials.listing-parcel-card', [
                    'id' => 'wl', 'canManage' => $canManage, 'listing' => $listing, 'catalog' => $product,
                ])
            </x-slot:main>

            <x-slot:rail>
                @include('partials.listing-price-card', [
                    'id' => 'wl', 'storeName' => $storeName, 'canManage' => $canManage,
                    'markupPercent' => $markupPercent, 'markupFixed' => $markupFixed,
                    'price' => $listing->price ?? null, 'corePrice' => $corePrice,
                    'pushPrice' => $pushPrice, 'hasVariations' => $hasVariations,
                ])

                @if($listing?->live_checked_at)
                    <p class="fm-section__note">Store status last read {{ $listing->live_checked_at->diffForHumans() }}.</p>
                @endif
            </x-slot:rail>
        </x-channel.listing-body>
    </form>
    <x-ui.form-bar :cancel="$listingsUrl" :cancel-label="$canManage ? 'Cancel' : 'Back'">
        <x-slot:note>{{ !$canManage ? 'You can read this. Editing needs the Magento listing manage permission.' : 'Save listing keeps everything on this page. Save and push keeps it and sends the listing to ' . $storeName . '.' }}</x-slot:note>
        @if($canManage && $setting->enabled)
            <x-ui.button type="submit" form="listing-form" name="push_after" value="1">{{ $onStore ? 'Save and push the update' : 'Save and push to ' . $storeName }}</x-ui.button>
        @endif
        <x-slot:primary>
            @if($canManage)
                <x-ui.button type="submit" form="listing-form" variant="primary">Save listing</x-ui.button>
            @endif
        </x-slot:primary>
    </x-ui.form-bar>
</div>
<div class="modal-backdrop" data-busy-overlay>
    <div class="modal co-modal co-modal--sm">
        <div class="co-progress">
            <span class="co-spinner co-spinner--lg" aria-hidden="true"></span>
            <div>
                <div class="co-progress__title" data-busy-title>Working</div>
                <div class="co-progress__note">Please keep this tab open.</div>
            </div>
        </div>
    </div>
</div>
@include('partials.channel-description-pick-modal', ['storeUrl' => route('ext.magento.description-templates.store', ['store' => $setting->id])])

@if($canManage)
    @include('partials.image-library-pick', ['browseUrl' => $browseUrl])
@endif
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

@endsection

@extends('layouts.channel')
@section('title', $setting->store_name . ' Listing')
@section('breadcrumb', ($product->name ?? '') !== '' ? $product->name : 'Listing')

@section('own-errors', true)

@section('content')
@php
    $canManage = auth()->user()?->hasPermission('manage_opencart/listing') ?? false;
    $storeName = $setting->store_name;
    $onStore = $link && $link->opencart_product_id;
    $corePrice = (float) $product->price;
    $coreDescription = (string) ($product->description ?? '');
    $noSku = $sku === '';
    $live = $setting->enabled && $setting->isConnected();
    $listingsUrl = \App\Support\BackTo::safe(request('back'), route('ext.opencart.listings.index', ['store' => $setting->id]));
    $catalogChange = $listing->catalogChange();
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
            <a class="fm-back" href="{{ $listingsUrl }}" data-guard-leave><x-blotter.icon name="chevron-left" size="14" /> Products</a>
            <h1 class="fm-title">{{ ($product->name ?? '') !== '' ? $product->name : 'Product ' . $product->product_id }}</h1>
            <div class="fm-stamps">
                <span class="fm-stamp"><span class="fm-stamp__k">Store</span><span class="fm-stamp__v">{{ $storeName }}</span></span>
                <span class="fm-stamp"><span class="fm-stamp__k">SKU</span><span class="fm-stamp__v">{{ $noSku ? 'none' : $sku }}</span></span>
                @if($onStore)
                    <span class="fm-stamp"><span class="fm-stamp__k">Store product ID</span><span class="fm-stamp__v">{{ $link->opencart_product_id }}</span></span>
                @endif
                @if($catalogChange)
                    @include('partials.catalog-change-button')
                @endif
            </div>
        </div>
    </div>

    <x-channel.listing-strip :channel="$storeName" :health="false" :linked="(bool) $onStore" />

    <form id="listing-form" method="POST" action="{{ route('ext.opencart.listings.update', ['store' => $setting->id, 'productId' => $product->product_id]) }}" data-guard-unsaved>
        <input type="hidden" name="back" value="{{ \App\Support\BackTo::safe(request('back'), '') }}">
        @csrf
        @method('PUT')
        <x-channel.listing-body>
            <x-slot:main>
                <section class="fm-section">
                    <div class="fm-section__head"><h2 class="fm-section__title">Content on this store</h2></div>
                    <div class="fm-fields">
                        <x-blotter.field label="Name" for="ol-name" name="name" wide>
                            <x-blotter.input id="ol-name" name="name" :value="old('name', \App\Channels\Listings\ListingContent::editable($listing->name, (string) $product->name))" maxlength="255" :disabled="!$canManage" />
                        </x-blotter.field>
                        @include('partials.channel-description-pick', [
                            'id' => 'ol-prefix', 'label' => 'Description prefix', 'name' => 'description_prefix_id',
                            'selected' => (int) old('description_prefix_id', $listing->description_prefix_id ?? 0),
                            'options' => $descriptionTemplates, 'canManage' => $canManage,
                        ])
                        @include('partials.channel-description-compose', [
                            'id' => 'ol-description', 'label' => 'Description', 'name' => 'description',
                            'value' => old('description', \App\Channels\Listings\ListingContent::editable($listing->description, $coreDescription)),
                            'rich' => true, 'disabled' => !$canManage, 'rows' => 6, 'maxlength' => null,
                            'prefixFor' => 'ol-prefix', 'suffixFor' => 'ol-suffix',
                            'prefix' => $listing->description_prefix_id, 'suffix' => $listing->description_suffix_id,
                            'options' => $descriptionTemplates,
                        ])
                        @include('partials.channel-description-pick', [
                            'id' => 'ol-suffix', 'label' => 'Description suffix', 'name' => 'description_suffix_id',
                            'selected' => (int) old('description_suffix_id', $listing->description_suffix_id ?? 0),
                            'options' => $descriptionTemplates, 'canManage' => $canManage,
                        ])
                    </div>
                </section>

                <section class="fm-section">
                    <div class="fm-section__head"><h2 class="fm-section__title">Category on {{ $storeName }}</h2></div>
                    <div class="fm-fields">
                        @include('partials.category-tree-pick', [
                            'refreshUrl' => $canManage ? route('ext.opencart.listings.refresh_list', ['store' => $setting->id, 'list' => 'categories']) : null,
                            'name' => 'opencart_category_id',
                            'id' => 'ol-category',
                            'label' => 'Category',
                            'value' => (int) old('opencart_category_id', $shownCategoryId),
                            'valueLabel' => '',
                            'channel' => 'opencart',
                            'storeId' => $setting->id,
                            'searchUrl' => route('ext.opencart.listings.category_search', ['store' => $setting->id]),
                            'childrenUrl' => route('ext.opencart.listings.category_children', ['store' => $setting->id]),
                            'pathUrl' => route('ext.opencart.listings.category_path', ['store' => $setting->id]),
                            'canManage' => $canManage,
                            'required' => false,
                        ])
                    </div>
                </section>

                @include('partials.channel-images-card', [
                    'anchor' => 'ol-images', 'storeName' => $storeName, 'tiles' => $tiles, 'catalogTiles' => $catalogTiles,
                    'fetchesOverWeb' => false,
                    'editable' => true, 'canManage' => $canManage, 'browseUrl' => $browseUrl,
                ])

                @include('partials.listing-parcel-card', [
                    'id' => 'ol', 'canManage' => $canManage, 'listing' => $listing, 'catalog' => $product,
                ])
            </x-slot:main>

            <x-slot:rail>
                @include('partials.listing-price-card', [
                    'id' => 'ol', 'storeName' => $storeName, 'canManage' => $canManage,
                    'markupPercent' => $listing->markup_percent, 'markupFixed' => $listing->markup_fixed,
                    'price' => $listing->price, 'corePrice' => $corePrice,
                    'pushPrice' => $pushPrice, 'hasVariations' => $hasVariations,
                ])
            </x-slot:rail>
        </x-channel.listing-body>
    </form>
    <x-blotter.form-bar :cancel="$listingsUrl" :cancel-label="$canManage ? 'Cancel' : 'Back'">
        @unless($canManage)
            <x-slot:note>You can read this. Editing needs the OpenCart listing manage permission.</x-slot:note>
        @endunless
        @if($canManage)
            <x-blotter.button type="submit" form="listing-form" :variant="$live ? 'secondary' : 'primary'">Save listing</x-blotter.button>
        @endif
        <x-slot:primary>
            @if($canManage && $live)
                <x-blotter.button type="submit" form="listing-form" name="push_after" value="1" variant="primary">{{ 'Save and push to ' . $storeName }}</x-blotter.button>
            @endif
        </x-slot:primary>
    </x-blotter.form-bar>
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
@include('partials.channel-description-pick-modal', ['storeUrl' => route('ext.opencart.description-templates.store', ['store' => $setting->id])])

@if($canManage)
    @include('partials.image-library-pick', ['browseUrl' => $browseUrl])
@endif
@if(!empty($catalogChange))
    @include('partials.catalog-change-panel', [
        'listing' => $listing,
        'storeLabel' => \App\Support\StoreLabel::of('OpenCart', $setting->store_name),
        'saveUrl' => route('ext.opencart.listings.catalog_change_save', ['store' => $setting->id, 'productId' => $listing->product_id]),
        'ignoreUrl' => route('ext.opencart.listings.catalog_change_ignore', ['store' => $setting->id, 'productId' => $listing->product_id]),
        'back' => request()->boolean('compare') ? \App\Support\BackTo::safe(request('back'), request()->getRequestUri()) : request()->getRequestUri(),
        'canManage' => $canManage,
    ])
@endif

@endsection

@extends('layouts.channel')
@section('title', $group->name . ' Products, ' . $setting->store_name)
@section('breadcrumb', $group->name . ' Products')

@section('content')
@php
    $canManageOpencart = auth()->user()?->hasPermission('manage_opencart/product_group') ?? false;

    $storeName = $setting->store_name ?: 'Unnamed store';

    $q = (string) ($q ?? '');
    $hasSearch = $q !== '';

    $listUrl = route('ext.opencart.product-groups.products', [$setting->id, $group->id]);
@endphp

<div class="cc-page">

<div class="x-list-head">
    <div>
        <h1 class="x-page-title">{{ $group->name }}</h1>
        <p class="x-page-sub">
            {{ number_format($products->total()) }} {{ $products->total() === 1 ? 'product' : 'products' }} in this product group on {{ $storeName }}
        </p>
    </div>
    @if($canManageOpencart)
        <x-ui.button :href="route('ext.opencart.product-groups.edit', [$setting->id, $group->id])">Edit product group</x-ui.button>
    @endif
</div>

<form method="GET" action="{{ $listUrl }}" class="x-filters">
    <x-ui.input type="search" name="q" class="x-filters__search"
                value="{{ $q }}" placeholder="Name or SKU" aria-label="Search products in this product group" />
    <x-ui.button type="submit" variant="secondary">Search</x-ui.button>
    @if($hasSearch)
        <a class="x-filters__reset" href="{{ $listUrl }}">Clear</a>
    @endif
</form>


@if($products->count() === 0)
    <x-ui.empty title="{{ $hasSearch ? 'Nothing matches that search' : 'No products in this product group' }}"
                :description="$hasSearch
                    ? 'Clear the search to see everything in the product group.'
                    : 'Edit the product group to widen its category and brand filter, or add products one at a time below.'">
        @if($canManageOpencart && !$hasSearch)
        <x-slot:action>
            <x-ui.button variant="primary" :href="route('ext.opencart.product-groups.edit', [$setting->id, $group->id])">Edit product group</x-ui.button>
        </x-slot:action>
        @endif
    </x-ui.empty>
@else
<x-ui.table>
    <x-slot:head>
        <tr>
            <th scope="col" class="cc-col-id">ID</th>
            <th scope="col">Product</th>
            <th scope="col" class="cc-col-qty x-td-num">Stock</th>
            <th scope="col" class="cc-col-price x-td-num">Price</th>
            <th scope="col" class="cc-col-stat">Master Catalog</th>
            <th scope="col" class="cc-col-chanid">This store</th>
            <th scope="col" class="x-td-actions"><span class="x-sr">Actions</span></th>
        </tr>
    </x-slot:head>

    @foreach($products as $p)
        @php
            $link = $links->get($p->product_id);
            $isManual = in_array((int) $p->product_id, $manualIds, true);

            $img = trim((string) ($p->image ?? ''));
            $thumbSrc = $img !== '' ? \App\Services\Media\ImageCache::url($img) : null;

            $pName = html_entity_decode((string) ($p->name ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $pSku = (string) ($p->sku ?: '');
        @endphp
        <tr>

            <td class="cc-col-id" data-label="ID"><span class="x-num">{{ $p->product_id }}</span></td>

            <td data-label="Product">
                <div class="co-item">
                    <div class="cc-thumb">
                        <span class="co-item__none">No image</span>
                        @if($thumbSrc)
                            <img src="{{ $thumbSrc }}" alt="" loading="lazy" decoding="async" data-thumb>
                        @endif
                    </div>
                    <div class="co-item__body">
                        <a class="x-row-link co-item__name" href="{{ route('products.edit', $p->product_id) }}">{{ $pName ?: 'Unnamed product' }}</a>
                        <span class="co-item__meta">
                            {{ $pSku !== '' ? $pSku : 'No SKU' }} / {{ $isManual ? 'added by hand' : 'matched by the product group filter' }}
                        </span>
                    </div>
                </div>
            </td>

            <td class="cc-col-qty x-td-num" data-label="Stock"><span class="x-num">{{ number_format((int) $p->quantity) }}</span></td>

            <td class="cc-col-price x-td-num" data-label="Price">
                <x-money :php="(float) $p->price" />
            </td>

            <td class="cc-col-stat" data-label="Catalog">
                @if((int) $p->status === 1)
                    <span class="x-cell-strong">Enabled</span>
                @else
                    <span class="x-cell-muted">Disabled</span>
                @endif
            </td>

            <td class="cc-col-chanid" data-label="This store">
                @if($link)
                    <span class="x-num">{{ $link->opencart_product_id }}</span>
                @else
                    <span class="x-cell-muted">Not pushed</span>
                @endif
            </td>

            <td class="x-td-actions">
                @if($canManageOpencart)
                <x-ui.menu label="Product {{ $p->product_id }} actions">
                    <a class="x-menu__item" href="{{ route('products.edit', $p->product_id) }}">Edit in Master Catalog</a>
                    @if($isManual)
                        <div class="x-menu__sep"></div>
                        <form method="POST" action="{{ route('ext.opencart.product-groups.removeProduct', [$setting->id, $group->id, $p->product_id]) }}"
                              data-confirm="Take {{ $pName ?: 'this product' }} out of the product group? Nothing is deleted from the Master Catalog, and nothing already on {{ $storeName }} is touched.">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="x-menu__item x-menu__item--danger">Remove from product group</button>
                        </form>
                    @endif
                </x-ui.menu>
                @endif
            </td>
        </tr>
    @endforeach
</x-ui.table>

<x-ui.pager :paginator="$products" />
@endif


<div id="opencart-group-progress" class="modal-backdrop">
    <div class="modal co-modal co-modal--sm" role="dialog" aria-modal="true"
         aria-labelledby="opencart-group-progress-title" aria-describedby="opencart-group-progress-note">
        <div class="cc-progress" role="status" aria-live="polite">
            <span class="co-spinner co-spinner--lg" aria-hidden="true"></span>
            <div>
                <div class="cc-progress__title" id="opencart-group-progress-title" data-progress-title>Talking to OpenCart</div>
                <div class="cc-progress__note" id="opencart-group-progress-note">Please keep this tab open.</div>
            </div>
        </div>
    </div>
</div>

</div>
@endsection

<?php

namespace Extensions\VentaCart\Controllers;

use App\Channels\Listings\Bulk\ListingFields;
use App\Http\Controllers\Channels\ListingBulkEditController;
use Extensions\VentaCart\Models\VentaCartListing;
use Extensions\VentaCart\Models\VentaCartStore;
use Extensions\VentaCart\Services\VentaCart\VentaCartListingFields;
use Extensions\VentaCart\Services\VentaCart\VentaCartPushSteps;

class VentaCartListingBulkEditController extends ListingBulkEditController
{
    protected function channel(): string
    {
        return 'ventacart';
    }

    protected function fields(): ListingFields
    {
        return new VentaCartListingFields($this->storeId());
    }

    protected function productsSource(): \App\Channels\Listings\ProductsSource
    {
        return new \Extensions\VentaCart\Services\VentaCart\VentaCartProductsSource($this->storeId(), $this->storeName());
    }

    protected function listingModel(): string
    {
        return VentaCartListing::class;
    }

    protected function productsUrl(): string
    {
        return route('ext.ventacart.listings.index', ['store' => $this->storeId()]);
    }

    protected function storeExists(): bool
    {
        return $this->store() !== null;
    }

    private function store(): ?VentaCartStore
    {
        return VentaCartStore::query()->find($this->storeId());
    }

    protected function storeName(): string
    {
        return (string) ($this->store()?->store_name ?: 'VentaCart');
    }

    protected function connected(): bool
    {
        $store = $this->store();

        return $store !== null && (bool) $store->enabled && $store->isConnected();
    }

    protected function pricePush(array $units): array
    {
        return VentaCartPushSteps::step('price', $units);
    }

    protected function sendAction(int $productId): array
    {
        return [VentaCartListingController::class, 'bulkPush', ['store' => $this->storeId()]];
    }

    protected function controls(): array
    {
        return [
            'category' => [
                'channel' => 'ventacart',
                'storeId' => $this->storeId(),
                'searchUrl' => route('ext.ventacart.listings.category_search', ['store' => $this->storeId()]),
                'childrenUrl' => route('ext.ventacart.listings.category_children', ['store' => $this->storeId()]),
                'pathUrl' => route('ext.ventacart.listings.category_path', ['store' => $this->storeId()]),
            ],
        ];
    }
}

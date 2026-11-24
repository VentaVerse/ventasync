<?php

namespace Extensions\OpenCart\Controllers;

use App\Channels\Listings\Bulk\ListingFields;
use App\Http\Controllers\Channels\ListingBulkEditController;
use Extensions\OpenCart\Models\OpenCartListing;
use Extensions\OpenCart\Models\OpenCartStore;
use Extensions\OpenCart\Services\OpenCart\OpenCartListingFields;
use Extensions\OpenCart\Services\OpenCart\OpenCartPushSteps;

class OpenCartListingBulkEditController extends ListingBulkEditController
{
    protected function channel(): string
    {
        return 'opencart';
    }

    protected function fields(): ListingFields
    {
        return new OpenCartListingFields($this->storeId());
    }

    protected function productsSource(): \App\Channels\Listings\ProductsSource
    {
        return new \Extensions\OpenCart\Services\OpenCart\OpenCartProductsSource($this->storeId(), $this->storeName());
    }

    protected function listingModel(): string
    {
        return OpenCartListing::class;
    }

    protected function productsUrl(): string
    {
        return route('ext.opencart.dashboard', ['store' => $this->storeId()]);
    }

    protected function storeExists(): bool
    {
        return $this->store() !== null;
    }

    private function store(): ?OpenCartStore
    {
        return OpenCartStore::query()->find($this->storeId());
    }

    protected function storeName(): string
    {
        return (string) ($this->store()?->store_name ?: 'OpenCart');
    }

    protected function connected(): bool
    {
        $store = $this->store();

        return $store !== null && (bool) $store->enabled
            && trim((string) $store->base_url) !== '' && trim((string) $store->api_key) !== '';
    }

    protected function pricePush(array $units): array
    {
        return OpenCartPushSteps::step('price', $units);
    }

    protected function sendAction(int $productId): array
    {
        return [OpenCartSettingsController::class, 'pushProduct', ['store' => $this->storeId(), 'product' => $productId]];
    }
}

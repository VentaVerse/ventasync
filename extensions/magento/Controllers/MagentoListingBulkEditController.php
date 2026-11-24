<?php

namespace Extensions\Magento\Controllers;

use App\Channels\Listings\Bulk\ListingFields;
use App\Http\Controllers\Channels\ListingBulkEditController;
use Extensions\Magento\Models\MagentoListing;
use Extensions\Magento\Services\Magento\MagentoListingFields;
use Extensions\Magento\Services\Magento\MagentoPushSteps;

class MagentoListingBulkEditController extends ListingBulkEditController
{
    protected function channel(): string
    {
        return 'magento';
    }

    protected function fields(): ListingFields
    {
        return new MagentoListingFields($this->storeId());
    }

    protected function productsSource(): \App\Channels\Listings\ProductsSource
    {
        return new \Extensions\Magento\Services\Magento\MagentoProductsSource($this->storeId(), $this->storeName());
    }

    protected function listingModel(): string
    {
        return MagentoListing::class;
    }

    protected function productsUrl(): string
    {
        return route('ext.magento.listings.index', ['store' => $this->storeId()]);
    }

    protected function storeName(): string
    {
        return (string) (app('magento.route-store')->store_name ?: 'Magento');
    }

    protected function connected(): bool
    {
        $store = app('magento.route-store');

        return (bool) $store->enabled && $store->isConnected();
    }

    protected function pricePush(array $units): array
    {
        return MagentoPushSteps::step('price', $units);
    }

    protected function sendAction(int $productId): array
    {
        return [MagentoListingController::class, 'bulkPush', []];
    }

    protected function controls(): array
    {
        return [
            'category' => [
                'channel' => 'magento',
                'storeId' => $this->storeId(),
                'searchUrl' => route('ext.magento.listings.category_search', ['store' => $this->storeId()]),
                'childrenUrl' => route('ext.magento.listings.category_children', ['store' => $this->storeId()]),
                'pathUrl' => route('ext.magento.listings.category_path', ['store' => $this->storeId()]),
            ],
        ];
    }
}

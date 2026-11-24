<?php

namespace Extensions\Shopee\Controllers;

use App\Channels\Listings\Bulk\ListingFields;
use App\Http\Controllers\Channels\ListingBulkEditController;
use Extensions\Shopee\Models\ShopeeListing;
use Extensions\Shopee\Models\ShopeeStore;
use Extensions\Shopee\Services\Shopee\ShopeeListingFields;
use Extensions\Shopee\Services\Shopee\ShopeeListingLists;
use Extensions\Shopee\Services\Shopee\ShopeePushSteps;

class ShopeeListingBulkEditController extends ListingBulkEditController
{
    protected function channel(): string
    {
        return 'shopee';
    }

    protected function fields(): ListingFields
    {
        return new ShopeeListingFields($this->storeId());
    }

    protected function productsSource(): \App\Channels\Listings\ProductsSource
    {
        return new \Extensions\Shopee\Services\ShopeeProductsSource($this->storeId());
    }

    protected function listingModel(): string
    {
        return ShopeeListing::class;
    }

    protected function productsUrl(): string
    {
        return route('ext.shopee.products.index', ['store' => $this->storeId()]);
    }

    protected function storeName(): string
    {
        return 'Shopee';
    }

    protected function connected(): bool
    {
        return (bool) (ShopeeStore::activeAuth(ShopeeStore::defaultStore()?->decrypted())['complete'] ?? false);
    }

    protected function pricePush(array $units): array
    {
        return ShopeePushSteps::step('price', $units);
    }

    protected function sendAction(int $productId): array
    {
        return [ShopeeProductController::class, 'bulkPush', []];
    }

    protected function controls(): array
    {
        return [
            'category' => [
                'channel' => 'shopee',
                'storeId' => 0,
                'searchUrl' => route('ext.shopee.categories.search'),
                'childrenUrl' => route('ext.shopee.products.category_children'),
                'pathUrl' => route('ext.shopee.products.category_path'),
                'refreshUrl' => route('ext.shopee.listings.refresh_list', ['store' => $this->storeId(), 'list' => 'categories']),
                'attributesUrl' => route('ext.shopee.attributes.fetch'),
                'attributesField' => 'shopee_category_id',
            ],
            'brand' => [
                'kind' => 'combo',
                'searchUrl' => route('ext.shopee.brands.search'),
                'extraParam' => 'category_id',
                'warm' => true,
            ],
            'couriers' => array_map(fn ($l) => ['id' => $l['logistic_id'], 'name' => $l['logistic_name']], ShopeeListingLists::couriers()),
        ];
    }
}

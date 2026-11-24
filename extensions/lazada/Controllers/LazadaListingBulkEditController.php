<?php

namespace Extensions\Lazada\Controllers;

use App\Channels\Listings\Bulk\ListingFields;
use App\Http\Controllers\Channels\ListingBulkEditController;
use Extensions\Lazada\Models\LazadaListing;
use Extensions\Lazada\Models\LazadaStore;
use Extensions\Lazada\Services\Lazada\LazadaListingFields;
use Extensions\Lazada\Services\Lazada\LazadaPushSteps;

class LazadaListingBulkEditController extends ListingBulkEditController
{
    protected function channel(): string
    {
        return 'lazada';
    }

    protected function fields(): ListingFields
    {
        return new LazadaListingFields($this->storeId());
    }

    protected function productsSource(): \App\Channels\Listings\ProductsSource
    {
        return new \Extensions\Lazada\Services\LazadaProductsSource($this->storeId());
    }

    protected function listingModel(): string
    {
        return LazadaListing::class;
    }

    protected function productsUrl(): string
    {
        return route('ext.lazada.products.index', ['store' => $this->storeId()]);
    }

    protected function storeName(): string
    {
        return 'Lazada';
    }

    protected function connected(): bool
    {
        $store = LazadaStore::defaultStore()?->decrypted();
        if (! $store || ! $store->region) {
            return false;
        }
        $creds = LazadaStore::activeCredentials($store);

        return ! empty($creds['app_key']) && ! empty($creds['app_secret']) && ! empty($creds['access_token']);
    }

    protected function pricePush(array $units): array
    {
        return LazadaPushSteps::step('price', $units);
    }

    protected function sendAction(int $productId): array
    {
        return [LazadaProductController::class, 'bulkPush', []];
    }

    protected function brandValue(string $op, array $input): mixed
    {
        if ($op === 'none') {
            return [null, 'No Brand'];
        }
        $id = (int) ($input['value'] ?? 0);

        return $id > 0 ? [$id, null] : $this->refuse('brand', 'Pick a brand from the list, or No brand.');
    }

    protected function controls(): array
    {
        return [
            'category' => [
                'channel' => 'lazada',
                'storeId' => 0,
                'searchUrl' => route('ext.lazada.products.category_search'),
                'childrenUrl' => route('ext.lazada.products.category_children'),
                'pathUrl' => route('ext.lazada.products.category_path'),
                'refreshUrl' => route('ext.lazada.products.refresh_list', ['store' => $this->storeId(), 'list' => 'categories']),
                'attributesUrl' => route('ext.lazada.attributes.fetch'),
                'attributesField' => 'lazada_category_id',
            ],
            'brand' => [
                'kind' => 'lazada',
                'searchUrl' => route('ext.lazada.brands.autocomplete'),
            ],
        ];
    }
}

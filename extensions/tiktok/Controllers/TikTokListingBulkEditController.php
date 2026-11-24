<?php

namespace Extensions\TikTok\Controllers;

use App\Channels\Listings\Bulk\ListingFields;
use App\Http\Controllers\Channels\ListingBulkEditController;
use Extensions\TikTok\Models\TikTokListing;
use Extensions\TikTok\Models\TikTokStore;
use Extensions\TikTok\Services\TikTok\TikTokListingFields;
use Extensions\TikTok\Services\TikTok\TikTokPushSteps;

class TikTokListingBulkEditController extends ListingBulkEditController
{
    protected function channel(): string
    {
        return 'tiktok';
    }

    protected function fields(): ListingFields
    {
        return new TikTokListingFields($this->storeId());
    }

    protected function productsSource(): \App\Channels\Listings\ProductsSource
    {
        return new \Extensions\TikTok\Services\TikTokProductsSource($this->storeId());
    }

    protected function listingModel(): string
    {
        return TikTokListing::class;
    }

    protected function productsUrl(): string
    {
        return route('ext.tiktok.products.index', ['store' => $this->storeId()]);
    }

    protected function storeName(): string
    {
        return 'TikTok Shop';
    }

    protected function connected(): bool
    {
        return TikTokStore::credentials() !== null;
    }

    protected function pricePush(array $units): array
    {
        return TikTokPushSteps::step('price', $units);
    }

    protected function sendAction(int $productId): array
    {
        return [TikTokProductController::class, 'bulkPush', []];
    }

    protected function brandValue(string $op, array $input): mixed
    {
        if ($op === 'none') {
            return null;
        }
        $id = is_scalar($input['value'] ?? null) ? trim((string) $input['value']) : '';
        if ($id === '') {
            $this->refuse('brand', 'Pick a brand from the list.');
        }
        $name = TikTokListing::query()->withoutGlobalScopes()->where('brand_id', $id)
            ->whereNotNull('brand_name')->where('brand_name', '!=', '')->orderByDesc('id')->value('brand_name');

        return [$id, $name !== null ? (string) $name : null];
    }

    protected function controls(): array
    {
        return [
            'category' => [
                'channel' => 'tiktok',
                'storeId' => 0,
                'searchUrl' => route('ext.tiktok.products.searchCategories'),
                'childrenUrl' => route('ext.tiktok.products.category_children'),
                'pathUrl' => route('ext.tiktok.products.category_path'),
                'refreshUrl' => route('ext.tiktok.listings.refresh_list', ['store' => $this->storeId(), 'list' => 'categories']),
                'attributesUrl' => route('ext.tiktok.attributes.fetch'),
                'attributesField' => 'tiktok_category_id',
            ],
            'brand' => [
                'kind' => 'combo',
                'searchUrl' => route('ext.tiktok.products.brandsSearch'),
                'extraParam' => 'category_id',
            ],
        ];
    }
}

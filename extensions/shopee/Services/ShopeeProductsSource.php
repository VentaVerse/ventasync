<?php

namespace Extensions\Shopee\Services;

use App\Channels\Listings\ProductsSource;
use Extensions\Shopee\Services\Shopee\ShopeeListingReadiness;
use Extensions\Shopee\Services\Shopee\ShopeeListingStates;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class ShopeeProductsSource extends ProductsSource
{
    public function channel(): string
    {
        return 'shopee';
    }

    public function label(): string
    {
        return 'Shopee';
    }

    public function listingTable(): string
    {
        return 'ch_shopee_listings';
    }

    protected function titleColumn(): string
    {
        return 'item_name';
    }

    private function links(): Builder
    {
        return DB::table('ch_shopee_listing_links')->where('store_id', $this->storeId);
    }

    protected function scope(Builder $query): Builder
    {
        return $query->whereIn('p.product_id', $this->listings()->select('product_id')->union($this->links()->select('product_id')));
    }

    public function linked(Builder $query): Builder
    {
        return $query->whereIn('p.product_id', $this->links()->select('product_id'));
    }

    public function notLinked(Builder $query): Builder
    {
        return $query->whereNotIn('p.product_id', $this->links()->select('product_id'));
    }

    public function anyStatus(Builder $query): Builder
    {
        return $query->where(fn (Builder $w) => $w->where('p.status', 1)
            ->orWhereIn('p.product_id', $this->links()->whereNotNull('shopee_item_id')->select('product_id')));
    }

    protected function errored(): array
    {
        return app(ShopeeListingStates::class)->forStore($this->storeId)->erroredProductIds();
    }

    protected function catalogChanges(): array
    {
        return app(ShopeeListingStates::class)->forStore($this->storeId)->productIdsIn('drift');
    }

    protected function readinessStamps(array $ids): array
    {
        return self::stamps($ids, $this->listings(), $this->links());
    }

    protected function readinessCompute(array $ids): array
    {
        return self::readinessAnswers($ids, $ids === [] ? [] : app(ShopeeListingReadiness::class)->forProducts($ids), false);
    }
}

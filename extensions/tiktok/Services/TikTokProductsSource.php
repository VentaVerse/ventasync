<?php

namespace Extensions\TikTok\Services;

use App\Channels\Listings\ProductsSource;
use Extensions\TikTok\Services\TikTok\TikTokListingReadiness;
use Extensions\TikTok\Services\TikTok\TikTokListingStates;
use Illuminate\Database\Query\Builder;

final class TikTokProductsSource extends ProductsSource
{
    public function channel(): string
    {
        return 'tiktok';
    }

    public function label(): string
    {
        return 'TikTok Shop';
    }

    public function listingTable(): string
    {
        return 'ch_tiktok_listings';
    }

    protected function titleColumn(): string
    {
        return 'title';
    }

    private function listed(): Builder
    {
        return $this->listings()->whereNotNull('tiktok_product_id')->where('tiktok_product_id', '!=', '')->select('product_id');
    }

    public function linked(Builder $query): Builder
    {
        return $query->whereIn('p.product_id', $this->listed());
    }

    public function notLinked(Builder $query): Builder
    {
        return $query->whereNotIn('p.product_id', $this->listed());
    }

    public function anyStatus(Builder $query): Builder
    {
        return $query->where(fn (Builder $w) => $w->where('p.status', 1)->orWhereIn('p.product_id', $this->listed()));
    }

    protected function errored(): array
    {
        return app(TikTokListingStates::class)->forStore($this->storeId)->erroredProductIds();
    }

    protected function catalogChanges(): array
    {
        return app(TikTokListingStates::class)->forStore($this->storeId)->productIdsIn('drift');
    }

    protected function readinessStamps(array $ids): array
    {
        return self::stamps($ids, $this->listings());
    }

    protected function readinessCompute(array $ids): array
    {
        return self::readinessAnswers($ids, $ids === [] ? [] : app(TikTokListingReadiness::class)->forProducts($ids), false);
    }
}

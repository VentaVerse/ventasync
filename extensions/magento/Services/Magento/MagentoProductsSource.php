<?php

namespace Extensions\Magento\Services\Magento;

use App\Channels\Listings\LinkTableProductsSource;
use Illuminate\Database\Query\Builder;

final class MagentoProductsSource extends LinkTableProductsSource
{
    public function __construct(int $storeId, private readonly string $storeName = '')
    {
        parent::__construct($storeId);
    }

    public function channel(): string
    {
        return 'magento';
    }

    public function label(): string
    {
        return $this->storeName !== '' ? $this->storeName : 'Magento';
    }

    public function listingTable(): string
    {
        return 'ch_magento_listings';
    }

    protected function linkTable(): string
    {
        return 'ch_magento_listing_links';
    }

    protected function linkedRows(Builder $links): Builder
    {
        return $links->whereNull('product_variation_value_id');
    }

    protected function errored(): array
    {
        return \Extensions\Magento\Services\Magento\MagentoListingStates::for($this->storeId)->erroredProductIds();
    }

    protected function catalogChanges(): array
    {
        return \Extensions\Magento\Services\Magento\MagentoListingStates::for($this->storeId)->productIdsIn('drift');
    }

    protected function readinessStamps(array $ids): array
    {
        return self::stamps($ids);
    }

    protected function readinessCompute(array $ids): array
    {
        return self::readinessAnswers($ids, $ids === [] ? [] : \Extensions\Magento\Services\Magento\MagentoListingReadiness::forProducts($ids), false);
    }
}

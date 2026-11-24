<?php

namespace Extensions\OpenCart\Services\OpenCart;

use App\Channels\Listings\LinkTableProductsSource;

final class OpenCartProductsSource extends LinkTableProductsSource
{
    public function __construct(int $storeId, private readonly string $storeName = '')
    {
        parent::__construct($storeId);
    }

    public function channel(): string
    {
        return 'opencart';
    }

    public function label(): string
    {
        return $this->storeName !== '' ? $this->storeName : 'OpenCart';
    }

    public function listingTable(): string
    {
        return 'ch_opencart_listings';
    }

    protected function linkTable(): string
    {
        return 'ch_opencart_listing_links';
    }

    protected function links(): \Illuminate\Database\Query\Builder
    {
        return parent::links()->whereNull('unlinked_at');
    }

    protected function errored(): array
    {
        return OpenCartListingStates::for($this->storeId)->erroredProductIds();
    }

    protected function catalogChanges(): array
    {
        return OpenCartListingStates::for($this->storeId)->productIdsIn('drift');
    }

    protected function readinessStamps(array $ids): array
    {
        return self::stamps($ids);
    }

    protected function readinessCompute(array $ids): array
    {
        return self::readinessAnswers($ids, $ids === [] ? [] : OpenCartListingReadiness::forProducts($ids), false);
    }
}

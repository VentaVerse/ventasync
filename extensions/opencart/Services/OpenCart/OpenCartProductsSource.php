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

    public function offers(): array
    {
        return ['recent', 'failed', 'not_on_store'];
    }

    protected function catalogChanges(): array
    {
        return [];
    }

    protected function readinessStamps(array $ids): array
    {
        return [];
    }

    protected function readinessCompute(array $ids): array
    {
        return [];
    }
}

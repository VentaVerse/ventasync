<?php

namespace Extensions\VentaCart\Services\VentaCart;

use App\Channels\Listings\LinkTableProductsSource;
use Illuminate\Database\Query\Builder;

final class VentaCartProductsSource extends LinkTableProductsSource
{
    public function __construct(int $storeId, private readonly string $storeName = '')
    {
        parent::__construct($storeId);
    }

    public function channel(): string
    {
        return 'ventacart';
    }

    public function label(): string
    {
        return $this->storeName !== '' ? $this->storeName : 'VentaCart';
    }

    public function listingTable(): string
    {
        return 'ch_ventacart_listings';
    }

    protected function linkTable(): string
    {
        return 'ch_ventacart_listing_links';
    }

    protected function linkedRows(Builder $links): Builder
    {
        return $links->whereNotNull('ventacart_product_id');
    }

    protected function errored(): array
    {
        return \Extensions\VentaCart\Services\VentaCart\VentaCartListingStates::for($this->storeId)->erroredProductIds();
    }

    protected function catalogChanges(): array
    {
        return \Extensions\VentaCart\Services\VentaCart\VentaCartListingStates::for($this->storeId)->productIdsIn('drift');
    }

    protected function readinessStamps(array $ids): array
    {
        return self::stamps($ids, $this->listings());
    }

    protected function readinessCompute(array $ids): array
    {
        return self::readinessAnswers($ids, $ids === [] ? [] : \Extensions\VentaCart\Services\VentaCart\VentaCartListingReadiness::forProducts($ids), true);
    }
}

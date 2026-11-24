<?php

namespace Extensions\VentaCart\Services;

use App\Channels\GroupMove\MemberGroupMove;

class VentaCartGroupMove extends MemberGroupMove
{
    public function channel(): string
    {
        return 'ventacart';
    }

    protected function groupTable(): string
    {
        return 'ch_ventacart_product_groups';
    }

    protected function memberTable(): string
    {
        return 'ch_ventacart_product_group_products';
    }

    protected function groupKey(): string
    {
        return 'ventacart_product_group_id';
    }

    protected function listingTable(): ?string
    {
        return 'ch_ventacart_listings';
    }

    protected function linkTable(): ?string
    {
        return 'ch_ventacart_listing_links';
    }

    protected function memberItemColumn(): ?string
    {
        return 'ventacart_sku';
    }

    protected function reportsHistory(): bool
    {
        return true;
    }
}

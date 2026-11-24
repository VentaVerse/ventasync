<?php

namespace Extensions\Magento\Services;

use App\Channels\GroupMove\MemberGroupMove;

class MagentoGroupMove extends MemberGroupMove
{
    public function channel(): string
    {
        return 'magento';
    }

    protected function groupTable(): string
    {
        return 'ch_magento_product_groups';
    }

    protected function memberTable(): string
    {
        return 'ch_magento_product_group_products';
    }

    protected function groupKey(): string
    {
        return 'magento_product_group_id';
    }

    protected function listingTable(): ?string
    {
        return 'ch_magento_listings';
    }

    protected function linkTable(): ?string
    {
        return 'ch_magento_listing_links';
    }

    protected function memberItemColumn(): ?string
    {
        return 'magento_product_id';
    }
}

<?php

namespace Extensions\Shopee\Services;

use App\Channels\GroupMove\MemberGroupMove;

class ShopeeGroupMove extends MemberGroupMove
{
    public function channel(): string
    {
        return 'shopee';
    }

    protected function groupTable(): string
    {
        return 'ch_shopee_product_groups';
    }

    protected function memberTable(): string
    {
        return 'ch_shopee_product_group_products';
    }

    protected function groupKey(): string
    {
        return 'shopee_product_group_id';
    }

    protected function listingTable(): ?string
    {
        return 'ch_shopee_listings';
    }

    protected function linkTable(): ?string
    {
        return 'ch_shopee_listing_links';
    }

    protected function copyColumns(): array
    {
        return ['title' => 'item_name', 'description' => 'description', 'images' => 'image_order'];
    }

    protected function memberItemColumn(): ?string
    {
        return 'shopee_item_id';
    }
}

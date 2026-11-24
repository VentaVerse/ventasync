<?php

namespace Extensions\OpenCart\Services;

use App\Channels\GroupMove\MemberGroupMove;

class OpenCartGroupMove extends MemberGroupMove
{
    public function channel(): string
    {
        return 'opencart';
    }

    protected function groupTable(): string
    {
        return 'ch_opencart_product_groups';
    }

    protected function memberTable(): string
    {
        return 'ch_opencart_product_group_products';
    }

    protected function groupKey(): string
    {
        return 'opencart_product_group_id';
    }

    protected function listingTable(): string
    {
        return 'ch_opencart_listings';
    }

    protected function linkTable(): ?string
    {
        return 'ch_opencart_listing_links';
    }

    protected function liveLinks(\Illuminate\Database\Query\Builder $links): \Illuminate\Database\Query\Builder
    {
        return $links->whereNull('k.unlinked_at');
    }

    protected function memberHasStatus(): bool
    {
        return false;
    }
}

<?php

namespace Extensions\OpenCart\Services;

use App\Channels\GroupMove\MemberGroupMove;
use Illuminate\Support\Facades\DB;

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

    protected function listingTable(): ?string
    {
        return null;
    }

    protected function linkTable(): ?string
    {
        return 'ch_opencart_listing_links';
    }

    protected function memberHasStatus(): bool
    {
        return false;
    }

    protected function missingListing(): array
    {
        $out = [];
        $members = $this->ordered($this->rows()->whereNotNull('mr.store_id'))
            ->get(['mr.store_id', 'mr.product_id', 'mr.group_id', 'mr.group_name', 'mr.member_id']);
        foreach ($members as $r) {
            $out[] = [
                'source' => 'member', 'store_id' => self::int($r->store_id), 'product_id' => self::int($r->product_id),
                'group_id' => self::int($r->group_id), 'group_name' => $r->group_name, 'member_id' => self::int($r->member_id),
                'opencart_product_id' => null, 'sku' => null,
            ];
        }

        $links = DB::table('ch_opencart_listing_links')->orderBy('store_id')->orderBy('product_id')->orderBy('id')
            ->get(['store_id', 'product_id', 'opencart_product_id', 'sku']);
        foreach ($links as $r) {
            $out[] = [
                'source' => 'link', 'store_id' => self::int($r->store_id), 'product_id' => self::int($r->product_id),
                'group_id' => null, 'group_name' => null, 'member_id' => null,
                'opencart_product_id' => self::int($r->opencart_product_id), 'sku' => $r->sku,
            ];
        }

        return $out;
    }
}

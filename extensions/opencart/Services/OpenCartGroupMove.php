<?php

namespace Extensions\OpenCart\Services;

use App\Channels\GroupMove\MemberGroupMove;
use Illuminate\Database\Query\Builder;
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

    protected function listingTable(): string
    {
        return 'ch_opencart_listings';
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
        $members = $this->rows()->whereNotNull('mr.store_id')
            ->leftJoin($this->listingTable() . ' as l', $this->onListing())->whereNull('l.id');
        foreach ($this->ordered($members)->get(['mr.store_id', 'mr.product_id', 'mr.group_id', 'mr.group_name', 'mr.member_id']) as $r) {
            $out[] = [
                'source' => 'member', 'store_id' => self::int($r->store_id), 'product_id' => self::int($r->product_id),
                'group_id' => self::int($r->group_id), 'group_name' => $r->group_name, 'member_id' => self::int($r->member_id),
                'opencart_product_id' => null, 'sku' => null,
            ];
        }

        $links = DB::table('ch_opencart_listing_links as k')
            ->whereNotExists(fn (Builder $q) => $q->selectRaw('1')->from($this->listingTable() . ' as l')
                ->whereColumn('l.store_id', 'k.store_id')->whereColumn('l.product_id', 'k.product_id'));
        foreach ($links->orderBy('k.store_id')->orderBy('k.product_id')->orderBy('k.id')->get(['k.store_id', 'k.product_id', 'k.opencart_product_id', 'k.sku']) as $r) {
            $out[] = [
                'source' => 'link', 'store_id' => self::int($r->store_id), 'product_id' => self::int($r->product_id),
                'group_id' => null, 'group_name' => null, 'member_id' => null,
                'opencart_product_id' => self::int($r->opencart_product_id), 'sku' => $r->sku,
            ];
        }

        return $out;
    }
}

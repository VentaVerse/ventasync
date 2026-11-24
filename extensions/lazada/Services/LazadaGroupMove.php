<?php

namespace Extensions\Lazada\Services;

use App\Channels\GroupMove\MemberGroupMove;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class LazadaGroupMove extends MemberGroupMove
{
    public function channel(): string
    {
        return 'lazada';
    }

    protected function groupTable(): string
    {
        return 'ch_lazada_product_groups';
    }

    protected function memberTable(): string
    {
        return 'ch_lazada_product_group_products';
    }

    protected function groupKey(): string
    {
        return 'lazada_product_group_id';
    }

    protected function listingTable(): ?string
    {
        return 'ch_lazada_listings';
    }

    protected function linkTable(): ?string
    {
        return null;
    }

    protected function memberRows(): Builder
    {
        return DB::table('ch_lazada_product_group_products as m')
            ->join('ch_lazada_product_groups as g', 'g.id', '=', 'm.lazada_product_group_id')
            ->leftJoin('ch_lazada_listings as ref', 'ref.id', '=', 'm.lazada_listing_id')
            ->select(array_merge([
                'm.id as member_id', 'g.id as group_id', 'g.name as group_name', 'g.store_id as store_id',
                DB::raw('COALESCE(m.product_id, ref.product_id) as product_id'),
                'm.lazada_listing_id as listing_ref', 'ref.id as ref_listing_id', 'ref.store_id as ref_listing_store_id',
            ], $this->memberColumns()));
    }

    protected function missingListing(): array
    {
        $query = $this->rows()
            ->whereNotNull('mr.store_id')
            ->where(fn (Builder $q) => $q->whereNull('mr.ref_listing_id')
                ->orWhereNull('mr.ref_listing_store_id')
                ->orWhereColumn('mr.ref_listing_store_id', '<>', 'mr.store_id'));

        return $this->ordered($query)
            ->get(['mr.store_id', 'mr.product_id', 'mr.group_id', 'mr.group_name', 'mr.member_id', 'mr.listing_ref', 'mr.ref_listing_id', 'mr.ref_listing_store_id'])
            ->map(fn ($r) => [
                'store_id' => self::int($r->store_id),
                'product_id' => self::int($r->product_id),
                'group_id' => self::int($r->group_id),
                'group_name' => $r->group_name,
                'member_id' => self::int($r->member_id),
                'lazada_listing_id' => self::int($r->listing_ref),
                'listing_store_id' => $r->ref_listing_id === null ? null : self::int($r->ref_listing_store_id),
            ])->all();
    }
}

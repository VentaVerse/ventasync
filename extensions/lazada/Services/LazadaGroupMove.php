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

    protected function copyColumns(): array
    {
        return ['title' => 'item_name', 'description' => 'description', 'images' => 'image_order'];
    }

    protected function membersWithoutOwnProduct(array $memberIds): array
    {
        $out = [];
        foreach (array_chunk($memberIds, 1000) as $chunk) {
            foreach (DB::table('ch_lazada_product_group_products')->whereIn('id', $chunk)->whereNull('product_id')->pluck('id') as $id) {
                $out[] = (int) $id;
            }
        }

        return $out;
    }

    protected function memberRows(): Builder
    {
        return DB::table('ch_lazada_product_group_products as m')
            ->join('ch_lazada_product_groups as g', 'g.id', '=', 'm.lazada_product_group_id')
            ->leftJoin('ch_lazada_listings as ref', 'ref.id', '=', 'm.lazada_listing_id')
            ->select(array_merge([
                'm.id as member_id', 'g.id as group_id', 'g.name as group_name', 'g.store_id as store_id',
                DB::raw('COALESCE(m.product_id, ref.product_id) as product_id'),
                'm.lazada_listing_id as listing_ref', 'ref.id as ref_listing_id', 'ref.store_id as ref_listing_store_id', 'ref.product_id as ref_listing_product_id',
            ], $this->memberColumns()));
    }

    public function report(): array
    {
        return parent::report() + ['stale_member_link' => $this->staleMemberLink()];
    }

    private function staleMemberLink(): array
    {
        $query = $this->rows()
            ->select(['mr.*'])
            ->selectSub(fn (Builder $q) => $q->from('ch_lazada_listings as l')->selectRaw('MIN(l.id)')
                ->whereColumn('l.store_id', 'mr.store_id')->whereColumn('l.product_id', 'mr.product_id'), 'store_listing_id')
            ->whereNotNull('mr.store_id')
            ->where(fn (Builder $q) => $q->whereNull('mr.ref_listing_id')
                ->orWhereNull('mr.ref_listing_store_id')
                ->orWhereColumn('mr.ref_listing_store_id', '<>', 'mr.store_id')
                ->orWhereNull('mr.ref_listing_product_id')
                ->orWhereColumn('mr.ref_listing_product_id', '<>', 'mr.product_id'));

        return $this->ordered($query)->get()
            ->map(fn ($r) => [
                'store_id' => self::int($r->store_id),
                'product_id' => self::int($r->product_id),
                'group_id' => self::int($r->group_id),
                'member_id' => self::int($r->member_id),
                'lazada_listing_id' => self::int($r->listing_ref),
                'points_at' => $r->ref_listing_id === null ? 'no listing'
                    : 'store ' . ($r->ref_listing_store_id ?? 'none') . ', product ' . ($r->ref_listing_product_id ?? 'none'),
                'listing_on_store_id' => self::int($r->store_listing_id),
            ])->all();
    }
}

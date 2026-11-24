<?php

namespace Extensions\TikTok\Services;

use App\Channels\GroupMove\MemberGroupMove;

class TikTokGroupMove extends MemberGroupMove
{
    private ?array $tiktokRows = null;

    public function channel(): string
    {
        return 'tiktok';
    }

    protected function groupTable(): string
    {
        return 'ch_tiktok_product_groups';
    }

    protected function memberTable(): string
    {
        return 'ch_tiktok_product_group_products';
    }

    protected function groupKey(): string
    {
        return 'tiktok_product_group_id';
    }

    protected function listingTable(): ?string
    {
        return 'ch_tiktok_listings';
    }

    protected function linkTable(): ?string
    {
        return null;
    }

    public function report(): array
    {
        $this->tiktokRows = null;

        return parent::report();
    }

    protected function memberColumns(): array
    {
        return array_merge(parent::memberColumns(), ['m.tiktok_product_id', 'm.tiktok_sku_id']);
    }

    protected function tiktokIds(): array
    {
        return $this->tiktokRows()['ids'];
    }

    protected function tiktokConflicts(): array
    {
        return $this->tiktokRows()['conflicts'];
    }

    private function tiktokRows(): array
    {
        if ($this->tiktokRows !== null) {
            return $this->tiktokRows;
        }

        $query = $this->rows()
            ->leftJoin('ch_tiktok_listings as l', $this->onListing())
            ->whereNotNull('mr.store_id')
            ->where(fn ($q) => $q->whereNotNull('mr.tiktok_product_id')->orWhereNotNull('mr.tiktok_sku_id'));

        $ids = [];
        $conflicts = [];
        $rows = $this->ordered($query)->get([
            'mr.store_id', 'mr.product_id', 'mr.member_id', 'mr.group_id', 'mr.last_pushed_at',
            'mr.tiktok_product_id', 'mr.tiktok_sku_id',
            'l.id as listing_id', 'l.tiktok_product_id as listing_tiktok_product_id', 'l.tiktok_sku_id as listing_tiktok_sku_id',
        ]);
        foreach ($rows as $r) {
            $memberId = trim((string) $r->tiktok_product_id);
            $listingId = trim((string) $r->listing_tiktok_product_id);

            if ($memberId !== '' && $listingId !== '' && $memberId !== $listingId) {
                $conflicts[] = [
                    'store_id' => self::int($r->store_id),
                    'product_id' => self::int($r->product_id),
                    'listing_id' => self::int($r->listing_id),
                    'listing_tiktok_product_id' => $listingId,
                    'member_tiktok_product_id' => $memberId,
                    'member_id' => self::int($r->member_id),
                    'group_id' => self::int($r->group_id),
                ];

                continue;
            }

            $copies = [];
            if ($memberId !== '' && $listingId === '') {
                $copies[] = 'tiktok_product_id';
            }
            if (! self::blankMap($r->tiktok_sku_id) && self::blankMap($r->listing_tiktok_sku_id)) {
                $copies[] = 'tiktok_sku_id';
            }
            if ($copies === []) {
                continue;
            }
            $ids[] = [
                'store_id' => self::int($r->store_id),
                'product_id' => self::int($r->product_id),
                'listing_id' => self::int($r->listing_id),
                'member_id' => self::int($r->member_id),
                'member_tiktok_product_id' => $memberId === '' ? null : $memberId,
                'member_tiktok_sku_id' => self::blankMap($r->tiktok_sku_id) ? null : (string) $r->tiktok_sku_id,
                'member_last_pushed_at' => $r->last_pushed_at,
                'copies' => implode(', ', $copies),
            ];
        }

        return $this->tiktokRows = ['ids' => $ids, 'conflicts' => $conflicts];
    }

    private static function blankMap(mixed $value): bool
    {
        return self::blank($value) || in_array(trim((string) $value), ['[]', '{}', 'null'], true);
    }
}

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

    protected function copyColumns(): array
    {
        return ['title' => 'title', 'description' => 'description', 'images' => 'image_order'];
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
        ])->groupBy(fn ($r) => $r->store_id . ':' . $r->product_id);

        foreach ($rows as $pair) {
            $first = $pair->first();
            $listingId = trim((string) $first->listing_tiktok_product_id);
            $memberIds = $pair->map(fn ($r) => trim((string) $r->tiktok_product_id))->filter(fn ($v) => $v !== '')->unique()->values();

            if ($listingId === '' && $memberIds->count() > 1) {
                $conflicts[] = $this->conflict($first, 'members_disagree', null, $memberIds->implode(', '),
                    $pair->pluck('member_id')->implode(', '), $pair->pluck('group_id')->unique()->implode(', '));

                continue;
            }

            foreach ($pair as $r) {
                $memberId = trim((string) $r->tiktok_product_id);

                if ($memberId !== '' && $listingId !== '' && $memberId !== $listingId) {
                    $conflicts[] = $this->conflict($r, 'product_id', $listingId, $memberId, (string) $r->member_id, (string) $r->group_id);

                    continue;
                }

                $memberMap = self::map($r->tiktok_sku_id);
                $listingMap = self::map($r->listing_tiktok_sku_id);
                if ($memberMap !== null && $listingMap !== null && $memberMap !== $listingMap) {
                    $conflicts[] = $this->conflict($r, 'sku_map', (string) $r->listing_tiktok_sku_id, (string) $r->tiktok_sku_id, (string) $r->member_id, (string) $r->group_id);

                    continue;
                }

                $copies = [];
                if ($memberId !== '' && $listingId === '') {
                    $copies[] = 'tiktok_product_id';
                }
                if ($memberMap !== null && $listingMap === null) {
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
                    'member_tiktok_sku_id' => $memberMap === null ? null : (string) $r->tiktok_sku_id,
                    'member_last_pushed_at' => $r->last_pushed_at,
                    'copies' => implode(', ', $copies),
                ];
            }
        }

        return $this->tiktokRows = ['ids' => $ids, 'conflicts' => $conflicts];
    }

    private function conflict(object $r, string $conflict, ?string $listingValue, string $memberValue, string $memberIds, string $groupIds): array
    {
        return [
            'store_id' => self::int($r->store_id),
            'product_id' => self::int($r->product_id),
            'conflict' => $conflict,
            'listing_id' => self::int($r->listing_id),
            'listing_value' => $listingValue,
            'member_value' => $memberValue,
            'member_ids' => $memberIds,
            'group_ids' => $groupIds,
        ];
    }

    private static function map(mixed $value): ?string
    {
        if (self::blank($value)) {
            return null;
        }
        $raw = trim((string) $value);
        $decoded = json_decode($raw, true);
        if (! is_array($decoded)) {
            return $raw === 'null' ? null : $raw;
        }
        if ($decoded === []) {
            return null;
        }

        return json_encode(self::canonical($decoded));
    }

    private static function canonical(array $value): array
    {
        ksort($value);

        return array_map(fn ($v) => is_array($v) ? self::canonical($v) : (string) $v, $value);
    }
}

<?php

namespace App\Channels\GroupMove;

use App\Channels\Listings\CatalogCopy;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

abstract class MemberGroupMove implements GroupMoveChannel
{
    protected const REPORT_ONLY = ['tiktok_conflicts', 'null_store', 'duplicate_listings', 'id_without_link', 'stale_member_link'];

    abstract public function channel(): string;

    abstract protected function groupTable(): string;

    abstract protected function memberTable(): string;

    abstract protected function groupKey(): string;

    abstract protected function listingTable(): string;

    abstract protected function linkTable(): ?string;

    protected function memberItemColumn(): ?string
    {
        return null;
    }

    protected function memberHasStatus(): bool
    {
        return true;
    }

    protected function reportsHistory(): bool
    {
        return false;
    }

    public function available(): bool
    {
        return Schema::hasTable($this->groupTable()) && Schema::hasTable($this->memberTable()) && Schema::hasTable($this->listingTable());
    }

    public function report(): array
    {
        $this->newestMember = [];

        return [
            'missing_listing' => $this->missingListing(),
            'tiktok_ids' => $this->tiktokIds(),
            'tiktok_conflicts' => $this->tiktokConflicts(),
            'two_memberships' => $this->twoMemberships(),
            'null_store' => $this->nullStore(),
            'duplicate_listings' => $this->duplicateListings(),
            'history_only_on_member' => $this->historyOnlyOnMember(),
            'id_without_link' => $this->idWithoutLink(),
            'group_names' => $this->groupNames(),
        ];
    }

    public function move(bool $dryRun): array
    {
        $report = $this->report();
        $counts = ['listings_created' => 0, 'tiktok_ids_copied' => 0, 'history_copied' => 0, 'conflicts_skipped' => 0];
        foreach (self::REPORT_ONLY as $key) {
            $counts['conflicts_skipped'] += count($report[$key] ?? []);
        }

        $skipped = 0;
        $plan = $this->plan($report, $skipped);
        $counts['conflicts_skipped'] += $skipped;

        foreach ($plan as $storeId => $pairs) {
            $apply = function () use ($storeId, $pairs, $dryRun): array {
                $done = ['listings_created' => 0, 'tiktok_ids_copied' => 0, 'history_copied' => 0];
                foreach ($pairs as $productId => $step) {
                    if ($step['create'] && ($dryRun || $this->create((int) $storeId, (int) $productId))) {
                        $done['listings_created']++;
                    }
                    if ($step['tiktok'] !== [] && ($dryRun || $this->copyTikTok((int) $storeId, (int) $productId, $step['tiktok']))) {
                        $done['tiktok_ids_copied']++;
                    }
                    if ($step['history'] !== [] && ($dryRun || $this->copyHistory((int) $storeId, (int) $productId, $step['history']))) {
                        $done['history_copied']++;
                    }
                }

                return $done;
            };

            foreach ($dryRun ? $apply() : DB::transaction($apply) as $key => $n) {
                $counts[$key] += $n;
            }
        }

        return $counts;
    }

    /** @var array<string, int> newest member per store and product, from the two memberships query */
    private array $newestMember = [];

    protected function copyColumns(): array
    {
        return ['title' => 'name', 'description' => 'description', 'images' => 'image_order'];
    }

    protected function storeTable(): string
    {
        return 'ch_' . $this->channel() . '_stores';
    }

    /** @param list<int> $memberIds @return list<int> members whose own row does not say which product they hold */
    protected function membersWithoutOwnProduct(array $memberIds): array
    {
        return [];
    }

    /** @return array<int, array<int, array{create: bool, tiktok: array<string, string>, history: array<string, mixed>}>> */
    private function plan(array $report, int &$skipped): array
    {
        $duplicates = [];
        foreach ($report['duplicate_listings'] as $r) {
            $duplicates[$r['store_id'] . ':' . $r['product_id']] = true;
        }

        $missing = $report['missing_listing'];
        $stores = $this->existing($this->storeTable(), 'id', array_column($missing, 'store_id'));
        $products = $this->existing('products', 'product_id', array_column($missing, 'product_id'));
        $refused = array_flip($this->membersWithoutOwnProduct(array_values(array_filter(array_column($missing, 'member_id')))));

        $plan = [];
        $step = fn () => ['create' => false, 'tiktok' => [], 'history' => []];
        foreach ($missing as $r) {
            $store = $r['store_id'];
            $product = $r['product_id'];
            if ($store === null || $product === null || isset($refused[(int) ($r['member_id'] ?? 0)])
                || ! isset($stores[$store]) || ! isset($products[$product])) {
                $skipped++;

                continue;
            }
            $plan[$store][$product] ??= $step();
            $plan[$store][$product]['create'] = true;
        }

        $target = function (array $r) use (&$plan, $duplicates, $step): bool {
            $store = $r['store_id'];
            $product = $r['product_id'];
            if ($store === null || $product === null || isset($duplicates[$store . ':' . $product])) {
                return false;
            }
            if ($r['listing_id'] === null && ! ($plan[$store][$product]['create'] ?? false)) {
                return false;
            }
            $plan[$store][$product] ??= $step();

            return true;
        };

        foreach ($report['tiktok_ids'] as $r) {
            if (! $target($r)) {
                $skipped++;

                continue;
            }
            $copy = &$plan[$r['store_id']][$r['product_id']]['tiktok'];
            $copies = explode(', ', (string) $r['copies']);
            if (in_array('tiktok_product_id', $copies, true) && $r['member_tiktok_product_id'] !== null) {
                $copy['tiktok_product_id'] ??= (string) $r['member_tiktok_product_id'];
            }
            if (in_array('tiktok_sku_id', $copies, true) && $r['member_tiktok_sku_id'] !== null) {
                $copy['tiktok_sku_id'] ??= (string) $r['member_tiktok_sku_id'];
            }
            unset($copy);
        }

        foreach ($report['history_only_on_member'] as $r) {
            if (! $target($r)) {
                $skipped++;

                continue;
            }
            $key = $r['store_id'] . ':' . $r['product_id'];
            $copy = &$plan[$r['store_id']][$r['product_id']]['history'];
            $copies = explode(', ', (string) $r['copies']);
            $used = false;
            if (in_array('last_pushed_at', $copies, true) && $r['member_last_pushed_at'] !== null) {
                $at = (string) $r['member_last_pushed_at'];
                if (! isset($copy['last_pushed_at']) || strcmp($at, $copy['last_pushed_at']) > 0) {
                    $copy['last_pushed_at'] = $at;
                }
                $used = true;
            }
            if (in_array('push_error', $copies, true)) {
                $newest = $this->newestMember[$key] ?? null;
                if (($newest === null || $newest === $r['member_id']) && ! isset($copy['last_push_error'])) {
                    $copy['last_push_error'] = mb_substr((string) $r['member_push_error'], 0, 480);
                    $copy['last_push_failed_at'] = $r['member_last_pushed_at'];
                    $used = true;
                } elseif (! $used) {
                    $skipped++;
                }
            }
            unset($copy);
        }

        foreach ($plan as $store => $pairs) {
            foreach ($pairs as $product => $s) {
                if (! $s['create'] && $s['tiktok'] === [] && $s['history'] === []) {
                    unset($plan[$store][$product]);
                }
            }
        }
        ksort($plan);

        return array_filter($plan);
    }

    /** @return array<int, true> */
    private function existing(string $table, string $key, array $ids): array
    {
        $ids = array_values(array_unique(array_filter($ids, fn ($v) => $v !== null)));
        if ($ids === []) {
            return [];
        }
        if (! Schema::hasTable($table)) {
            return array_fill_keys($ids, true);
        }
        $out = [];
        foreach (array_chunk($ids, 1000) as $chunk) {
            foreach (DB::table($table)->whereIn($key, $chunk)->pluck($key) as $id) {
                $out[(int) $id] = true;
            }
        }

        return $out;
    }

    private function listingQuery(int $storeId, int $productId): Builder
    {
        return DB::table($this->listingTable())->where('store_id', $storeId)->where('product_id', $productId);
    }

    private function create(int $storeId, int $productId): bool
    {
        if ($this->listingQuery($storeId, $productId)->exists()) {
            return false;
        }

        $cols = $this->copyColumns();
        $row = (object) ['product_id' => $productId, $cols['title'] => null, $cols['description'] => null, $cols['images'] => null];
        CatalogCopy::fill($row, $cols);
        $images = $row->{$cols['images']};
        $now = now();

        return DB::table($this->listingTable())->insertOrIgnore([
            'store_id' => $storeId,
            'product_id' => $productId,
            $cols['title'] => $row->{$cols['title']},
            $cols['description'] => $row->{$cols['description']},
            $cols['images'] => is_array($images) ? json_encode($images) : $images,
            'catalog_seen_at' => $row->catalog_seen_at ?? $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]) > 0;
    }

    private function copyTikTok(int $storeId, int $productId, array $copy): bool
    {
        $changed = false;
        if (isset($copy['tiktok_product_id'])) {
            $changed = $this->listingQuery($storeId, $productId)
                ->where(fn (Builder $q) => $q->whereNull('tiktok_product_id')->orWhereRaw("TRIM(tiktok_product_id) = ''"))
                ->update(['tiktok_product_id' => $copy['tiktok_product_id'], 'updated_at' => now()]) > 0;
        }
        if (isset($copy['tiktok_sku_id'])) {
            $changed = $this->listingQuery($storeId, $productId)
                ->where(fn (Builder $q) => $q->whereNull('tiktok_sku_id')->orWhereRaw("TRIM(tiktok_sku_id) IN ('', 'null', '[]', '{}')"))
                ->update(['tiktok_sku_id' => $copy['tiktok_sku_id'], 'updated_at' => now()]) > 0 || $changed;
        }

        return $changed;
    }

    private function copyHistory(int $storeId, int $productId, array $copy): bool
    {
        $changed = false;
        if (isset($copy['last_pushed_at'])) {
            $changed = $this->listingQuery($storeId, $productId)->whereNull('last_pushed_at')
                ->update(['last_pushed_at' => $copy['last_pushed_at'], 'updated_at' => now()]) > 0;
        }
        if (isset($copy['last_push_error'])) {
            $changed = $this->listingQuery($storeId, $productId)
                ->where(fn (Builder $q) => $q->whereNull('last_push_error')->orWhereRaw("TRIM(last_push_error) = ''"))
                ->update([
                    'last_push_error' => $copy['last_push_error'],
                    'last_push_failed_at' => $copy['last_push_failed_at'] ?? now(),
                    'updated_at' => now(),
                ]) > 0 || $changed;
        }

        return $changed;
    }

    protected function memberColumns(): array
    {
        $columns = $this->memberHasStatus() ? ['m.sync_status', 'm.last_pushed_at', 'm.push_error'] : [];
        if ($this->memberItemColumn() !== null) {
            $columns[] = 'm.' . $this->memberItemColumn() . ' as item_id';
        }

        return $columns;
    }

    protected function memberRows(): Builder
    {
        return DB::table($this->memberTable() . ' as m')
            ->join($this->groupTable() . ' as g', 'g.id', '=', 'm.' . $this->groupKey())
            ->select(array_merge([
                'm.id as member_id', 'g.id as group_id', 'g.name as group_name',
                'g.store_id as store_id', 'm.product_id as product_id',
            ], $this->memberColumns()));
    }

    protected function rows(): Builder
    {
        return DB::query()->fromSub($this->memberRows(), 'mr');
    }

    protected function onListing(string $alias = 'l'): \Closure
    {
        return fn (JoinClause $join) => $join->on("{$alias}.store_id", '=', 'mr.store_id')->on("{$alias}.product_id", '=', 'mr.product_id');
    }

    protected function ordered(Builder $query): Builder
    {
        $query->orderBy('mr.store_id')->orderBy('mr.product_id');
        if ($this->memberHasStatus()) {
            $query->orderByDesc('mr.last_pushed_at');
        }

        return $query->orderBy('mr.member_id');
    }

    protected function missingListing(): array
    {
        $query = $this->rows()
            ->leftJoin($this->listingTable() . ' as l', $this->onListing())
            ->whereNull('l.id')
            ->whereNotNull('mr.store_id');

        $links = $this->linksWithoutListing();

        $out = [];
        $members = [];
        foreach ($this->ordered($query)->get(['mr.store_id', 'mr.product_id', 'mr.group_id', 'mr.group_name', 'mr.member_id']) as $r) {
            $key = $r->store_id . ':' . $r->product_id;
            $members[$key] = true;
            $out[] = [
                'source' => isset($links[$key]) ? 'both' : 'member',
                'store_id' => self::int($r->store_id),
                'product_id' => self::int($r->product_id),
                'group_id' => self::int($r->group_id),
                'group_name' => $r->group_name,
                'member_id' => self::int($r->member_id),
                'link_ids' => $links[$key] ?? null,
            ];
        }

        foreach ($links as $key => $ids) {
            if (isset($members[$key])) {
                continue;
            }
            [$store, $product] = explode(':', $key);
            $out[] = [
                'source' => 'link',
                'store_id' => (int) $store,
                'product_id' => (int) $product,
                'group_id' => null,
                'group_name' => null,
                'member_id' => null,
                'link_ids' => $ids,
            ];
        }

        return $out;
    }

    protected function liveLinks(Builder $links): Builder
    {
        return $links;
    }

    /** @return array<string, string> link ids per "store:product" that has a link and no listing */
    private function linksWithoutListing(): array
    {
        if ($this->linkTable() === null || ! Schema::hasTable($this->linkTable())) {
            return [];
        }

        $rows = $this->liveLinks(DB::table($this->linkTable() . ' as k'))
            ->whereNotNull('k.store_id')->whereNotNull('k.product_id')
            ->whereNotExists(fn (Builder $q) => $q->selectRaw('1')->from($this->listingTable() . ' as l')
                ->whereColumn('l.store_id', 'k.store_id')->whereColumn('l.product_id', 'k.product_id'))
            ->orderBy('k.store_id')->orderBy('k.product_id')->orderBy('k.id')
            ->get(['k.id', 'k.store_id', 'k.product_id']);

        $out = [];
        foreach ($rows as $r) {
            $key = (int) $r->store_id . ':' . (int) $r->product_id;
            $out[$key] = isset($out[$key]) ? $out[$key] . ', ' . $r->id : (string) $r->id;
        }

        return $out;
    }

    protected function tiktokIds(): array
    {
        return [];
    }

    protected function tiktokConflicts(): array
    {
        return [];
    }

    protected function twoMemberships(): array
    {
        $pairs = $this->rows()
            ->whereNotNull('mr.store_id')->whereNotNull('mr.product_id')
            ->groupBy('mr.store_id', 'mr.product_id')
            ->havingRaw('COUNT(*) > 1')
            ->select('mr.store_id', 'mr.product_id');

        $query = $this->rows()->joinSub($pairs, 'd', fn (JoinClause $join) => $join
            ->on('d.store_id', '=', 'mr.store_id')->on('d.product_id', '=', 'mr.product_id'));

        $out = [];
        foreach ($this->ordered($query)->get() as $r) {
            $key = $r->store_id . ':' . $r->product_id;
            if (! isset($out[$key])) {
                $this->newestMember[$key] = (int) $r->member_id;
                $out[$key] = [
                    'store_id' => self::int($r->store_id),
                    'product_id' => self::int($r->product_id),
                    'memberships' => 0,
                    'group_ids' => [],
                    'group_names' => [],
                ];
                if ($this->memberHasStatus()) {
                    $out[$key]['newest_sync_status'] = $r->sync_status;
                }
            }
            $out[$key]['memberships']++;
            $out[$key]['group_ids'][] = (string) $r->group_id;
            $out[$key]['group_names'][] = (string) $r->group_name;
        }

        return array_values(array_map(function (array $row) {
            $row['group_ids'] = implode(', ', $row['group_ids']);
            $row['group_names'] = implode(', ', $row['group_names']);

            return $row;
        }, $out));
    }

    protected function nullStore(): array
    {
        $out = [];
        foreach (DB::table($this->listingTable())->whereNull('store_id')->orderBy('id')->get(['id', 'product_id']) as $r) {
            $out[] = [
                'source' => 'listing', 'store_id' => null, 'product_id' => self::int($r->product_id),
                'listing_id' => self::int($r->id), 'group_id' => null, 'group_name' => null,
            ];
        }

        $members = $this->rows()->whereNull('mr.store_id')->orderBy('mr.group_id')->orderBy('mr.product_id')->orderBy('mr.member_id');
        foreach ($members->get(['mr.product_id', 'mr.group_id', 'mr.group_name']) as $r) {
            $out[] = [
                'source' => 'group', 'store_id' => null, 'product_id' => self::int($r->product_id),
                'listing_id' => null, 'group_id' => self::int($r->group_id), 'group_name' => $r->group_name,
            ];
        }

        return $out;
    }

    protected function duplicateListings(): array
    {
        $pairs = DB::table($this->listingTable())
            ->whereNotNull('store_id')->whereNotNull('product_id')
            ->groupBy('store_id', 'product_id')
            ->havingRaw('COUNT(*) > 1')
            ->select('store_id', 'product_id');

        $rows = DB::table($this->listingTable() . ' as l')
            ->joinSub($pairs, 'd', fn (JoinClause $join) => $join
                ->on('d.store_id', '=', 'l.store_id')->on('d.product_id', '=', 'l.product_id'))
            ->orderBy('l.store_id')->orderBy('l.product_id')->orderBy('l.id')
            ->get(['l.id', 'l.store_id', 'l.product_id']);

        $out = [];
        foreach ($rows as $r) {
            $key = $r->store_id . ':' . $r->product_id;
            $out[$key] ??= ['store_id' => self::int($r->store_id), 'product_id' => self::int($r->product_id), 'listings' => 0, 'listing_ids' => []];
            $out[$key]['listings']++;
            $out[$key]['listing_ids'][] = (string) $r->id;
        }

        return array_values(array_map(fn (array $row) => array_replace($row, ['listing_ids' => implode(', ', $row['listing_ids'])]), $out));
    }

    protected function historyOnlyOnMember(): array
    {
        if (! $this->reportsHistory()) {
            return [];
        }

        $query = $this->rows()
            ->leftJoin($this->listingTable() . ' as l', $this->onListing())
            ->whereNotNull('mr.store_id')
            ->where(fn (Builder $q) => $q
                ->where(fn (Builder $q) => $q->whereNotNull('mr.last_pushed_at')
                    ->where(fn (Builder $q) => $q->whereNull('l.id')->orWhereNull('l.last_pushed_at')))
                ->orWhere(fn (Builder $q) => $q->whereIn('mr.sync_status', ['error', 'failed'])->whereNotNull('mr.push_error')
                    ->where(fn (Builder $q) => $q->whereNull('l.id')->orWhereNull('l.last_push_error')->orWhere('l.last_push_error', ''))
                    ->where(fn (Builder $q) => $q->whereNull('l.id')->orWhereNull('l.last_pushed_at')->orWhereColumn('l.last_pushed_at', '<=', 'mr.last_pushed_at'))));

        $out = [];
        $rows = $this->ordered($query)->get([
            'mr.store_id', 'mr.product_id', 'mr.member_id', 'mr.sync_status', 'mr.last_pushed_at', 'mr.push_error',
            'l.id as listing_id', 'l.last_pushed_at as listing_last_pushed_at', 'l.last_push_error as listing_last_push_error',
        ]);
        foreach ($rows as $r) {
            $copies = [];
            if ($r->last_pushed_at !== null && ($r->listing_id === null || $r->listing_last_pushed_at === null)) {
                $copies[] = 'last_pushed_at';
            }
            $error = in_array((string) $r->sync_status, ['error', 'failed'], true) && ! self::blank($r->push_error)
                && ($r->listing_id === null || self::blank($r->listing_last_push_error))
                && ($r->listing_id === null || $r->listing_last_pushed_at === null
                    || ($r->last_pushed_at !== null && strcmp((string) $r->listing_last_pushed_at, (string) $r->last_pushed_at) <= 0));
            if ($error) {
                $copies[] = 'push_error';
            }
            if ($copies === []) {
                continue;
            }
            $out[] = [
                'store_id' => self::int($r->store_id),
                'product_id' => self::int($r->product_id),
                'listing_id' => self::int($r->listing_id),
                'member_id' => self::int($r->member_id),
                'member_last_pushed_at' => $r->last_pushed_at,
                'member_push_error' => $error ? trim((string) $r->push_error) : null,
                'copies' => implode(', ', $copies),
            ];
        }

        return $out;
    }

    protected function idWithoutLink(): array
    {
        if ($this->linkTable() === null || $this->memberItemColumn() === null) {
            return [];
        }

        $query = $this->rows()
            ->whereNotNull('mr.store_id')
            ->whereNotNull('mr.item_id')
            ->whereNotExists(fn (Builder $q) => $q->selectRaw('1')->from($this->linkTable() . ' as lk')
                ->whereColumn('lk.store_id', 'mr.store_id')->whereColumn('lk.product_id', 'mr.product_id'));

        return $this->ordered($query)
            ->get(['mr.store_id', 'mr.product_id', 'mr.item_id', 'mr.group_id', 'mr.member_id'])
            ->reject(fn ($r) => self::blank($r->item_id) || (string) $r->item_id === '0')
            ->map(fn ($r) => [
                'store_id' => self::int($r->store_id),
                'product_id' => self::int($r->product_id),
                'item_id' => (string) $r->item_id,
                'group_id' => self::int($r->group_id),
                'member_id' => self::int($r->member_id),
            ])->values()->all();
    }

    protected function groupNames(): array
    {
        return DB::table($this->groupTable() . ' as g')
            ->leftJoin($this->memberTable() . ' as m', 'm.' . $this->groupKey(), '=', 'g.id')
            ->groupBy('g.id', 'g.store_id', 'g.name')
            ->orderBy('g.store_id')->orderBy('g.name')->orderBy('g.id')
            ->get(['g.store_id', 'g.id', 'g.name', DB::raw('COUNT(m.id) as members')])
            ->map(fn ($r) => [
                'store_id' => self::int($r->store_id),
                'group_id' => self::int($r->id),
                'name' => $r->name,
                'members' => (int) $r->members,
            ])->all();
    }

    protected static function int(mixed $value): ?int
    {
        return $value === null ? null : (int) $value;
    }

    protected static function blank(mixed $value): bool
    {
        return $value === null || trim((string) $value) === '';
    }
}

<?php

namespace App\Channels\GroupMove;

use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

abstract class MemberGroupMove implements GroupMoveChannel
{
    abstract public function channel(): string;

    abstract protected function groupTable(): string;

    abstract protected function memberTable(): string;

    abstract protected function groupKey(): string;

    abstract protected function listingTable(): ?string;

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
        return Schema::hasTable($this->groupTable()) && Schema::hasTable($this->memberTable());
    }

    public function report(): array
    {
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
        throw new \LogicException('Moving ' . $this->channel() . ' group rows is not built yet. Run without --run for the report.');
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
        if ($this->listingTable() === null) {
            return [];
        }

        $query = $this->rows()
            ->leftJoin($this->listingTable() . ' as l', $this->onListing())
            ->whereNull('l.id')
            ->whereNotNull('mr.store_id');

        return $this->ordered($query)
            ->get(['mr.store_id', 'mr.product_id', 'mr.group_id', 'mr.group_name', 'mr.member_id'])
            ->map(fn ($r) => [
                'store_id' => self::int($r->store_id),
                'product_id' => self::int($r->product_id),
                'group_id' => self::int($r->group_id),
                'group_name' => $r->group_name,
                'member_id' => self::int($r->member_id),
            ])->all();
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
        if ($this->listingTable() !== null) {
            foreach (DB::table($this->listingTable())->whereNull('store_id')->orderBy('id')->get(['id', 'product_id']) as $r) {
                $out[] = [
                    'source' => 'listing', 'store_id' => null, 'product_id' => self::int($r->product_id),
                    'listing_id' => self::int($r->id), 'group_id' => null, 'group_name' => null,
                ];
            }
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
        if ($this->listingTable() === null) {
            return [];
        }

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
        if (! $this->reportsHistory() || $this->listingTable() === null) {
            return [];
        }

        $query = $this->rows()
            ->leftJoin($this->listingTable() . ' as l', $this->onListing())
            ->whereNotNull('mr.store_id')
            ->where(fn (Builder $q) => $q
                ->where(fn (Builder $q) => $q->whereNotNull('mr.last_pushed_at')
                    ->where(fn (Builder $q) => $q->whereNull('l.id')->orWhereNull('l.last_pushed_at')))
                ->orWhere(fn (Builder $q) => $q->whereIn('mr.sync_status', ['error', 'failed'])->whereNotNull('mr.push_error')
                    ->where(fn (Builder $q) => $q->whereNull('l.id')->orWhereNull('l.last_push_error')->orWhere('l.last_push_error', ''))));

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
                && ($r->listing_id === null || self::blank($r->listing_last_push_error));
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

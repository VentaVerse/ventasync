<?php

namespace App\Support\Customers\Usage;

use App\Support\Customers\Contracts\GroupUsageSource;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Rows of one table holding a JSON list of group ids in one or more columns (an include list
 * and an exclude list, say), counted per group. A row counts once for a group however many of
 * its columns name it. Ids stored as numbers and as numeric strings both count. Only rows
 * matching $where are read; a table that does not exist counts nothing.
 */
final class JsonUsage implements GroupUsageSource
{
    private const CHUNK = 500;

    /**
     * @param  list<string>  $columns
     * @param  array<string, scalar>  $where
     */
    private function __construct(
        private readonly string $kind,
        private readonly string $one,
        private readonly string $many,
        private readonly string $table,
        private readonly array $columns,
        private readonly array $where,
        private readonly string $key,
    ) {}

    /**
     * @param  list<string>  $columns  the JSON columns, each a list of group ids
     * @param  array<string, scalar>  $where  column => value pairs every counted row must match
     */
    public static function table(string $kind, string $one, string $many, string $table, array $columns, array $where = [], string $key = 'id'): self
    {
        return new self($kind, $one, $many, $table, array_values($columns), $where, $key);
    }

    public function kind(): string
    {
        return $this->kind;
    }

    public function nouns(): array
    {
        return [$this->one, $this->many];
    }

    public function counts(array $groupIds): array
    {
        $wanted = array_flip(array_map('intval', $groupIds));
        if ($wanted === [] || ! Schema::hasTable($this->table)) {
            return [];
        }

        $columns = array_values(array_filter($this->columns, fn (string $column): bool => Schema::hasColumn($this->table, $column)));
        if ($columns === []) {
            return [];
        }

        $query = DB::table($this->table)->select([$this->key, ...$columns]);
        foreach ($this->where as $column => $value) {
            $query->where($column, $value);
        }
        $query->where(function ($any) use ($columns): void {
            foreach ($columns as $column) {
                $any->orWhereNotNull($column);
            }
        });

        $out = [];
        foreach ($query->lazyById(self::CHUNK, $this->key) as $row) {
            $named = [];
            foreach ($columns as $column) {
                foreach ($this->ids($row->{$column}) as $id) {
                    if (isset($wanted[$id])) {
                        $named[$id] = true;
                    }
                }
            }
            foreach (array_keys($named) as $id) {
                $out[$id] = ($out[$id] ?? 0) + 1;
            }
        }

        return $out;
    }

    /** @return list<int> the whole-number ids in a stored list; anything else is ignored */
    private function ids(mixed $value): array
    {
        if (! is_string($value) || $value === '') {
            return [];
        }

        $list = json_decode($value, true);
        if (! is_array($list)) {
            return [];
        }

        $ids = [];
        foreach ($list as $item) {
            if (is_int($item) || (is_string($item) && ctype_digit($item))) {
                $ids[] = (int) $item;
            }
        }

        return $ids;
    }
}

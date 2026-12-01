<?php

namespace App\Support\Customers\Usage;

use App\Support\Customers\Contracts\GroupUsageSource;
use App\Support\Customers\Customers;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Rows of one table whose column holds a group id, counted per group. A table that does not
 * exist (one an extension makes, before it is installed) counts nothing. Global scopes are not
 * applied: a row a scope hides from a screen still points at the group.
 */
final class ColumnUsage implements GroupUsageSource
{
    private const IN_CHUNK = 500;

    private function __construct(
        private readonly string $kind,
        private readonly string $one,
        private readonly string $many,
        private readonly ?string $table,
        private readonly ?string $modelKind,
        private readonly string $column,
    ) {}

    /** A table named outright. */
    public static function table(string $kind, string $one, string $many, string $table, string $column = 'customer_group_id'): self
    {
        return new self($kind, $one, $many, $table, null, $column);
    }

    /** The table of a model from the customers model map (customer or order), read when counting. */
    public static function model(string $kind, string $one, string $many, string $modelKind, string $column = 'customer_group_id'): self
    {
        return new self($kind, $one, $many, null, $modelKind, $column);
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
        $table = $this->table ?? Customers::table($this->modelKind);
        $ids = array_values(array_unique(array_map('intval', $groupIds)));

        if ($ids === [] || ! Schema::hasTable($table) || ! Schema::hasColumn($table, $this->column)) {
            return [];
        }

        $out = [];
        foreach (array_chunk($ids, self::IN_CHUNK) as $chunk) {
            $rows = DB::table($table)
                ->whereIn($this->column, $chunk)
                ->select($this->column.' as group_id', DB::raw('count(*) as total'))
                ->groupBy($this->column)
                ->get();

            foreach ($rows as $row) {
                $out[(int) $row->group_id] = (int) $row->total;
            }
        }

        return $out;
    }
}

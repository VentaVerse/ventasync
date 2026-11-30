<?php

namespace App\Support\MediaAdapters;

use App\Support\Media\ColumnReference;
use App\Support\Media\MediaReferences;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A path column on a table whose primary key is not `id` (products.product_id, brands.brand_id
 * and the rest of the Master Catalog's OpenCart-era tables). It reads and writes as
 * ColumnReference::path() does: SQL narrows the rows, PHP compares exactly, and every write
 * goes by primary key.
 */
class KeyedColumnReference extends ColumnReference
{
    private const IN_CHUNK = 500;

    private const MOVE_CHUNK = 100;

    private string $keyedTable;

    private string $keyedColumn;

    private string $keyedLabel;

    private string $key;

    private ?string $ownerColumn;

    public static function keyed(string $table, string $column, string $key, string $label, ?string $owner = null): static
    {
        $source = static::path($table, $column, $label, $owner);
        $source->keyedTable = $table;
        $source->keyedColumn = $column;
        $source->keyedLabel = $label;
        $source->key = $key;
        $source->ownerColumn = $owner;

        return $source;
    }

    public function owners(array $paths): array
    {
        $paths = array_values(array_unique(array_filter($paths, fn ($p) => is_string($p) && $p !== '')));
        if ($paths === [] || ! Schema::hasColumn($this->keyedTable, $this->keyedColumn)) {
            return [];
        }

        $wanted = array_flip($paths);
        $columns = array_values(array_unique(array_filter([$this->key, $this->keyedColumn, $this->ownerColumn])));
        $out = [];
        foreach (array_chunk($paths, self::IN_CHUNK) as $chunk) {
            foreach (DB::table($this->keyedTable)->whereIn($this->keyedColumn, $chunk)->get($columns) as $row) {
                $value = $row->{$this->keyedColumn};
                if (! is_string($value) || ! isset($wanted[$value])) {
                    continue;
                }
                $owner = $this->ownerColumn !== null
                    ? $this->keyedLabel.':'.$row->{$this->ownerColumn}
                    : $this->keyedTable.':'.$row->{$this->key};
                $out[$value][$owner] = true;
            }
        }

        return array_map(fn (array $keys) => array_map('strval', array_keys($keys)), $out);
    }

    public function repointMany(array $moves): int
    {
        $moves = MediaReferences::assertSafe($moves);
        $moves = array_filter($moves, fn (string $to, string $from) => $from !== $to, ARRAY_FILTER_USE_BOTH);
        if ($moves === [] || ! Schema::hasColumn($this->keyedTable, $this->keyedColumn)) {
            return 0;
        }

        $column = $this->keyedColumn;
        $like = DB::getQueryGrammar()->wrap($column)." LIKE ? ESCAPE '!'";
        $updates = [];
        foreach (array_chunk($moves, self::MOVE_CHUNK, true) as $chunk) {
            DB::table($this->keyedTable)
                ->where(function (Builder $q) use ($chunk, $column, $like) {
                    foreach (array_keys($chunk) as $from) {
                        $q->orWhere($column, (string) $from)
                            ->orWhereRaw($like, [str_replace(['!', '%', '_'], ['!!', '!%', '!_'], (string) $from).'/%']);
                    }
                })
                ->select([$this->key, $column])
                ->chunkById(200, function ($rows) use ($moves, $column, &$updates) {
                    foreach ($rows as $row) {
                        $value = $row->{$column};
                        $moved = is_string($value) && $value !== '' ? self::movedTo($value, $moves) : null;
                        if ($moved !== null) {
                            $updates[$row->{$this->key}] = $moved;
                        }
                    }
                }, $this->key);
        }

        $changed = 0;
        foreach ($updates as $id => $to) {
            $changed += DB::table($this->keyedTable)->where($this->key, $id)->update([$column => $to]);
        }

        return $changed;
    }

    /** @param  array<string, string>  $moves */
    private static function movedTo(string $value, array $moves): ?string
    {
        if (isset($moves[$value])) {
            return $moves[$value];
        }
        for ($cut = strrpos($value, '/'); $cut !== false && $cut > 0; $cut = strrpos(substr($value, 0, $cut), '/')) {
            $folder = substr($value, 0, $cut);
            if (isset($moves[$folder])) {
                return $moves[$folder].substr($value, $cut);
            }
        }

        return null;
    }
}

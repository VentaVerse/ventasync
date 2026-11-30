<?php

namespace App\Support\Media;

use App\Support\Media\Contracts\MediaReferenceSource;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use JsonException;
use RuntimeException;
use stdClass;

/**
 * A database column that holds library paths, either as the whole value (path) or
 * anywhere inside a JSON document (json).
 *
 * SQL only narrows the rows: MySQL's usual collations ignore case and trailing
 * spaces, and LIKE treats _ and % as wildcards. PHP then decides with an exact
 * comparison, and every write goes by primary key after that.
 */
class ColumnReference implements MediaReferenceSource
{
    private const CHUNK = 200;

    private const IN_CHUNK = 500;

    private const MOVE_CHUNK = 100;

    private const JSON_FLAGS = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION;

    protected function __construct(
        private readonly string $table,
        private readonly string $column,
        private readonly string $label,
        private readonly ?string $owner,
        private readonly bool $countsAsUse,
        private readonly bool $isJson,
        private readonly array $alsoIn = [],
        private readonly string $key = 'id',
    ) {}

    /**
     * A column whose whole value is a path. With $owner, the owner key is
     * "{label}:{owner value}", so a product's main image and gallery count it once.
     * Without it the key is "{table}:{key}". $key is the table's primary key column, `id`
     * unless the table names it otherwise (product_id, say).
     *
     * $alsoIn names more path columns of the same table under the same label and owner, such
     * as a gallery video's poster beside the gallery path. They share each chunked read and
     * write with the main column, so a second column costs no second pass over the table. One
     * not migrated yet is skipped.
     *
     * @param  list<string>  $alsoIn
     */
    public static function path(string $table, string $column, string $label, ?string $owner = null, bool $countsAsUse = true, array $alsoIn = [], string $key = 'id'): static
    {
        return new static($table, $column, $label, $owner, $countsAsUse, false, array_values(array_diff($alsoIn, [$column])), $key);
    }

    /**
     * A column holding JSON (a list, an object, or nested ones), any string of which
     * may be a path. A value that is not JSON is compared whole. Every row is read, in the
     * order of $key, the table's primary key column.
     */
    public static function json(string $table, string $column, string $label, bool $countsAsUse = true, string $key = 'id'): static
    {
        return new static($table, $column, $label, null, $countsAsUse, true, [], $key);
    }

    public function table(): string
    {
        return $this->table;
    }

    public function column(): string
    {
        return $this->column;
    }

    /**
     * Every path column this source reads, the main one first.
     *
     * @return list<string>
     */
    public function columns(): array
    {
        return [$this->column, ...$this->alsoIn];
    }

    public function label(): string
    {
        return $this->label;
    }

    public function countsAsUse(): bool
    {
        return $this->countsAsUse;
    }

    public function owners(array $paths): array
    {
        $paths = array_values(array_unique(array_filter($paths, fn ($p) => is_string($p) && $p !== '')));

        // The columns are listed once per call, and the list is passed down.
        $pathColumns = $paths === [] ? [] : $this->presentColumns();
        if ($pathColumns === []) {
            return [];
        }

        return $this->isJson ? $this->jsonOwners($paths) : $this->pathOwners($paths, $pathColumns);
    }

    /**
     * Repoints every moved path in this source's columns and returns the number of rows
     * changed (a row with two moved columns counts once), not the number of columns.
     */
    public function repointMany(array $moves): int
    {
        // Never trust the caller: a direct call is checked as a whole before any query.
        $moves = MediaReferences::assertSafe($moves);
        $moves = array_filter($moves, fn (string $to, string $from) => $from !== $to, ARRAY_FILTER_USE_BOTH);

        $pathColumns = $moves === [] ? [] : $this->presentColumns();
        if ($pathColumns === []) {
            return 0;
        }

        return $this->isJson ? $this->jsonRepoint($moves) : $this->pathRepoint($moves, $pathColumns);
    }

    /**
     * The path columns that exist, the main one first, or none when the main one is missing.
     * A source on a table an app has not made, or on a column a deploy has not migrated yet,
     * skips itself rather than failing every read.
     *
     * @return list<string>
     */
    private function presentColumns(): array
    {
        if ($this->alsoIn === []) {
            return Schema::hasColumn($this->table, $this->column) ? [$this->column] : [];
        }

        $listing = array_flip(Schema::getColumnListing($this->table));
        if (! isset($listing[$this->column])) {
            return [];
        }

        return [$this->column, ...array_values(array_filter($this->alsoIn, fn (string $column): bool => isset($listing[$column])))];
    }

    /**
     * @param  list<string>  $paths
     * @param  list<string>  $pathColumns  the present path columns, from presentColumns()
     * @return array<string, list<string>>
     */
    private function pathOwners(array $paths, array $pathColumns): array
    {
        $wanted = array_flip($paths);
        $columns = array_values(array_unique(array_filter([$this->key, ...$pathColumns, $this->owner])));
        $out = [];

        foreach (array_chunk($paths, self::IN_CHUNK) as $chunk) {
            $query = DB::table($this->table)->where(function (Builder $q) use ($pathColumns, $chunk) {
                foreach ($pathColumns as $column) {
                    $q->orWhereIn($column, $chunk);
                }
            });

            foreach ($query->get($columns) as $row) {
                $key = $this->owner !== null
                    ? $this->label.':'.$row->{$this->owner}
                    : $this->table.':'.$row->{$this->key};

                foreach ($pathColumns as $column) {
                    $value = $row->{$column};
                    if (is_string($value) && isset($wanted[$value])) {
                        $out[$value][$key] = true;
                    }
                }
            }
        }

        return array_map(fn (array $keys) => array_map('strval', array_keys($keys)), $out);
    }

    /**
     * Every row is found first and written after, so a value already repointed is
     * never read again by a later narrowing query.
     *
     * @param  array<string, string>  $moves
     * @param  list<string>  $pathColumns  the present path columns, from presentColumns()
     */
    private function pathRepoint(array $moves, array $pathColumns): int
    {
        $updates = [];

        foreach (array_chunk($moves, self::MOVE_CHUNK, true) as $chunk) {
            DB::table($this->table)
                ->where(function (Builder $q) use ($chunk, $pathColumns) {
                    foreach ($pathColumns as $column) {
                        $like = DB::getQueryGrammar()->wrap($column)." LIKE ? ESCAPE '!'";

                        foreach (array_keys($chunk) as $from) {
                            $q->orWhere($column, (string) $from)
                                ->orWhereRaw($like, [self::escapeLike((string) $from).'/%']);
                        }
                    }
                })
                ->select([$this->key, ...$pathColumns])
                ->chunkById(self::CHUNK, function ($rows) use ($moves, $pathColumns, &$updates) {
                    foreach ($rows as $row) {
                        foreach ($pathColumns as $column) {
                            $value = $row->{$column};
                            $moved = is_string($value) && $value !== '' ? self::moved($value, $moves) : null;

                            if ($moved !== null) {
                                $updates[$row->{$this->key}][$column] = $moved;
                            }
                        }
                    }
                }, $this->key);
        }

        $changed = 0;

        foreach ($updates as $id => $columns) {
            $changed += DB::table($this->table)->where($this->key, $id)->update($columns);
        }

        return $changed;
    }

    /**
     * @param  list<string>  $paths
     * @return array<string, list<string>>
     */
    private function jsonOwners(array $paths): array
    {
        $wanted = array_flip($paths);
        $out = [];

        $this->base()->select([$this->key, $this->column])->chunkById(self::CHUNK, function ($rows) use ($wanted, &$out) {
            foreach ($rows as $row) {
                foreach (self::strings(self::decodeWithKind($row->{$this->column})[1]) as $value) {
                    if (isset($wanted[$value])) {
                        $out[$value][$this->table.':'.$row->{$this->key}] = true;
                    }
                }
            }
        }, $this->key);

        return array_map(fn (array $keys) => array_map('strval', array_keys($keys)), $out);
    }

    /** @param  array<string, string>  $moves */
    private function jsonRepoint(array $moves): int
    {
        $updates = [];

        $this->base()->select([$this->key, $this->column])->chunkById(self::CHUNK, function ($rows) use ($moves, &$updates) {
            foreach ($rows as $row) {
                [$isJson, $decoded] = self::decodeWithKind($row->{$this->column});
                $hit = false;
                $rewritten = self::rewrite($decoded, $moves, $hit);

                if (! $hit) {
                    continue;
                }

                if ($isJson && self::hasBigInt($decoded, json_decode($row->{$this->column}))) {
                    throw new RuntimeException("Cannot repoint {$this->table}.{$this->column} row {$row->{$this->key}}: it holds an integer too large for PHP, which a rewrite would corrupt.");
                }

                $stored = $isJson ? json_encode($rewritten, self::JSON_FLAGS) : $rewritten;

                if ($stored === false) {
                    throw new RuntimeException("Cannot repoint {$this->table}.{$this->column} row {$row->{$this->key}}: the rewritten JSON could not be encoded.");
                }

                $updates[$row->{$this->key}] = $stored;
            }
        }, $this->key);

        $changed = 0;

        foreach ($updates as $id => $stored) {
            $changed += DB::table($this->table)->where($this->key, $id)->update([$this->column => $stored]);
        }

        return $changed;
    }

    private function base(): Builder
    {
        return DB::table($this->table)->whereNotNull($this->column);
    }

    /**
     * The new value for one stored path, or null when it is no planned path and sits
     * inside no planned folder. Each folder the value sits in is looked up, nearest
     * first, and the match is exact (a folder matches only before a slash).
     *
     * @param  array<string, string>  $moves
     */
    private static function moved(string $value, array $moves): ?string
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

    private static function escapeLike(string $value): string
    {
        return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $value);
    }

    /** @return array{0: bool, 1: mixed} whether it was JSON, and the value; objects stay objects so {} is kept */
    private static function decodeWithKind(mixed $raw): array
    {
        if (! is_string($raw)) {
            return [false, $raw];
        }

        try {
            return [true, json_decode($raw, false, 512, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING)];
        } catch (JsonException) {
            return [false, $raw];
        }
    }

    /**
     * True when the value decoded with big integers as strings holds a string where a
     * plain decode holds a float: an integer beyond PHP_INT_MAX, lost by a rewrite.
     */
    private static function hasBigInt(mixed $asString, mixed $plain): bool
    {
        if (is_string($asString)) {
            return is_float($plain);
        }

        if (is_array($asString) || $asString instanceof stdClass) {
            $plain = (array) $plain;
            foreach ((array) $asString as $k => $item) {
                if (self::hasBigInt($item, $plain[$k] ?? null)) {
                    return true;
                }
            }
        }

        return false;
    }

    /** @return \Generator<int, string> every string in a decoded value */
    private static function strings(mixed $value): \Generator
    {
        if (is_string($value)) {
            yield $value;
        } elseif (is_array($value) || $value instanceof stdClass) {
            foreach ((array) $value as $item) {
                yield from self::strings($item);
            }
        }
    }

    /** @param  array<string, string>  $moves */
    private static function rewrite(mixed $value, array $moves, bool &$hit): mixed
    {
        if (is_string($value)) {
            $moved = self::moved($value, $moves);

            if ($moved === null) {
                return $value;
            }

            $hit = true;

            return $moved;
        }

        if (is_array($value)) {
            foreach ($value as $k => $item) {
                $value[$k] = self::rewrite($item, $moves, $hit);
            }
        } elseif ($value instanceof stdClass) {
            foreach (get_object_vars($value) as $k => $item) {
                $value->{$k} = self::rewrite($item, $moves, $hit);
            }
        }

        return $value;
    }
}

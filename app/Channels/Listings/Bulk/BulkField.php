<?php

namespace App\Channels\Listings\Bulk;

use Illuminate\Database\Eloquent\Model;

final class BulkField
{
    public const MARKUP = 'markup';

    public const CATEGORY = 'category';

    public const BRAND = 'brand';

    public const PARCEL = 'parcel';

    private array $shown = [];

    private string $blankText = 'Not set';

    public function __construct(
        public readonly string $key,
        public readonly string $label,
        private readonly \Closure $read,
        private readonly \Closure $write,
        private readonly \Closure $show,
        private readonly bool $ordered = false,
        private readonly ?\Closure $accepts = null,
        private readonly bool $decimal = false,
    ) {
    }

    public static function column(string $key, string $label, string $column, ?\Closure $show = null, ?\Closure $accepts = null): self
    {
        return new self(
            $key,
            $label,
            fn (Model $m) => self::blank($m->{$column}) ? null : $m->{$column},
            function (Model $m, $value) use ($column) {
                $m->{$column} = $value;
            },
            $show ?? fn ($v) => (string) $v,
            false,
            $accepts,
        );
    }

    public static function attribute(string $key, string $label): self
    {
        return new self(
            $key,
            $label,
            fn () => null,
            fn () => null,
            fn ($v) => is_array($v) ? implode(', ', array_map('strval', $v)) : (string) $v,
            false,
            fn ($v) => self::answer($v),
        );
    }

    public static function markup(): self
    {
        return new self(
            self::MARKUP,
            'Markup',
            fn (Model $m) => $m->markup_percent === null && $m->markup_fixed === null
                ? null
                : [self::number($m->markup_percent), self::number($m->markup_fixed)],
            function (Model $m, $value) {
                [$m->markup_percent, $m->markup_fixed] = $value ?? [null, null];
            },
            function ($v) {
                $trim = fn (float $n) => preg_replace('/\.00$/', '', number_format($n, 2));
                $parts = [];
                if ((float) ($v[0] ?? 0) != 0) {
                    $parts[] = rtrim(rtrim(number_format((float) $v[0], 2), '0'), '.') . '%';
                }
                if ((float) ($v[1] ?? 0) != 0) {
                    $parts[] = \App\Support\Money::defaultSymbol() . $trim((float) $v[1]);
                }

                return $parts === [] ? 'No markup' : implode(' + ', $parts);
            },
            true,
            null,
            true,
        );
    }

    public static function watermark(string $channel, int $storeId): self
    {
        return self::column('watermark', 'Watermark', 'watermark_template_id',
            fn ($v) => (string) (\App\Models\WatermarkTemplate::ofStore($channel, $storeId)->whereKey((int) $v)->value('name') ?? 'Watermark #' . $v),
            fn ($v) => \App\Models\WatermarkTemplate::idOrNull($v, $channel, $storeId) !== null);
    }

    public static function descriptionPrefix(string $channel, int $storeId): self
    {
        return self::description('description_prefix', 'Description prefix', 'description_prefix_id', $channel, $storeId);
    }

    public static function descriptionSuffix(string $channel, int $storeId): self
    {
        return self::description('description_suffix', 'Description suffix', 'description_suffix_id', $channel, $storeId);
    }

    public static function parcel(): self
    {
        $columns = ['weight', 'package_length', 'package_width', 'package_height'];

        return new self(
            self::PARCEL,
            'Parcel',
            function (Model $m) use ($columns) {
                $raw = $m->getAttributes();
                $values = array_map(fn ($c) => self::blank($raw[$c] ?? null) ? null : (float) $raw[$c], $columns);

                return array_filter($values, fn ($v) => $v !== null) === [] ? null : $values;
            },
            function (Model $m, $value) use ($columns) {
                foreach ($columns as $i => $column) {
                    $x = $value[$i] ?? null;
                    $m->{$column} = $x === null ? null : round((float) $x, $i === 0 ? 3 : 2);
                }
            },
            function ($v) {
                $n = fn ($x) => $x === null ? '-' : rtrim(rtrim(number_format((float) $x, 3, '.', ''), '0'), '.');

                return $n($v[0] ?? null) . ' kg, ' . $n($v[1] ?? null) . ' x ' . $n($v[2] ?? null) . ' x ' . $n($v[3] ?? null) . ' cm';
            },
            true,
            function ($v) {
                if (! is_array($v) || count($v) !== 4 || ! array_is_list($v)) {
                    return false;
                }
                foreach ($v as $i => $x) {
                    if ($x === null) {
                        continue;
                    }
                    if (! is_numeric($x)) {
                        return false;
                    }
                    $x = round((float) $x, $i === 0 ? 3 : 2);
                    if ($x < 0.01 || $x > ($i === 0 ? 99999.999 : 1000000)) {
                        return false;
                    }
                }

                return array_filter($v, fn ($x) => $x !== null) !== [];
            },
            true,
        );
    }

    public function blankAs(string $text): self
    {
        $this->blankText = $text;

        return $this;
    }

    public function read(Model $listing): mixed
    {
        return ($this->read)($listing);
    }

    public function write(Model $listing, mixed $value): void
    {
        ($this->write)($listing, $value);
    }

    public function show(mixed $value): string
    {
        if ($value === null) {
            return $this->blankText;
        }
        $memo = is_array($value) ? json_encode($value) : gettype($value) . ':' . $value;

        return $this->shown[$memo] ??= ($this->show)($value);
    }

    public function accepts(mixed $value): bool
    {
        return $this->accepts === null || ($this->accepts)($value);
    }

    public function same(mixed $a, mixed $b): bool
    {
        if ($a === null || $b === null) {
            return $a === $b;
        }
        if (is_array($a) || is_array($b)) {
            $a = array_map(fn ($v) => $this->text($v), (array) $a);
            $b = array_map(fn ($v) => $this->text($v), (array) $b);
            if (! $this->ordered) {
                sort($a, SORT_STRING);
                sort($b, SORT_STRING);
            }

            return $a === $b;
        }

        return $this->text($a) === $this->text($b);
    }

    private function text(mixed $v): string
    {
        if ($v === null) {
            return '';
        }
        if ($this->decimal && is_numeric($v)) {
            return number_format((float) $v, 4, '.', '');
        }

        return trim((string) $v);
    }

    public static function blank(mixed $value): bool
    {
        if (is_array($value)) {
            return $value === [];
        }

        return $value === null || trim((string) $value) === '' || (is_numeric($value) && (float) $value == 0);
    }

    private static function description(string $key, string $label, string $column, string $channel, int $storeId): self
    {
        return self::column($key, $label, $column,
            fn ($v) => (string) (\App\Models\DescriptionTemplate::query()->where('channel', $channel)->where('store_id', $storeId)->whereKey((int) $v)->value('name') ?? 'Description #' . $v),
            fn ($v) => is_numeric($v) && (int) $v > 0
                && \App\Models\DescriptionTemplate::query()->where('channel', $channel)->where('store_id', $storeId)->whereKey((int) $v)->exists());
    }

    private static function answer(mixed $v): bool
    {
        if (is_array($v)) {
            if (count($v) > 50) {
                return false;
            }
            foreach ($v as $item) {
                if (! is_scalar($item) || mb_strlen((string) $item) > 500) {
                    return false;
                }
            }

            return true;
        }

        return is_scalar($v) && mb_strlen((string) $v) <= 500;
    }

    private static function number(mixed $v): ?float
    {
        return $v === null ? null : (float) $v;
    }
}

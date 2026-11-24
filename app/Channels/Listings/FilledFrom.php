<?php

namespace App\Channels\Listings;

use Illuminate\Database\Eloquent\Model;

final class FilledFrom
{
    public const STORE_DEFAULTS = 'store_defaults';

    public const COLUMNS = [
        'markup' => ['markup_percent', 'markup_fixed'],
        'couriers' => ['logistic_ids'],
        'watermark' => ['watermark_template_id'],
        'description_prefix' => ['description_prefix_id'],
        'description_suffix' => ['description_suffix_id'],
        'parcel' => ['weight', 'package_length', 'package_width', 'package_height'],
    ];

    public static function marks(Model $listing): array
    {
        $marks = $listing->getAttribute('filled_from');

        return is_array($marks) ? $marks : [];
    }

    public static function has(Model $listing, string $key): bool
    {
        return (self::marks($listing)[$key] ?? null) === self::STORE_DEFAULTS;
    }

    public static function mark(Model $listing, array $keys): void
    {
        $marks = self::marks($listing);
        foreach ($keys as $key) {
            if (isset(self::COLUMNS[$key])) {
                $marks[$key] = self::STORE_DEFAULTS;
            }
        }
        $listing->setAttribute('filled_from', $marks === [] ? null : $marks);
        if (method_exists($listing, 'filledJustNow')) {
            $listing->filledJustNow($keys);
        }
    }

    public static function clear(Model $listing, array $keys): void
    {
        $marks = self::marks($listing);
        $left = array_diff_key($marks, array_flip($keys));
        if (count($left) === count($marks)) {
            return;
        }
        $listing->setAttribute('filled_from', $left === [] ? null : $left);
    }

    public static function changed(Model $listing): array
    {
        $out = [];
        foreach (self::COLUMNS as $key => $columns) {
            foreach ($columns as $column) {
                if (array_key_exists($column, $listing->getAttributes()) && $listing->isDirty($column)
                    && ! ($key === 'couriers' && self::sameSet($listing->getOriginal($column), $listing->getAttribute($column)))) {
                    $out[] = $key;
                    break;
                }
            }
        }

        return $out;
    }

    private static function sameSet(mixed $a, mixed $b): bool
    {
        $norm = function ($v) {
            $v = array_map('intval', is_array($v) ? $v : []);
            sort($v);

            return array_values(array_unique($v));
        };

        return $norm($a) === $norm($b);
    }
}

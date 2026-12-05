<?php

namespace App\Support\Catalog;

/**
 * Decides which stored Variation each posted row of a product save is, so a save keeps
 * Variation ids instead of deleting and recreating rows. Specials, quantity discounts,
 * costs, cart lines, order lines and stock history all point at a Variation id: a save
 * that hands a Variation a new id quietly cuts every one of those links.
 *
 * Framework-free on purpose: it takes plain arrays and returns plain data, so it knows no
 * model, table or request. The caller reads the stored Variations, calls match() and
 * applies the result (update the matched rows, create the rest, remove the unmatched).
 *
 * Each row is matched in passes, and every row goes through a pass before any row starts
 * the next one, so the result does not depend on the order the rows were posted in:
 *
 *  1. id: the row carries the id of one of this product's stored Variations. An id that is
 *     not among the stored ones (another product's, a deleted one, garbage) is ignored and
 *     the row goes on to the next passes, so a posted id can never take another product's
 *     Variation.
 *  2. SKU, exactly as stored after trimming, then the same SKU ignoring case. A blank SKU
 *     matches nothing. The case-insensitive step is there because SKUs are compared that
 *     way by the database collations stores run on; the exact step runs first so two stored
 *     SKUs that differ only in case still each find their own row.
 *  3. Option values: the row's set of option values equals a stored Variation's set, in
 *     any order. An empty set matches nothing.
 *  4. Otherwise the row is a new Variation.
 *
 * Each stored Variation is matched to at most one row. When two stored Variations are
 * equally good candidates (two with the same option values, say), the lower id is taken
 * first, and rows claim in the order they were posted. A row that names a stored id twice
 * keeps it on the first row only; the second goes on to the SKU and value passes.
 *
 * A row the merchant removed and added back within one save, with the same option values,
 * is the same Variation and keeps its id: its specials, discounts, costs and order and cart
 * links belong to that combination, not to the position of a row on the screen.
 */
final class VariationMatcher
{
    public const BY_ID = 'id';

    public const BY_SKU = 'sku';

    public const BY_VALUES = 'values';

    /**
     * @param  iterable<array{id: int|string, sku?: ?string, values?: ?iterable<int|string>}>  $stored
     *                                                                                                   the product's Variations as they are stored now
     * @param  array<int|string, array{id?: mixed, sku?: mixed, values?: mixed}>  $rows
     *                                                                                   the posted rows, keyed as the caller likes; the keys come back unchanged
     */
    public static function match(iterable $stored, array $rows): VariationMatch
    {
        $storedIds = [];
        $bySku = [];
        $bySkuFolded = [];
        $byValues = [];

        foreach ($stored as $variation) {
            $id = (int) $variation['id'];
            $storedIds[$id] = true;

            $sku = self::sku($variation['sku'] ?? null);
            if ($sku !== null) {
                $bySku[$sku][] = $id;
                $bySkuFolded[mb_strtolower($sku)][] = $id;
            }

            $values = self::valuesKey($variation['values'] ?? null);
            if ($values !== null) {
                $byValues[$values][] = $id;
            }
        }

        // Lower id first, whatever order the caller read them in.
        foreach ([&$bySku, &$bySkuFolded, &$byValues] as &$index) {
            foreach ($index as &$ids) {
                sort($ids);
            }
            unset($ids);
        }
        unset($index);

        $matches = array_fill_keys(array_keys($rows), null);
        $how = array_fill_keys(array_keys($rows), null);
        $claimed = [];

        foreach ($rows as $key => $row) {
            $id = self::id($row['id'] ?? null);
            if ($id !== null && isset($storedIds[$id]) && ! isset($claimed[$id])) {
                $matches[$key] = $id;
                $how[$key] = self::BY_ID;
                $claimed[$id] = true;
            }
        }

        $passes = [
            [self::BY_SKU, $bySku, static fn (array $row): ?string => self::sku($row['sku'] ?? null)],
            [self::BY_SKU, $bySkuFolded, static function (array $row): ?string {
                $sku = self::sku($row['sku'] ?? null);

                return $sku === null ? null : mb_strtolower($sku);
            }],
            [self::BY_VALUES, $byValues, static fn (array $row): ?string => self::valuesKey($row['values'] ?? null)],
        ];

        foreach ($passes as [$reason, $index, $keyOf]) {
            foreach ($rows as $key => $row) {
                if ($matches[$key] !== null) {
                    continue;
                }
                $lookup = $keyOf((array) $row);
                if ($lookup === null || ! isset($index[$lookup])) {
                    continue;
                }
                foreach ($index[$lookup] as $candidate) {
                    if (! isset($claimed[$candidate])) {
                        $matches[$key] = $candidate;
                        $how[$key] = $reason;
                        $claimed[$candidate] = true;
                        break;
                    }
                }
            }
        }

        $unmatched = array_keys(array_diff_key($storedIds, $claimed));
        sort($unmatched);

        return new VariationMatch($matches, $how, $unmatched);
    }

    /** A positive whole number, or null for anything else. */
    private static function id(mixed $id): ?int
    {
        if (is_int($id)) {
            return $id > 0 ? $id : null;
        }
        if (is_string($id) && preg_match('/^\s*[1-9][0-9]{0,18}\s*$/', $id) === 1) {
            return (int) $id;
        }

        return null;
    }

    /** The trimmed SKU, or null when there is none. */
    private static function sku(mixed $sku): ?string
    {
        if (! is_string($sku) && ! is_int($sku)) {
            return null;
        }
        $sku = trim((string) $sku);

        return $sku === '' ? null : $sku;
    }

    /** One string for a set of option values, the same whatever order they came in; null when empty. */
    private static function valuesKey(mixed $values): ?string
    {
        if (! is_iterable($values)) {
            return null;
        }

        $set = [];
        foreach ($values as $value) {
            if (is_int($value) || (is_string($value) && $value !== '')) {
                $set[(string) $value] = true;
            }
        }
        if ($set === []) {
            return null;
        }

        $set = array_keys($set);
        $set = array_map('strval', $set);
        sort($set, SORT_STRING);

        return json_encode($set, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }
}

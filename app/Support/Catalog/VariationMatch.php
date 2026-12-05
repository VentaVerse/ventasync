<?php

namespace App\Support\Catalog;

/**
 * What VariationMatcher decided for one save: the stored Variation id each posted row is,
 * or null for a new Variation, and the stored ids no row claimed, which the save removes.
 */
final class VariationMatch
{
    /**
     * @param  array<int|string, ?int>  $matches  posted row key => stored Variation id, or null for a new one
     * @param  array<int|string, ?string>  $reasons  posted row key => VariationMatcher::BY_ID, BY_SKU or BY_VALUES, or null
     * @param  list<int>  $unmatched  stored Variation ids no row claimed, lowest first
     */
    public function __construct(
        public readonly array $matches,
        public readonly array $reasons,
        public readonly array $unmatched,
    ) {}

    /** The stored Variation id this row is, or null when the row is a new Variation. */
    public function idFor(int|string $rowKey): ?int
    {
        return $this->matches[$rowKey] ?? null;
    }

    /** @return list<int> the stored Variation ids some row claimed */
    public function kept(): array
    {
        $kept = array_values(array_filter($this->matches, static fn (?int $id): bool => $id !== null));
        sort($kept);

        return $kept;
    }
}

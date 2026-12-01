<?php

namespace App\Support\Customers\Contracts;

/**
 * One kind of thing that names a customer group, such as discounts or customers. A group that
 * any source counts cannot be deleted.
 */
interface GroupUsageSource
{
    /** The kind's key, unique among the sources, such as "discounts". */
    public function kind(): string;

    /**
     * The singular and plural nouns the refusal and the counts use, such as
     * ["discount", "discounts"].
     *
     * @return array{0: string, 1: string}
     */
    public function nouns(): array;

    /**
     * How many of this kind name each group. A group with none may be left out.
     *
     * @param  list<int>  $groupIds
     * @return array<int, int>
     */
    public function counts(array $groupIds): array;
}

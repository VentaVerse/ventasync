<?php

namespace App\Channels\Listings\Bulk;

final class BulkChange
{
    public const SET = 'set';

    public const ADD_POINTS = 'add_points';

    public const SET_FIXED = 'set_fixed';

    public const CATALOG_BRAND = 'catalog_brand';

    public const OPS = [self::SET, self::ADD_POINTS, self::SET_FIXED, self::CATALOG_BRAND];

    public function __construct(
        public readonly string $field,
        public readonly string $op,
        public readonly mixed $value,
    ) {
    }
}

<?php

namespace App\Channels\Listings\Bulk;

final class BulkResult
{
    public function __construct(
        public readonly int $changed,
        public readonly bool $markupOnly,
        public readonly array $productIds,
    ) {
    }
}

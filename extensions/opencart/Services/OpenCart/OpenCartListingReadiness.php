<?php

namespace Extensions\OpenCart\Services\OpenCart;

use App\Channels\Listings\CatalogGaps;

final class OpenCartListingReadiness
{
    public static function forProducts(array $productIds): array
    {
        $out = [];
        foreach (CatalogGaps::forProducts($productIds, [CatalogGaps::ENABLED, CatalogGaps::SKU]) as $pid => $gaps) {
            $out[$pid] = ['ready' => $gaps === [], 'missing' => array_map(fn ($g) => $g['label'], $gaps), 'gaps' => $gaps];
        }

        return $out;
    }
}

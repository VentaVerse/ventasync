<?php

namespace Extensions\Magento\Services\Magento;

use App\Channels\Listings\CatalogGaps;

final class MagentoListingReadiness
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

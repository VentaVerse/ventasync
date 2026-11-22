<?php

namespace Extensions\Magento\Services\Magento;

use Extensions\Magento\Models\MagentoListingLink;

final class MagentoVariationForgetter
{
    public static function forget(int $productId, array $skus): void
    {
        $lower = array_values(array_unique(array_map(fn ($s) => strtolower(trim((string) $s)), $skus)));
        if ($lower === []) {
            return;
        }
        foreach (MagentoListingLink::query()->where('product_id', $productId)->whereNotNull('product_variation_value_id')->get() as $link) {
            if (in_array(strtolower(trim((string) $link->sku)), $lower, true)) {
                $link->delete();
            }
        }
    }
}

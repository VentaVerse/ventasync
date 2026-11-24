<?php

namespace Extensions\TikTok\Services\TikTok;

use Extensions\TikTok\Models\TikTokListing;
use Illuminate\Support\Collection;

final class TikTokLinkedRows
{
    public static function get(?array $productIds = null): Collection
    {
        return TikTokListing::query()
            ->whereNotNull('tiktok_product_id')->where('tiktok_product_id', '!=', '')
            ->when($productIds !== null, fn ($q) => $q->whereIn('product_id', $productIds ?: [0]))
            ->orderBy('product_id')->get();
    }
}

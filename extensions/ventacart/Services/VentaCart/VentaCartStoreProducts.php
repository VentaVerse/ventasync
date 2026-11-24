<?php

namespace Extensions\VentaCart\Services\VentaCart;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class VentaCartStoreProducts
{
    public static function query(int $storeId): Builder
    {
        $listings = DB::table('ch_ventacart_listings')->where('store_id', $storeId)->select('product_id');
        $links = DB::table('ch_ventacart_listing_links')->where('store_id', $storeId)->select('product_id');

        return DB::query()->fromSub($listings->union($links), 'sp')->select('sp.product_id')->distinct();
    }

    public static function ids(int $storeId): array
    {
        return self::query($storeId)->pluck('product_id')->map(fn ($v) => (int) $v)->unique()->values()->all();
    }

    public static function has(int $storeId, int $productId): bool
    {
        return self::query($storeId)->where('sp.product_id', $productId)->exists();
    }
}

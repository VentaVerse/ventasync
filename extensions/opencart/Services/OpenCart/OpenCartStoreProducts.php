<?php

namespace Extensions\OpenCart\Services\OpenCart;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class OpenCartStoreProducts
{
    public static function query(int $storeId): Builder
    {
        $listings = DB::table('ch_opencart_listings')->where('store_id', $storeId)->select('product_id');
        $links = DB::table('ch_opencart_listing_links')->where('store_id', $storeId)->whereNull('unlinked_at')->select('product_id');

        return DB::query()->fromSub($listings->union($links), 'sp')->select('sp.product_id')->distinct();
    }

    public static function has(int $storeId, int $productId): bool
    {
        return self::query($storeId)->where('sp.product_id', $productId)->exists();
    }

    public static function pushable(int $storeId): Builder
    {
        return DB::table('ch_opencart_listings as l')
            ->join('ch_opencart_listing_links as k', fn ($j) => $j->on('k.product_id', '=', 'l.product_id')->on('k.store_id', '=', 'l.store_id'))
            ->where('l.store_id', $storeId)
            ->whereNotNull('k.opencart_product_id')
            ->whereNull('k.unlinked_at')
            ->select('l.product_id')->distinct();
    }
}

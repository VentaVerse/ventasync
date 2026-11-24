<?php

namespace Extensions\TikTok\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class TikTokStoreProducts
{
    public static function query(): Builder
    {
        $storeId = self::routeStoreId();

        return DB::table('ch_tiktok_listings')->select('product_id')->distinct()
            ->when($storeId !== null, fn (Builder $q) => $q->where('store_id', $storeId));
    }

    public static function has(int $productId): bool
    {
        return DB::query()->fromSub(self::query(), 'os')->where('os.product_id', $productId)->exists();
    }

    public static function count(): int
    {
        return (int) DB::query()->fromSub(self::query(), 'os')->count();
    }

    public static function listedIds(): array
    {
        $storeId = self::routeStoreId();

        return DB::table('ch_tiktok_listings')->whereNotNull('tiktok_product_id')
            ->when($storeId !== null, fn (Builder $q) => $q->where('store_id', $storeId))
            ->pluck('product_id')->map(fn ($v) => (int) $v)->unique()->values()->all();
    }

    private static function routeStoreId(): ?int
    {
        return app()->bound('tiktok.route-store') ? (int) app('tiktok.route-store')->id : null;
    }
}

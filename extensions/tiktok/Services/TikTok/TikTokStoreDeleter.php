<?php

namespace Extensions\TikTok\Services\TikTok;

use Extensions\TikTok\Models\TikTokStore;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class TikTokStoreDeleter
{
    private const TABLES = [
        'ch_tiktok_listings',
        'ch_tiktok_returns',
        'ch_tiktok_orders',
        'ch_tiktok_description_images',
    ];

    public function delete(TikTokStore $store): array
    {
        return DB::transaction(function () use ($store) {
            $removed = [];

            if (Schema::hasTable('ch_tiktok_listings')) {
                $productIds = DB::table('ch_tiktok_listings')->where('store_id', $store->id)->pluck('product_id')
                    ->map(fn ($v) => (int) $v)->unique()->values()->all();
                app(TikTokListingStates::class)->forStore($store)->clearErrors($productIds);
            }

            foreach (self::TABLES as $table) {
                if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'store_id')) {
                    continue;
                }
                $removed[$table] = DB::table($table)->where('store_id', $store->id)->delete();
            }

            $removed['scheduled_jobs'] = DB::table('scheduled_jobs')
                ->where('extension', 'tiktok')->where('store_id', $store->id)->delete();

            DB::table('ch_tiktok_stores')->where('id', $store->id)->delete();

            return $removed;
        });
    }
}

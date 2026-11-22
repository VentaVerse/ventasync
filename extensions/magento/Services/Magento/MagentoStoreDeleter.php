<?php

namespace Extensions\Magento\Services\Magento;

use Extensions\Magento\Models\MagentoStore;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class MagentoStoreDeleter
{
    private const TABLES = [
        'ch_magento_api_logs',
        'ch_magento_sync_logs',
        'ch_magento_order_status_map',
        'ch_magento_orders',
        'ch_magento_listings',
        'ch_magento_listing_links',
        'ch_magento_product_groups',
        'ch_magento_categories',
    ];

    public function delete(MagentoStore $store): array
    {
        return DB::transaction(function () use ($store) {
            $removed = [];
            if (Schema::hasTable('ch_magento_listings')) {
                MagentoListingStates::for((int) $store->id)->clearErrors(
                    DB::table('ch_magento_listings')->where('store_id', $store->id)->pluck('product_id')->map(fn ($v) => (int) $v)->all()
                );
            }
            if (Schema::hasTable('ch_magento_order_products')) {
                $orderIds = DB::table('ch_magento_orders')->where('store_id', $store->id)->pluck('id');
                $removed['ch_magento_order_products'] = $orderIds->isEmpty() ? 0
                    : DB::table('ch_magento_order_products')->whereIn('magento_order_id', $orderIds)->delete();
            }
            if (Schema::hasTable('ch_magento_product_group_products')) {
                $groupIds = DB::table('ch_magento_product_groups')->where('store_id', $store->id)->pluck('id');
                $removed['ch_magento_product_group_products'] = $groupIds->isEmpty() ? 0
                    : DB::table('ch_magento_product_group_products')->whereIn('magento_product_group_id', $groupIds)->delete();
            }
            foreach (self::TABLES as $table) {
                if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'store_id')) {
                    continue;
                }
                $removed[$table] = DB::table($table)->where('store_id', $store->id)->delete();
            }
            $removed['scheduled_jobs'] = DB::table('scheduled_jobs')
                ->where('extension', 'magento')->where('store_id', $store->id)->delete();
            DB::table('ch_magento_stores')->where('id', $store->id)->delete();

            return $removed;
        });
    }
}

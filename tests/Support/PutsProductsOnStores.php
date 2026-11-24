<?php

namespace Tests\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

trait PutsProductsOnStores
{
    private const LISTING_MODELS = [
        'ch_shopee_stores' => \Extensions\Shopee\Models\ShopeeListing::class,
        'ch_lazada_stores' => \Extensions\Lazada\Models\LazadaListing::class,
        'ch_tiktok_stores' => \Extensions\TikTok\Models\TikTokListing::class,
        'ch_ventacart_stores' => \Extensions\VentaCart\Models\VentaCartListing::class,
        'ch_pedallion_stores' => \Extensions\pedallion\Models\PedallionListing::class,
        'ch_woocommerce_stores' => \Extensions\WooCommerce\Models\WooCommerceListing::class,
        'ch_magento_stores' => \Extensions\Magento\Models\MagentoListing::class,
    ];

    protected function putEveryProductOnTheStores(): void
    {
        $products = DB::table('products')->pluck('product_id')->map(fn ($id) => (int) $id)->all();
        foreach (self::LISTING_MODELS as $stores => $model) {
            if (! Schema::hasTable($stores) || ! class_exists($model)) {
                continue;
            }
            foreach (DB::table($stores)->pluck('id') as $storeId) {
                $have = $model::query()->withoutGlobalScopes()->where('store_id', $storeId)->pluck('product_id')->map(fn ($id) => (int) $id)->all();
                foreach (array_diff($products, $have) as $productId) {
                    $model::query()->withoutGlobalScopes()->forceCreate(['store_id' => (int) $storeId, 'product_id' => $productId]);
                }
            }
        }
    }
}

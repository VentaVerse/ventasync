<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const CHANNELS = ['shopee', 'lazada', 'tiktok', 'ventacart', 'pedallion', 'woocommerce', 'magento', 'opencart'];

    private const CONTROLLERS = ['product_group', 'listing_template'];

    public function up(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        $keys = [];
        foreach (self::CHANNELS as $channel) {
            foreach (['view', 'manage'] as $tier) {
                foreach (self::CONTROLLERS as $controller) {
                    $keys[] = "{$tier}_{$channel}/{$controller}";
                }
            }
        }

        $ids = DB::table('permissions')->whereIn('key', $keys)->pluck('id')->all();
        if ($ids === []) {
            return;
        }

        DB::transaction(function () use ($ids) {
            if (Schema::hasTable('user_group_permissions')) {
                DB::table('user_group_permissions')->whereIn('permission_id', $ids)->delete();
            }
            DB::table('permissions')->whereIn('id', $ids)->delete();
        });

        app(\App\Services\PermissionHierarchy::class)->invalidate();
    }

    public function down(): void
    {
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const KEYS = [
        'view_magento/product_group',
        'manage_magento/product_group',
        'view_magento/listing_template',
        'manage_magento/listing_template',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        $ids = DB::table('permissions')->whereIn('key', self::KEYS)->pluck('id')->all();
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

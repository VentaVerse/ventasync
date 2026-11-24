<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('permissions') || ! Schema::hasTable('user_group_permissions')) {
            return;
        }

        $admin = DB::table('user_groups')->where('name', 'Administrator')->value('id');

        foreach (['view', 'manage'] as $tier) {
            $from = DB::table('permissions')->where('key', $tier . '_tiktok/product_group')->value('id');
            $groups = $from === null ? [] : DB::table('user_group_permissions')->where('permission_id', $from)->pluck('user_group_id')->all();
            if ($admin !== null) {
                $groups[] = $admin;
            }
            if ($groups === []) {
                continue;
            }

            $key = $tier . '_tiktok/category';
            DB::table('permissions')->insertOrIgnore(['key' => $key]);
            $to = DB::table('permissions')->where('key', $key)->value('id');

            foreach (array_unique($groups) as $group) {
                DB::table('user_group_permissions')->insertOrIgnore(['user_group_id' => $group, 'permission_id' => $to]);
            }
        }

        app(\App\Services\PermissionHierarchy::class)->invalidate();
    }

    public function down(): void
    {
    }
};

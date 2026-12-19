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

        $ids = DB::table('permissions')->whereIn('key', ['view_settings/fulfillment', 'manage_settings/fulfillment'])->pluck('id');

        DB::table('user_group_permissions')->whereIn('permission_id', $ids)->delete();
        DB::table('permissions')->whereIn('id', $ids)->delete();
    }

    public function down(): void
    {
    }
};

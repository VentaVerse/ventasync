<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('permissions') || ! Schema::hasTable('user_group_permissions') || ! Schema::hasTable('user_groups')) {
            return;
        }

        $id = DB::table('permissions')->where('key', 'manage_account/password')->value('id')
            ?? DB::table('permissions')->insertGetId(['key' => 'manage_account/password']);

        foreach (DB::table('user_groups')->pluck('id') as $groupId) {
            DB::table('user_group_permissions')->updateOrInsert(['user_group_id' => $groupId, 'permission_id' => $id]);
        }
    }

    public function down(): void
    {
    }
};

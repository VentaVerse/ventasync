<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ch_tiktok_stores') && ! Schema::hasColumn('ch_tiktok_stores', 'apply_order_pushes')) {
            Schema::table('ch_tiktok_stores', function (Blueprint $table) {
                $table->boolean('apply_order_pushes')->default(0);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('ch_tiktok_stores') && Schema::hasColumn('ch_tiktok_stores', 'apply_order_pushes')) {
            Schema::table('ch_tiktok_stores', function (Blueprint $table) {
                $table->dropColumn('apply_order_pushes');
            });
        }
    }
};

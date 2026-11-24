<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const COLUMNS = ['last_brand_sync_at', 'last_product_sync_at'];

    public function up(): void
    {
        if (! Schema::hasTable('ch_opencart_stores')) {
            return;
        }
        foreach (self::COLUMNS as $column) {
            if (Schema::hasColumn('ch_opencart_stores', $column)) {
                Schema::table('ch_opencart_stores', fn (Blueprint $t) => $t->dropColumn($column));
            }
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('ch_opencart_stores')) {
            return;
        }
        foreach (self::COLUMNS as $column) {
            if (! Schema::hasColumn('ch_opencart_stores', $column)) {
                Schema::table('ch_opencart_stores', fn (Blueprint $t) => $t->timestamp($column)->nullable());
            }
        }
    }
};

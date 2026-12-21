<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ch_lazada_stores')) {
            return;
        }

        Schema::table('ch_lazada_stores', function (Blueprint $table) {
            if (! Schema::hasColumn('ch_lazada_stores', 'seller_id')) {
                $table->string('seller_id', 32)->nullable()->index();
            }
            if (! Schema::hasColumn('ch_lazada_stores', 'apply_order_pushes')) {
                $table->boolean('apply_order_pushes')->default(0);
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('ch_lazada_stores')) {
            return;
        }

        Schema::table('ch_lazada_stores', function (Blueprint $table) {
            foreach (['seller_id', 'apply_order_pushes'] as $column) {
                if (Schema::hasColumn('ch_lazada_stores', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};

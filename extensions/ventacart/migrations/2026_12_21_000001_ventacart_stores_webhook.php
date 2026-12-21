<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ch_ventacart_stores')) {
            return;
        }

        Schema::table('ch_ventacart_stores', function (Blueprint $table) {
            if (! Schema::hasColumn('ch_ventacart_stores', 'webhook_secret')) {
                $table->text('webhook_secret')->nullable();
            }
            if (! Schema::hasColumn('ch_ventacart_stores', 'apply_order_pushes')) {
                $table->boolean('apply_order_pushes')->default(0);
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('ch_ventacart_stores')) {
            return;
        }

        Schema::table('ch_ventacart_stores', function (Blueprint $table) {
            foreach (['webhook_secret', 'apply_order_pushes'] as $column) {
                if (Schema::hasColumn('ch_ventacart_stores', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};

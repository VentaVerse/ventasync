<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ch_ventacart_stores') && ! Schema::hasColumn('ch_ventacart_stores', 'new_listing_defaults')) {
            Schema::table('ch_ventacart_stores', function (Blueprint $t) {
                $t->json('new_listing_defaults')->nullable();
            });
        }
        if (Schema::hasTable('ch_ventacart_listings') && ! Schema::hasColumn('ch_ventacart_listings', 'filled_from')) {
            Schema::table('ch_ventacart_listings', function (Blueprint $t) {
                $t->json('filled_from')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('ch_ventacart_listings', 'filled_from')) {
            Schema::table('ch_ventacart_listings', function (Blueprint $t) {
                $t->dropColumn('filled_from');
            });
        }
        if (Schema::hasColumn('ch_ventacart_stores', 'new_listing_defaults')) {
            Schema::table('ch_ventacart_stores', function (Blueprint $t) {
                $t->dropColumn('new_listing_defaults');
            });
        }
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ch_opencart_stores') && ! Schema::hasColumn('ch_opencart_stores', 'new_listing_defaults')) {
            Schema::table('ch_opencart_stores', function (Blueprint $t) {
                $t->json('new_listing_defaults')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('ch_opencart_stores', 'new_listing_defaults')) {
            Schema::table('ch_opencart_stores', function (Blueprint $t) {
                $t->dropColumn('new_listing_defaults');
            });
        }
    }
};

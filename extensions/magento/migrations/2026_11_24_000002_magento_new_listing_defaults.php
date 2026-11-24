<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ch_magento_stores') && ! Schema::hasColumn('ch_magento_stores', 'new_listing_defaults')) {
            Schema::table('ch_magento_stores', function (Blueprint $t) {
                $t->json('new_listing_defaults')->nullable();
            });
        }
        if (Schema::hasTable('ch_magento_listings') && ! Schema::hasColumn('ch_magento_listings', 'filled_from')) {
            Schema::table('ch_magento_listings', function (Blueprint $t) {
                $t->json('filled_from')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('ch_magento_listings', 'filled_from')) {
            Schema::table('ch_magento_listings', function (Blueprint $t) {
                $t->dropColumn('filled_from');
            });
        }
        if (Schema::hasColumn('ch_magento_stores', 'new_listing_defaults')) {
            Schema::table('ch_magento_stores', function (Blueprint $t) {
                $t->dropColumn('new_listing_defaults');
            });
        }
    }
};

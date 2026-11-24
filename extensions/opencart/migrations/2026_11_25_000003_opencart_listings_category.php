<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ch_opencart_listings') || Schema::hasColumn('ch_opencart_listings', 'opencart_category_id')) {
            return;
        }

        Schema::table('ch_opencart_listings', function (Blueprint $t) {
            $t->unsignedBigInteger('opencart_category_id')->nullable()->after('product_id');
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('ch_opencart_listings', 'opencart_category_id')) {
            Schema::table('ch_opencart_listings', function (Blueprint $t) {
                $t->dropColumn('opencart_category_id');
            });
        }
    }
};

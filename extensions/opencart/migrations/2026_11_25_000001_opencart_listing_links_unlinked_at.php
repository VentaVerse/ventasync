<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ch_opencart_listing_links') || Schema::hasColumn('ch_opencart_listing_links', 'unlinked_at')) {
            return;
        }

        Schema::table('ch_opencart_listing_links', function (Blueprint $t) {
            $t->timestamp('unlinked_at')->nullable()->after('sku');
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('ch_opencart_listing_links', 'unlinked_at')) {
            Schema::table('ch_opencart_listing_links', function (Blueprint $t) {
                $t->dropColumn('unlinked_at');
            });
        }
    }
};

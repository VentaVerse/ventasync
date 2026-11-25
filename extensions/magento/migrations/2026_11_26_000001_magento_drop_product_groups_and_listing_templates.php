<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLES = [
        'ch_magento_product_group_products',
        'ch_magento_product_groups',
        'ch_magento_listing_templates',
    ];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            if (Schema::hasTable($table)) {
                Schema::drop($table);
            }
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('ch_magento_listing_templates')) {
            Schema::create('ch_magento_listing_templates', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('store_id')->nullable();
                $t->string('name', 64);
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('ch_magento_product_groups')) {
            Schema::create('ch_magento_product_groups', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('store_id')->nullable();
                $t->string('name', 255);
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('ch_magento_product_group_products')) {
            Schema::create('ch_magento_product_group_products', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('magento_product_group_id');
                $t->unsignedInteger('product_id');
                $t->timestamps();
            });
        }
    }
};

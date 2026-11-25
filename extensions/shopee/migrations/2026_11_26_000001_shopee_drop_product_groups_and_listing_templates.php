<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLES = [
        'ch_shopee_product_group_products',
        'ch_shopee_product_groups',
        'ch_shopee_listing_template_attributes',
        'ch_shopee_listing_templates',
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
        if (! Schema::hasTable('ch_shopee_listing_templates')) {
            Schema::create('ch_shopee_listing_templates', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('store_id')->nullable();
                $t->string('name', 64);
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('ch_shopee_listing_template_attributes')) {
            Schema::create('ch_shopee_listing_template_attributes', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('listing_template_id');
            });
        }
        if (! Schema::hasTable('ch_shopee_product_groups')) {
            Schema::create('ch_shopee_product_groups', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('store_id')->nullable();
                $t->string('name', 255);
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('ch_shopee_product_group_products')) {
            Schema::create('ch_shopee_product_group_products', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('shopee_product_group_id');
                $t->unsignedInteger('product_id');
                $t->timestamps();
            });
        }
    }
};

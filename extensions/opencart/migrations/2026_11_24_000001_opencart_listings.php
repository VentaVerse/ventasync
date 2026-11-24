<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ch_opencart_stores') || Schema::hasTable('ch_opencart_listings')) {
            return;
        }

        Schema::create('ch_opencart_listings', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('store_id');
            $t->unsignedInteger('product_id');
            $t->decimal('markup_percent', 8, 2)->nullable();
            $t->decimal('markup_fixed', 12, 2)->nullable();
            $t->decimal('price', 15, 4)->nullable();
            $t->decimal('weight', 8, 3)->nullable();
            $t->decimal('package_length', 10, 2)->nullable();
            $t->decimal('package_width', 10, 2)->nullable();
            $t->decimal('package_height', 10, 2)->nullable();
            $t->string('name', 255)->nullable();
            $t->text('description')->nullable();
            $t->json('image_order')->nullable();
            $t->json('image_off')->nullable();
            $t->unsignedBigInteger('description_prefix_id')->nullable();
            $t->unsignedBigInteger('description_suffix_id')->nullable();
            $t->unsignedBigInteger('watermark_template_id')->nullable();
            $t->boolean('watermark_all_images')->default(0);
            $t->string('live_status', 16)->nullable();
            $t->timestamp('live_checked_at')->nullable();
            $t->timestamp('last_pushed_at')->nullable();
            $t->string('last_push_source', 16)->nullable();
            $t->json('last_push_settings')->nullable();
            $t->string('last_push_error', 480)->nullable();
            $t->timestamp('last_push_failed_at')->nullable();
            $t->timestamp('catalog_seen_at')->nullable();
            $t->json('filled_from')->nullable();
            $t->timestamps();
            $t->index('product_id', 'ch_opencart_listings_product_id_index');
            $t->unique(['store_id', 'product_id'], 'ch_opencart_listings_store_id_product_id_unique');
            $t->foreign('store_id', 'ch_opencart_listings_store_id_foreign')->references('id')->on('ch_opencart_stores')->onDelete('cascade');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ch_opencart_listings');
    }
};

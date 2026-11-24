<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ch_opencart_categories')) {
            return;
        }

        Schema::create('ch_opencart_categories', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('store_id');
            $table->unsignedBigInteger('opencart_category_id');
            $table->string('name', 255);
            $table->unsignedBigInteger('parent_id')->nullable();
            $table->boolean('enabled')->default(1);
            $table->timestamp('created_at')->nullable();
            $table->timestamp('updated_at')->nullable();
            $table->unique(['store_id', 'opencart_category_id'], 'ch_opencart_categories_store_id_opencart_category_id_unique');
            $table->foreign('store_id', 'ch_opencart_categories_store_id_foreign')->references('id')->on('ch_opencart_stores')->onDelete('cascade');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ch_opencart_categories');
    }
};

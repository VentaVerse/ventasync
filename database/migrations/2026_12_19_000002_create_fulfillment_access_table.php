<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('fulfillment_access')) {
            return;
        }

        Schema::create('fulfillment_access', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('channel', 32);
            $table->unsignedBigInteger('store_id');
            $table->string('level', 16);
            $table->timestamps();
            $table->unique(['user_id', 'channel', 'store_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fulfillment_access');
    }
};

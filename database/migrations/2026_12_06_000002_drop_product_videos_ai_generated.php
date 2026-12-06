<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('product_videos', 'ai_generated')) {
            Schema::table('product_videos', function (Blueprint $table) {
                $table->dropColumn('ai_generated');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasColumn('product_videos', 'ai_generated')) {
            Schema::table('product_videos', function (Blueprint $table) {
                $table->boolean('ai_generated')->default(0)->after('duration_ms');
            });
        }
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('settings', function (Blueprint $table) {
            $table->string('company_name', 255)->nullable()->default(null)->change();
        });
    }

    public function down(): void
    {
        DB::table('settings')->whereNull('company_name')->update(['company_name' => 'Company']);
        Schema::table('settings', function (Blueprint $table) {
            $table->string('company_name', 255)->default('Company')->change();
        });
    }
};

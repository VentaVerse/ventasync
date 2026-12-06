<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('media_files')) {
            return;
        }

        $collation = $this->pathCollation();

        Schema::create('media_files', function (Blueprint $table) use ($collation) {
            $table->id();
            $path = $table->string('path', 512);
            if ($collation !== null) {
                $path->charset('utf8mb4')->collation($collation);
            }
            $path->unique();
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->unsignedBigInteger('bytes')->nullable();
            $table->string('mime', 50)->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('created_by_name', 255)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('media_files') && DB::table('media_files')->exists()) {
            throw new RuntimeException('media_files still holds rows: back up and empty the media index before rolling back');
        }

        Schema::dropIfExists('media_files');
    }

    private function pathCollation(): ?string
    {
        if (! in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            return null;
        }

        $available = collect(DB::select("SHOW COLLATION WHERE Charset = 'utf8mb4'"))->pluck('Collation')->all();

        foreach (['utf8mb4_0900_bin', 'utf8mb4_nopad_bin', 'utf8mb4_bin'] as $collation) {
            if (in_array($collation, $available, true)) {
                return $collation;
            }
        }

        return null;
    }
};

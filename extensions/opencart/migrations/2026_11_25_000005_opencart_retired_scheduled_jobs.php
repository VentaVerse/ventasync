<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('scheduled_jobs')) {
            return;
        }

        $retired = DB::table('scheduled_jobs')->where('command', 'like', 'opencart:%')->get(['id', 'command'])
            ->filter(fn ($job) => preg_match('/^opencart:(pull-qty(\s|$)|sync\s+(products|categories|brands|variations|manufacturers|options|all)(\s|$))/', trim((string) $job->command)) === 1)
            ->pluck('id')->all();

        if ($retired !== []) {
            DB::table('scheduled_jobs')->whereIn('id', $retired)->delete();
        }
    }

    public function down(): void
    {
    }
};

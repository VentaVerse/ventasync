<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const COLUMNS = [
        'products' => ['cost' => 4, 'cost_amount' => 4, 'cost_percentage' => 2, 'cost_additional' => 4],
        'product_variation_values' => ['cost' => 4, 'cost_amount' => 4, 'cost_percentage' => 2, 'cost_additional' => 4],
        'product_variations' => ['absolute_cost' => 4, 'cost_amount' => 4, 'cost_additional' => 4],
        'order_products' => ['cost' => 4],
    ];

    public function up(): void
    {
        foreach (self::COLUMNS as $table => $columns) {
            $present = $this->present($table, $columns);
            if ($present === []) {
                continue;
            }
            Schema::table($table, function (Blueprint $blueprint) use ($present) {
                foreach ($present as $column => $scale) {
                    $blueprint->decimal($column, 15, $scale)->nullable()->default(null)->change();
                }
            });
        }
    }

    public function down(): void
    {
        foreach (self::COLUMNS as $table => $columns) {
            $present = $this->present($table, $columns);
            if ($present === []) {
                continue;
            }
            foreach (array_keys($present) as $column) {
                DB::table($table)->whereNull($column)->update([$column => 0]);
            }
            Schema::table($table, function (Blueprint $blueprint) use ($present) {
                foreach ($present as $column => $scale) {
                    $blueprint->decimal($column, 15, $scale)->default(0)->change();
                }
            });
        }
    }

    private function present(string $table, array $columns): array
    {
        if (! Schema::hasTable($table)) {
            return [];
        }

        return array_filter($columns, fn ($scale, $column) => Schema::hasColumn($table, $column), ARRAY_FILTER_USE_BOTH);
    }
};

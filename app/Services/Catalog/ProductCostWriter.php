<?php

namespace App\Services\Catalog;

use App\Models\Catalog\Product;
use App\Services\ActivityLogger;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class ProductCostWriter
{
    private const PRODUCT_FIELDS = ['cost_amount', 'cost_percentage', 'cost_additional'];

    private const VARIATION_FIELDS = ['cost_amount', 'cost_additional'];

    public function set(int $productId, ?string $variationSku, array $fields, string $reason, string $actor): array
    {
        $product = Product::query()->find($productId);
        if (! $product) {
            throw new RuntimeException('Product ' . $productId . ' does not exist.');
        }

        $sku = trim((string) $variationSku);

        return $sku === ''
            ? $this->setParent($product, $this->only($fields, self::PRODUCT_FIELDS), $reason, $actor)
            : $this->setVariation($product, $sku, $fields, $reason, $actor);
    }

    private function only(array $fields, array $allowed): array
    {
        $picked = [];
        foreach ($allowed as $key) {
            if (array_key_exists($key, $fields) && $fields[$key] !== null) {
                $value = (float) $fields[$key];
                if ($value < 0) {
                    throw new RuntimeException('A cost cannot be negative.');
                }
                $picked[$key] = $value;
            }
        }

        if ($picked === []) {
            throw new RuntimeException('Give at least one of: ' . implode(', ', $allowed) . '.');
        }

        return $picked;
    }

    private function setParent(Product $product, array $fields, string $reason, string $actor): array
    {
        $before = $this->parentFields($product);
        $after = array_merge($before, $fields);
        $unitBefore = (float) $product->cost;
        $unitAfter = round($after['cost_amount'] + ($after['cost_percentage'] / 100 * (float) $product->price) + $after['cost_additional'], 4);

        DB::transaction(function () use ($product, $after, $unitAfter, $before) {
            $product->forceFill($after + ['cost' => $unitAfter, 'date_modified' => now()])->save();

            if ($after['cost_percentage'] !== $before['cost_percentage']) {
                $this->refreshVariations((int) $product->product_id, $after['cost_percentage']);
            }
        });

        $this->log($product, 'the cost of ' . $this->named($product), (string) ($product->sku ?? ''), $before, $after, $unitBefore, $unitAfter, $reason, $actor);

        return [
            'target' => 'product',
            'sku' => (string) ($product->sku ?? ''),
            'before' => $before + ['unit_cost' => $unitBefore],
            'after' => $after + ['unit_cost' => $unitAfter],
        ];
    }

    private function setVariation(Product $product, string $sku, array $fields, string $reason, string $actor): array
    {
        if (array_key_exists('cost_percentage', $fields) && $fields['cost_percentage'] !== null) {
            throw new RuntimeException(
                'A variation has no percentage of its own; it uses the product\'s. Leave variation_sku out to change the product\'s cost_percentage.'
            );
        }
        $fields = $this->only($fields, self::VARIATION_FIELDS);
        $needle = strtolower($sku);

        $combo = DB::table('product_variations')
            ->where('product_id', $product->product_id)
            ->whereRaw('LOWER(TRIM(sku)) = ?', [$needle])
            ->first(['id', 'absolute_price', 'cost_amount', 'cost_additional', 'absolute_cost']);

        $pov = DB::table('product_variation_values')
            ->where('product_id', $product->product_id)
            ->whereRaw('LOWER(TRIM(sku)) = ?', [$needle])
            ->first(['product_variation_value_id', 'absolute_price', 'cost_amount', 'cost_additional', 'absolute_cost']);

        if (! $combo && ! $pov) {
            throw new RuntimeException(
                'Product ' . $product->product_id . ' has no variation with SKU ' . $sku
                . '. Read the product first and use one of the SKUs it lists.'
            );
        }

        $row = $combo ?? $pov;
        $before = [
            'cost_amount' => (float) ($row->cost_amount ?? 0),
            'cost_additional' => (float) ($row->cost_additional ?? 0),
        ];
        $after = array_merge($before, $fields);
        $pct = (float) ($product->cost_percentage ?? 0);
        $unitBefore = (float) ($row->absolute_cost ?? 0);
        $unitAfter = $this->unit($after['cost_amount'], (float) ($row->absolute_price ?? 0), $pct, $after['cost_additional']);

        DB::transaction(function () use ($combo, $pov, $after, $pct) {
            if ($combo) {
                DB::table('product_variations')->where('id', $combo->id)->update($after + [
                    'absolute_cost' => $this->unit($after['cost_amount'], (float) $combo->absolute_price, $pct, $after['cost_additional']),
                    'updated_at' => now(),
                ]);
            }
            if ($pov) {
                DB::table('product_variation_values')->where('product_variation_value_id', $pov->product_variation_value_id)->update($after + [
                    'cost' => 0,
                    'cost_prefix' => '+',
                    'cost_percentage' => $pct,
                    'absolute_cost' => $this->unit($after['cost_amount'], (float) $pov->absolute_price, $pct, $after['cost_additional']),
                ]);
            }
        });

        Product::query()->whereKey($product->product_id)->update(['date_modified' => now()]);

        $this->log($product, 'the cost of variation ' . $sku . ' of ' . $this->named($product), $sku, $before, $after, $unitBefore, $unitAfter, $reason, $actor);

        return [
            'target' => 'variation',
            'sku' => $sku,
            'before' => $before + ['unit_cost' => $unitBefore],
            'after' => $after + ['unit_cost' => $unitAfter],
        ];
    }

    public function afterPriceChange(int $productId, ?int $variationId = null, ?int $variationValueId = null): void
    {
        $product = DB::table('products')->where('product_id', $productId)
            ->first(['price', 'cost_amount', 'cost_percentage', 'cost_additional']);
        if (! $product) {
            return;
        }

        $pct = (float) $product->cost_percentage;

        if ($variationId === null && $variationValueId === null) {
            DB::table('products')->where('product_id', $productId)->update([
                'cost' => $this->unit((float) $product->cost_amount, (float) $product->price, $pct, (float) $product->cost_additional),
            ]);

            return;
        }

        if ($variationId !== null) {
            $this->refreshRows('product_variations', 'id', DB::table('product_variations')->where('id', $variationId), $pct, false);
        }
        if ($variationValueId !== null) {
            $this->refreshRows('product_variation_values', 'product_variation_value_id', DB::table('product_variation_values')->where('product_variation_value_id', $variationValueId), $pct, true);
        }
    }

    private function refreshVariations(int $productId, float $pct): void
    {
        $this->refreshRows('product_variations', 'id', DB::table('product_variations')->where('product_id', $productId), $pct, false);
        $this->refreshRows('product_variation_values', 'product_variation_value_id', DB::table('product_variation_values')->where('product_id', $productId), $pct, true);
    }

    private function refreshRows(string $table, string $key, $query, float $pct, bool $hasPercentage): void
    {
        foreach ($query->where('cost_amount', '>', 0)->get([$key, 'absolute_price', 'cost_amount', 'cost_additional']) as $row) {
            DB::table($table)->where($key, $row->{$key})->update(
                ['absolute_cost' => $this->unit((float) $row->cost_amount, (float) $row->absolute_price, $pct, (float) $row->cost_additional)]
                + ($hasPercentage ? ['cost_percentage' => $pct] : [])
            );
        }
    }

    private function unit(float $amount, float $price, float $pct, float $add): float
    {
        return round($amount + ($pct / 100 * $price) + $add, 4);
    }

    private function parentFields(Product $product): array
    {
        return [
            'cost_amount' => (float) ($product->cost_amount ?? 0),
            'cost_percentage' => (float) ($product->cost_percentage ?? 0),
            'cost_additional' => (float) ($product->cost_additional ?? 0),
        ];
    }

    private function named(Product $product): string
    {
        $name = \App\Channels\Listings\CatalogCopy::title((string) DB::table('product_descriptions')
            ->where('product_id', $product->product_id)
            ->where('language_id', (int) config('catalog.default_language_id'))
            ->value('name'));

        return ($name !== '' ? $name : 'product ' . $product->product_id) . ' (SKU: ' . (string) ($product->sku ?? '') . ')';
    }

    private function log(Product $product, string $what, string $sku, array $before, array $after, float $unitBefore, float $unitAfter, string $reason, string $actor): void
    {
        $changes = [];
        foreach ($after as $key => $value) {
            if ((float) $before[$key] !== (float) $value) {
                $changes[$key] = [$before[$key], $value];
            }
        }

        ActivityLogger::log(
            'updated',
            'Product',
            (int) $product->product_id,
            $actor . ' set ' . $what . ' from ' . number_format($unitBefore, 2) . ' to ' . number_format($unitAfter, 2) . '. Reason: ' . $reason,
            $changes + [
                'actor' => $actor,
                'reason' => $reason,
                'product' => $this->named($product),
                'sku' => $sku,
                'cost_before' => $unitBefore,
                'cost_after' => $unitAfter,
            ],
            'api'
        );
    }
}

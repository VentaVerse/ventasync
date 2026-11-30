<?php

namespace Tests\Feature\Media\Fixtures;

use Illuminate\Support\Facades\DB;

/**
 * Per app: VentaSync's version of the shared fixture, over the Master Catalog's tables. The
 * shared tests only call these methods, so they never name a table or a column.
 *
 * Every method takes and gives keys as ints. A kind is one of 'product' (a product's main
 * picture), 'gallery' (one of a product's gallery pictures), 'variant' (a Variation's picture),
 * 'category' and 'brand'. MediaServiceProvider registers all five, under the labels 'products'
 * (product, gallery and Variation, owned by the product), 'categories' and 'brands'.
 *
 *   product(?string $image = null): int                a product, with its main picture
 *   gallery(int $product, string $path): int           a gallery picture of that product
 *   variant(int $product, ?string $image = null): int  a Variation of that product
 *   category(?string $image = null): int               a category
 *   brand(?string $image = null): int                  a brand
 *   image(string $kind, int $key): ?string             the picture path a row holds now
 *   brandNamed(string $name): mixed                    a brand's id, which CatalogBrandNames reads the name from
 */
final class Rows
{
    private static int $sequence = 0;

    private const TABLES = [
        'product' => ['products', 'image', 'product_id'],
        'gallery' => ['product_images', 'image', 'product_image_id'],
        'variant' => ['product_variations', 'image', 'id'],
        'category' => ['categories', 'image', 'category_id'],
        'brand' => ['brands', 'image', 'brand_id'],
    ];

    public static function product(?string $image = null): int
    {
        $n = ++self::$sequence;

        return (int) DB::table('products')->insertGetId([
            'sku' => 'DEMO-'.sprintf('%03d', $n), 'price' => 1, 'quantity' => 1, 'image' => $image,
            'date_added' => now(), 'date_modified' => now(),
        ], 'product_id');
    }

    public static function gallery(int $product, string $path): int
    {
        return (int) DB::table('product_images')->insertGetId(['product_id' => $product, 'image' => $path, 'sort_order' => 0], 'product_image_id');
    }

    public static function variant(int $product, ?string $image = null): int
    {
        $n = ++self::$sequence;

        return (int) DB::table('product_variations')->insertGetId([
            'product_id' => $product, 'sku' => 'DEMO-V'.sprintf('%03d', $n), 'quantity' => 1, 'image' => $image,
        ]);
    }

    public static function category(?string $image = null): int
    {
        return (int) DB::table('categories')->insertGetId(['image' => $image, 'date_added' => now(), 'date_modified' => now()], 'category_id');
    }

    public static function brand(?string $image = null): int
    {
        $n = ++self::$sequence;

        return (int) DB::table('brands')->insertGetId(['name' => 'Demo Brand '.$n, 'image' => $image], 'brand_id');
    }

    public static function image(string $kind, int $key): ?string
    {
        [$table, $column, $id] = self::TABLES[$kind];
        $value = DB::table($table)->where($id, $key)->value($column);

        return $value === null ? null : (string) $value;
    }

    public static function brandNamed(string $name): mixed
    {
        return (int) DB::table('brands')->insertGetId(['name' => $name], 'brand_id');
    }
}

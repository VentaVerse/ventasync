<?php

namespace Tests\Feature\Media\Fixtures;

use App\Models\Catalog\Brand;
use App\Models\Catalog\Category;
use App\Models\Catalog\Product;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Master Catalog rows that hold library paths, written plainly so a test controls every value.
 * Each model answers ->id with its own key, as the shared tests read it.
 */
final class Rows
{
    private static int $sequence = 0;

    /** @param  array<string, mixed>  $attributes */
    public static function product(array $attributes = []): Product
    {
        $n = ++self::$sequence;
        $id = DB::table('products')->insertGetId([
            'sku' => 'DEMO-'.sprintf('%03d', $n), 'price' => 1, 'quantity' => 1,
            'date_added' => now(), 'date_modified' => now(), ...$attributes,
        ], 'product_id');

        return RowsProduct::query()->findOrFail($id);
    }

    /** @param  array<string, mixed>  $attributes */
    public static function variant(array $attributes = []): Model
    {
        $n = ++self::$sequence;
        $attributes['product_id'] ??= self::product()->id;
        $id = DB::table('product_variations')->insertGetId([
            'sku' => 'DEMO-V'.sprintf('%03d', $n), 'quantity' => 1, ...$attributes,
        ]);

        return RowsVariation::query()->findOrFail($id);
    }

    public static function gallery(int $productId, string $path): int
    {
        return DB::table('product_images')->insertGetId(['product_id' => $productId, 'image' => $path, 'sort_order' => 0], 'product_image_id');
    }

    /** @param  array<string, mixed>  $attributes */
    public static function category(array $attributes = []): Category
    {
        $id = DB::table('categories')->insertGetId([
            'date_added' => now(), 'date_modified' => now(), ...$attributes,
        ], 'category_id');

        return RowsCategory::query()->findOrFail($id);
    }

    /** @param  array<string, mixed>  $attributes */
    public static function brand(array $attributes = []): Brand
    {
        $n = ++self::$sequence;
        $id = DB::table('brands')->insertGetId(['name' => 'Demo Brand '.$n, ...$attributes], 'brand_id');

        return RowsBrand::query()->findOrFail($id);
    }
}

class RowsProduct extends Product
{
    public function getIdAttribute(): int
    {
        return (int) $this->getKey();
    }
}

class RowsVariation extends Model
{
    protected $table = 'product_variations';

    public $timestamps = false;
}

class RowsCategory extends Category
{
    public function getIdAttribute(): int
    {
        return (int) $this->getKey();
    }
}

class RowsBrand extends Brand
{
    public function getIdAttribute(): int
    {
        return (int) $this->getKey();
    }
}

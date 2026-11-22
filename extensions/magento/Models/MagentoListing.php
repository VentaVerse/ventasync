<?php

namespace Extensions\Magento\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class MagentoListing extends Model
{
    use Concerns\BelongsToMagentoStore, \App\Channels\Listings\KeepsItsOwnCopy;

    public const STATUS_PUBLISH = 'publish';
    public const STATUS_DRAFT = 'draft';
    public const STATUS_PENDING = 'pending';
    public const STATUS_PRIVATE = 'private';
    public const STATUS_MISSING = 'missing';

    protected $table = 'ch_magento_listings';

    protected $fillable = [
                'image_off', 'video_path', 'video_off',
'store_id', 'product_id', 'magento_category_id',
        'description_prefix_id', 'description_suffix_id', 'watermark_template_id', 'watermark_all_images', 'markup_percent', 'markup_fixed', 'price', 'weight', 'package_length', 'package_width', 'package_height', 'sale_percent', 'sale_starts_at', 'sale_ends_at', 'name', 'description', 'image_order',
        'live_status', 'live_checked_at',
        'last_pushed_at', 'last_push_source', 'last_push_settings', 'last_push_error', 'last_push_failed_at',
    ];

    protected $casts = [
        'watermark_all_images' => 'boolean','live_checked_at' => 'datetime', 'last_pushed_at' => 'datetime', 'last_push_failed_at' => 'datetime', 'last_push_settings' => 'array', 'image_order' => 'array', 'image_off' => 'array', 'catalog_seen_at' => 'datetime','markup_percent' => 'float', 'markup_fixed' => 'float', 'price' => 'float', 'weight' => 'float', 'package_length' => 'integer', 'package_width' => 'integer', 'package_height' => 'integer', 'sale_percent' => 'float', 'sale_starts_at' => 'datetime', 'sale_ends_at' => 'datetime'];

    public function priceFor(float $corePrice): float
    {
        return round($corePrice + ($corePrice * (float) ($this->markup_percent ?? 0) / 100) + (float) ($this->markup_fixed ?? 0), 2);
    }

    public function hasPriceRule(): bool
    {
        return $this->markup_percent !== null || $this->markup_fixed !== null;
    }

    public static function startingPrice(?self $listing, float $catalogPrice, bool $hasVariations): float
    {
        return ! $hasVariations && $listing && $listing->price !== null ? (float) $listing->price : $catalogPrice;
    }

    public static function catalogHasVariations(int $productId): bool
    {
        return DB::table('product_variations')->where('product_id', $productId)->exists()
            || DB::table('product_variation_values')->where('product_id', $productId)->exists();
    }

    public static function parcelFor(?self $listing, object $catalog): array
    {
        return [
            'weight' => (float) ($listing?->weight ?? $catalog->weight ?? 0),
            'length' => (float) ($listing?->package_length ?? $catalog->length ?? 0),
            'width' => (float) ($listing?->package_width ?? $catalog->width ?? 0),
            'height' => (float) ($listing?->package_height ?? $catalog->height ?? 0),
        ];
    }

    public static function ruleFor(?self $listing): \Closure
    {
        return fn (float $base): float => $listing && $listing->hasPriceRule() ? $listing->priceFor($base) : round($base, 2);
    }

    public static function categoryFor(?self $listing): ?int
    {
        return ((int) ($listing?->magento_category_id ?? 0)) ?: null;
    }

    public function overrides(): array
    {
        return array_filter(['name' => $this->name, 'description' => $this->description], fn ($v) => $v !== null && trim((string) $v) !== '');
    }

    public function mirror(?string $status): void
    {
        $this->forceFill(['live_status' => $status, 'live_checked_at' => now()])->save();
    }

    public function contentOverrides(): array
    {
        return ['title' => $this->name, 'description' => $this->description];
    }

    public static function copyColumns(): array
    {
        return ['title' => 'name', 'description' => 'description', 'images' => 'image_order', 'plain' => false];
    }

}

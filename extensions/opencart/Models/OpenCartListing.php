<?php

namespace Extensions\OpenCart\Models;

use App\Channels\Listings\KeepsItsOwnCopy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OpenCartListing extends Model
{
    use KeepsItsOwnCopy, \App\Channels\Listings\HasFilledFrom;

    protected $table = 'ch_opencart_listings';

    protected $fillable = [
        'store_id', 'product_id', 'opencart_category_id',
        'description_prefix_id', 'description_suffix_id', 'watermark_template_id', 'watermark_all_images',
        'markup_percent', 'markup_fixed', 'price',
        'weight', 'package_length', 'package_width', 'package_height',
        'name', 'description', 'image_order', 'image_off',
        'live_status', 'live_checked_at',
        'last_pushed_at', 'last_push_source', 'last_push_settings', 'last_push_error', 'last_push_failed_at',
    ];

    protected $casts = [
        'watermark_all_images' => 'boolean',
        'markup_percent' => 'float',
        'markup_fixed' => 'float',
        'price' => 'float',
        'weight' => 'float',
        'package_length' => 'decimal:2',
        'package_width' => 'decimal:2',
        'package_height' => 'decimal:2',
        'image_order' => 'array',
        'image_off' => 'array',
        'live_checked_at' => 'datetime',
        'last_pushed_at' => 'datetime',
        'last_push_settings' => 'array',
        'last_push_failed_at' => 'datetime',
        'catalog_seen_at' => 'datetime',
        'filled_from' => 'array',
    ];

    public function store(): BelongsTo
    {
        return $this->belongsTo(OpenCartStore::class, 'store_id');
    }

    public function priceFor(float $corePrice): float
    {
        return round(
            $corePrice
            + ($corePrice * (float) ($this->markup_percent ?? 0) / 100)
            + (float) ($this->markup_fixed ?? 0),
            2
        );
    }

    public function startingPrice(float $corePrice, bool $hasVariations): float
    {
        $own = $this->price !== null ? (float) $this->price : 0.0;

        return (! $hasVariations && $own > 0) ? $own : $corePrice;
    }

    public function itemPriceFor(float $corePrice, bool $hasVariations): float
    {
        return $this->priceFor($this->startingPrice($corePrice, $hasVariations));
    }

    public static function catalogHasVariations(int $productId): bool
    {
        return \Illuminate\Support\Facades\DB::table('product_variations')->where('product_id', $productId)->exists()
            || \Illuminate\Support\Facades\DB::table('product_variation_values')->where('product_id', $productId)->exists();
    }

    public function parcelFor(object $catalog): array
    {
        return [
            'weight' => (float) ($this->weight ?? $catalog->weight ?? 0),
            'length' => (float) ($this->package_length ?? $catalog->length ?? 0),
            'width' => (float) ($this->package_width ?? $catalog->width ?? 0),
            'height' => (float) ($this->package_height ?? $catalog->height ?? 0),
        ];
    }

    public static function categoryFor(?self $listing): ?int
    {
        return ((int) ($listing?->opencart_category_id ?? 0)) ?: null;
    }

    public function overrides(): array
    {
        return array_filter(['name' => $this->name, 'description' => $this->description], fn ($v) => $v !== null && trim((string) $v) !== '');
    }

    public static function copyColumns(): array
    {
        return ['title' => 'name', 'description' => 'description', 'images' => 'image_order', 'plain' => false];
    }
}

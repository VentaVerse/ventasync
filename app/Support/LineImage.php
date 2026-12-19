<?php

namespace App\Support;

use App\Services\Media\ImageCache;
use Illuminate\Support\Facades\DB;

final class LineImage
{
    private static array $own = [];

    public static function warm(array $skus): void
    {
        $skus = array_values(array_unique(array_filter(array_map(fn ($s) => trim((string) $s), $skus), fn ($s) => $s !== '' && ! array_key_exists($s, self::$own))));
        if ($skus === []) {
            return;
        }
        self::$own += array_fill_keys($skus, null);
        foreach (DB::table('product_variations')->whereIn('sku', $skus)
            ->whereNotNull('image')->where('image', '!=', '')->orderBy('id')->get(['sku', 'image']) as $row) {
            self::$own[trim((string) $row->sku)] ??= (string) $row->image;
        }
        CatalogImages::forSkus($skus);
    }

    public static function forget(): void
    {
        self::$own = [];
    }

    public static function url(?string $sku, ?string $storeImage = null, ?int $productId = null): ?string
    {
        $sku = trim((string) $sku);

        if ($sku !== '') {
            $own = array_key_exists($sku, self::$own) ? self::$own[$sku] : DB::table('product_variations')->where('sku', $sku)
                ->whereNotNull('image')->where('image', '!=', '')->value('image');
            if ($own) {
                return self::address($own);
            }
        }

        $storeImage = trim((string) $storeImage);
        if ($storeImage !== '') {
            return $storeImage;
        }

        $path = $sku !== '' ? (CatalogImages::forSkus([$sku])[$sku] ?? null) : null;
        if (! $path && $productId) {
            $path = DB::table('products')->where('product_id', $productId)->value('image');
        }

        return $path ? self::address($path) : null;
    }

    private static function address(string $path): ?string
    {
        return ImageCache::appUrl($path, ImageCache::PREVIEW) ?? ImageCache::url($path, ImageCache::PREVIEW);
    }
}

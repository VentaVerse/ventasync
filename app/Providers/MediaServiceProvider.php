<?php

namespace App\Providers;

use App\Models\User;
use App\Support\Media\ColumnReference;
use App\Support\Media\Contracts\BrandNames;
use App\Support\Media\Contracts\MediaSizes;
use App\Support\Media\MediaReferences;
use App\Support\MediaAdapters\CatalogBrandNames;
use App\Support\MediaAdapters\SettingsMediaSizes;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

/**
 * VentaSync's side of the shared media library (App\Support\Media): copy sizes from Settings,
 * brand folders named from the Master Catalog's brands, the Master Catalog columns that hold
 * library paths, and the library's abilities granted by the Media library permission row.
 * Each channel registers its own listing pictures, which follow a move but never count as use;
 * watermark templates and descriptions are not registered. A picture only they hold may be deleted.
 */
class MediaServiceProvider extends ServiceProvider
{
    public const PERMISSION = 'catalog/product_image';

    public const ABILITIES = [
        'media.view' => 'view',
        'media.upload' => 'manage',
        'media.edit' => 'manage',
        'media.delete' => 'manage',
    ];

    public function register(): void
    {
        $this->app->bind(BrandNames::class, CatalogBrandNames::class);
        $this->app->scoped(MediaSizes::class, SettingsMediaSizes::class);

        $this->app->extend(MediaReferences::class, function (MediaReferences $references): MediaReferences {
            $references->register(ColumnReference::path('products', 'image', 'products', 'product_id', key: 'product_id'));
            $references->register(ColumnReference::path('product_images', 'image', 'products', 'product_id', key: 'product_image_id'));
            $references->register(ColumnReference::path('product_variations', 'image', 'products', 'product_id'));
            $references->register(ColumnReference::path('brands', 'image', 'brands', key: 'brand_id'));
            $references->register(ColumnReference::path('categories', 'image', 'categories', key: 'category_id'));

            return $references;
        });
    }

    public function boot(): void
    {
        foreach (self::ABILITIES as $ability => $tier) {
            Gate::define($ability, fn ($user): bool => $user instanceof User && $user->hasPermission($tier.'_'.self::PERMISSION));
        }
    }
}

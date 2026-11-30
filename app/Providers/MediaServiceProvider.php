<?php

namespace App\Providers;

use App\Models\User;
use App\Support\Media\Contracts\BrandNames;
use App\Support\Media\Contracts\MediaSizes;
use App\Support\Media\MediaReferences;
use App\Support\MediaAdapters\CatalogBrandNames;
use App\Support\MediaAdapters\KeyedColumnReference;
use App\Support\MediaAdapters\SettingsMediaSizes;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

/**
 * VentaSync's side of the shared media library (App\Support\Media): copy sizes from Settings,
 * brand folders named from the Master Catalog's brands, the Master Catalog columns that hold
 * library paths, and the library's abilities granted by the Media library permission row.
 * Channel listing pictures, watermark templates and descriptions are not registered, so a
 * picture only they use may be deleted.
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
            $references->register(KeyedColumnReference::keyed('products', 'image', 'product_id', 'products', 'product_id'));
            $references->register(KeyedColumnReference::keyed('product_images', 'image', 'product_image_id', 'products', 'product_id'));
            $references->register(KeyedColumnReference::keyed('product_variations', 'image', 'id', 'products', 'product_id'));
            $references->register(KeyedColumnReference::keyed('brands', 'image', 'brand_id', 'brands'));
            $references->register(KeyedColumnReference::keyed('categories', 'image', 'category_id', 'categories'));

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

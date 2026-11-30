<?php

namespace Tests\Feature\Media\Fixtures;

use App\Support\Media\ConfigMediaSizes;
use App\Support\Media\Contracts\MediaSizes;
use Illuminate\Support\Facades\Storage;

/**
 * A fake media disk and the library's settings as the shared tests expect them, whatever the
 * app's own config says: a `catalog` root, a fixed `products` folder, square sizes of 200 and
 * 500 read from config, and no renaming of uploads. A test that needs another value sets it.
 */
trait InteractsWithMedia
{
    protected function setUpMedia(): void
    {
        Storage::fake('public');
        Storage::fake('local');

        config([
            'media.disk' => 'public',
            'media.root' => 'catalog',
            'media.url' => '/storage',
            'media.cache_dir' => 'cache',
            'media.fixed_folders' => ['products'],
            'media.product_folder' => 'products',
            'media.webp_to_jpeg' => false,
            'media.slug_names' => false,
            'media.sizes' => ['thumb' => ['side' => 200], 'preview' => ['side' => 500]],
        ]);
        // An app may read its sizes from its own settings; these tests read config.
        $this->app->bind(MediaSizes::class, ConfigMediaSizes::class);
        $this->app->forgetScopedInstances();
    }

    protected function putFile(string $path, string $bytes): void
    {
        Storage::disk('public')->put($path, $bytes);
    }

    /** The address of the library page, or of one of its endpoints: mediaUrl('browse?folder=catalog'). */
    protected function mediaUrl(string $endpoint = ''): string
    {
        $base = '/'.trim((string) config('media.routes.prefix'), '/').'/media';

        return $endpoint === '' ? $base : $base.'/'.$endpoint;
    }
}

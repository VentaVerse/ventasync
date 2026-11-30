<?php

namespace Tests\Feature\Media\Fixtures;

use Illuminate\Support\Facades\Storage;

/** A fake media disk with a fixed root, URL and cache folder, so paths in tests read plainly. */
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
        ]);
    }

    protected function putFile(string $path, string $bytes): void
    {
        Storage::disk('public')->put($path, $bytes);
    }
}

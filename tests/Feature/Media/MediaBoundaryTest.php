<?php

namespace Tests\Feature\Media;

use App\Support\Media\MediaCache;
use App\Support\Media\MediaLibrary;
use App\Support\Media\MediaMover;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Media\Fixtures\Images;
use Tests\Feature\Media\Fixtures\InteractsWithMedia;
use Tests\Feature\Media\Fixtures\MediaUser;
use Tests\TestCase;

class MediaBoundaryTest extends TestCase
{
    use InteractsWithMedia;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpMedia();
    }

    /** @return array<string, string> path => hash, for every file and folder on a disk */
    private function snapshot(string $disk): array
    {
        $disk = Storage::disk($disk);
        $out = [];
        foreach ($disk->allFiles() as $file) {
            $out[$file] = md5((string) $disk->get($file));
        }
        foreach ($disk->allDirectories() as $directory) {
            $out[$directory.'/'] = 'folder';
        }

        return $out;
    }

    public function test_the_core_writes_only_under_the_root_the_cache_and_the_plans(): void
    {
        $this->putFile('tmp/keep.txt', 'working file');
        $this->putFile('brand/logo.png', Images::png(3, 3));
        $before = $this->snapshot('public');
        $library = app(MediaLibrary::class);
        $user = MediaUser::make();

        $library->makeFolder('catalog', 'Brand A', $user);
        $library->makeFolder('catalog/Brand A', 'demo', $user);
        $uploaded = $library->upload([Images::upload('front.png', Images::png(300, 300))], 'catalog/Brand A', $user);
        $stored = $library->store(Images::jpeg(300, 300), 'side.jpg', 'catalog/Brand A/demo', $user);
        $library->upload([Images::upload('back.webp', Images::webp(20, 20))], 'catalog/products', $user);
        $library->browse('catalog/Brand A');
        $library->browse('catalog', 1, 'newest', 'front');
        $library->tree();
        $library->usage([...$uploaded, $stored, 'brand/logo.png', 'tmp/keep.txt']);
        app(MediaCache::class)->url('brand/logo.png');
        $library->pictures();
        $this->artisan('media:index')->assertExitCode(0);

        $renamed = $library->rename($uploaded[0], 'Front view', $user);
        $moved = $library->move([$renamed[$uploaded[0]], 'catalog/Brand A/demo'], 'catalog/products', $user);
        $library->rename('catalog/Brand A', 'Brand B', $user);
        $library->delete([$moved[$renamed[$uploaded[0]]], $moved['catalog/Brand A/demo'].'/'.basename($stored)], $user);
        $library->delete([$moved['catalog/Brand A/demo'], 'catalog/Brand B'], $user);
        // A plan left behind, so recovery's own writes are inside the check too.
        Storage::disk('public')->move('catalog/products/back.webp', 'catalog/back.webp');
        Storage::disk('local')->put(MediaMover::PLAN_DIR.'/left.json', json_encode(['moves' => ['catalog/products/back.webp' => 'catalog/back.webp']]));
        $this->assertSame(1, $library->pendingMoves());
        $this->artisan('media:recover')->assertExitCode(0);
        $this->assertTrue(Storage::disk('public')->exists('catalog/products/back.webp'));

        $after = $this->snapshot('public');
        $this->assertSame($before['tmp/keep.txt'], $after['tmp/keep.txt'] ?? null);
        $this->assertSame($before['brand/logo.png'], $after['brand/logo.png'] ?? null);
        $touched = [];
        foreach ($after as $path => $hash) {
            if (($before[$path] ?? null) !== $hash) {
                $touched[] = $path;
            }
        }
        $this->assertNotEmpty($touched);
        foreach ($touched as $path) {
            $this->assertTrue(
                str_starts_with($path, 'catalog/') || str_starts_with($path, 'cache/'),
                "{$path} was written outside the root and the cache.",
            );
        }
        foreach (array_keys($this->snapshot('local')) as $path) {
            $this->assertStringStartsWith(MediaMover::PLAN_DIR.'/', $path);
        }
    }
}

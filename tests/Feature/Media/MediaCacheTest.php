<?php

namespace Tests\Feature\Media;

use App\Support\Media\MediaCache;
use App\Support\Media\MediaUrl;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Media\Fixtures\Images;
use Tests\Feature\Media\Fixtures\InteractsWithMedia;
use Tests\TestCase;

class MediaCacheTest extends TestCase
{
    use InteractsWithMedia;

    /** @var list<string> */
    private array $outside = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpMedia();
    }

    protected function tearDown(): void
    {
        foreach ($this->outside as $path) {
            @unlink($path);
        }

        parent::tearDown();
    }

    private function cache(): MediaCache
    {
        return app(MediaCache::class);
    }

    private function push(int $side, int $maxBytes): void
    {
        config(['media.sizes.push' => ['side' => $side, 'max_bytes' => $maxBytes]]);
    }

    /** @return list<string> */
    private function files(): array
    {
        return Storage::disk('public')->allFiles();
    }

    public function test_a_wide_png_gives_a_white_cornered_square_jpeg(): void
    {
        $this->putFile('catalog/x/a.png', Images::png(400, 200));

        $copy = $this->cache()->path('catalog/x/a.png');

        $this->assertSame('cache/catalog/x/a-200x200.jpg', $copy);
        $absolute = Storage::disk('public')->path($copy);
        $info = getimagesize($absolute);
        $this->assertSame([200, 200, IMAGETYPE_JPEG], [$info[0], $info[1], $info[2]]);

        $image = imagecreatefromjpeg($absolute);
        foreach ([[0, 0], [199, 199]] as [$x, $y]) {
            $rgb = imagecolorsforindex($image, imagecolorat($image, $x, $y));
            foreach (['red', 'green', 'blue'] as $channel) {
                $this->assertGreaterThanOrEqual(252, $rgb[$channel], "Pixel {$x},{$y} {$channel}");
            }
        }
        $center = imagecolorsforindex($image, imagecolorat($image, 100, 100));
        $this->assertGreaterThan(150, $center['red']);
        $this->assertLessThan(80, $center['green']);
    }

    public function test_a_source_outside_the_root_gets_its_copy(): void
    {
        config(['media.root' => 'media']);
        $this->putFile('products/old-sku.jpg', Images::jpeg(300, 300));

        $this->assertSame('cache/products/old-sku-200x200.jpg', $this->cache()->path('products/old-sku.jpg'));
        $this->assertTrue(Storage::disk('public')->exists('cache/products/old-sku-200x200.jpg'));
        $this->assertSame('/storage/cache/products/old-sku-200x200.jpg', $this->cache()->url('products/old-sku.jpg'));
    }

    public function test_a_newer_original_makes_the_copy_stale(): void
    {
        $disk = Storage::disk('public');
        $this->putFile('catalog/x/a.png', Images::png(400, 200));
        $copy = $this->cache()->path('catalog/x/a.png');

        $then = time() - 60;
        touch($disk->path($copy), $then);
        touch($disk->path('catalog/x/a.png'), $then);
        $this->assertSame('/storage/cache/catalog/x/a-200x200.jpg', $this->cache()->existing('catalog/x/a.png'));
        $this->assertSame($copy, $this->cache()->path('catalog/x/a.png'));
        clearstatcache();
        $this->assertSame($then, filemtime($disk->path($copy)));

        touch($disk->path('catalog/x/a.png'), $then + 1);
        clearstatcache();
        $this->assertNull($this->cache()->existing('catalog/x/a.png'));

        $this->assertSame($copy, $this->cache()->path('catalog/x/a.png'));
        clearstatcache();
        $this->assertGreaterThan($then + 1, filemtime($disk->path($copy)));
    }

    public function test_a_capped_kind_stays_under_its_cap(): void
    {
        $this->push(1000, 60000);
        $this->putFile('catalog/x/big.jpg', Images::jpeg(1000, 1000, true));
        $this->assertGreaterThan(60000, strlen(Storage::disk('public')->get('catalog/x/big.jpg')));

        $copy = $this->cache()->path('catalog/x/big.jpg', 'push');

        $this->assertSame('cache/catalog/x/big-1000x1000.jpg', $copy);
        $this->assertLessThanOrEqual(60000, Storage::disk('public')->size($copy));
    }

    public function test_over_the_decode_limit_thumb_falls_back_and_a_capped_kind_gives_null(): void
    {
        config(['media.limits.max_decode_pixels' => 10000]);
        $this->push(1000, 60000);
        $this->putFile('catalog/x/a.png', Images::png(200, 100));

        $this->assertNull($this->cache()->path('catalog/x/a.png'));
        $this->assertNull($this->cache()->path('catalog/x/a.png', 'push'));
        $this->assertSame('/storage/catalog/x/a.png', $this->cache()->url('catalog/x/a.png'));
        $this->assertNull($this->cache()->url('catalog/x/a.png', 'push'));
        $this->assertSame(['catalog/x/a.png'], $this->files());
    }

    public function test_under_cap_re_encodes_a_stamped_copy(): void
    {
        $stamped = Images::jpeg(1000, 1000, true);
        $this->assertGreaterThan(60000, strlen($stamped));

        $capped = $this->cache()->underCap($stamped, 60000);

        $this->assertNotNull($capped);
        $this->assertLessThanOrEqual(60000, strlen($capped));
        $this->assertSame(IMAGETYPE_JPEG, getimagesizefromstring($capped)[2]);

        $small = Images::png(10, 10);
        $this->assertSame($small, $this->cache()->underCap($small, 60000));
        $this->assertNull($this->cache()->underCap(str_repeat('x', 100), 50));
    }

    public function test_forget_removes_only_that_stems_copies(): void
    {
        foreach (['a', 'a-b', 'ab'] as $name) {
            $this->putFile("catalog/x/{$name}.png", Images::png(40, 40));
            $this->cache()->path("catalog/x/{$name}.png");
            $this->cache()->path("catalog/x/{$name}.png", 'preview');
        }
        $this->putFile('cache/catalog/x/a-200x200-w1f.jpg', 'stamped');

        $this->cache()->forget('catalog/x/a.png');

        $this->assertSame([
            'cache/catalog/x/a-b-200x200.jpg',
            'cache/catalog/x/a-b-500x500.jpg',
            'cache/catalog/x/ab-200x200.jpg',
            'cache/catalog/x/ab-500x500.jpg',
        ], Storage::disk('public')->files('cache/catalog/x'));
    }

    public function test_forget_on_a_folder_removes_its_whole_cache_folder(): void
    {
        $this->putFile('catalog/x/y/a.png', Images::png(40, 40));
        $this->putFile('catalog/z/a.png', Images::png(40, 40));
        $this->cache()->path('catalog/x/y/a.png');
        $this->cache()->path('catalog/z/a.png');

        $this->cache()->forget('catalog/x');

        $this->assertFalse(Storage::disk('public')->directoryExists('cache/catalog/x'));
        $this->assertTrue(Storage::disk('public')->exists('cache/catalog/z/a-200x200.jpg'));
    }

    public function test_a_link_to_outside_the_disk_gives_null(): void
    {
        if (! function_exists('symlink')) {
            $this->markTestSkipped('Links need symlink().');
        }

        $outside = sys_get_temp_dir().'/media-cache-'.uniqid().'.png';
        file_put_contents($outside, Images::png(40, 40));
        $this->outside[] = $outside;
        Storage::disk('public')->makeDirectory('catalog/x');
        symlink($outside, Storage::disk('public')->path('catalog/x/link.png'));
        $this->outside[] = Storage::disk('public')->path('catalog/x/link.png');

        $this->assertNull($this->cache()->path('catalog/x/link.png'));
        $this->push(1000, 60000);
        $this->assertNull($this->cache()->url('catalog/x/link.png', 'push'));
        $this->assertFalse(Storage::disk('public')->directoryExists('cache'));
    }

    public function test_at_most_twelve_copies_are_made_per_request_and_the_rest_fall_back(): void
    {
        for ($i = 1; $i <= 15; $i++) {
            $this->putFile("catalog/x/p{$i}.png", Images::png(40, 40));
        }

        $urls = array_map(fn (int $i) => $this->cache()->url("catalog/x/p{$i}.png"), range(1, 15));

        $this->assertSame(
            array_map(fn (int $i) => "/storage/cache/catalog/x/p{$i}-200x200.jpg", range(1, 12)),
            array_slice($urls, 0, 12),
        );
        $this->assertSame(
            ['/storage/catalog/x/p13.png', '/storage/catalog/x/p14.png', '/storage/catalog/x/p15.png'],
            array_slice($urls, 12),
        );

        app()->forgetScopedInstances();
        $urls = array_map(fn (int $i) => $this->cache()->url("catalog/x/p{$i}.png"), range(1, 15));
        $this->assertSame(array_map(fn (int $i) => "/storage/cache/catalog/x/p{$i}-200x200.jpg", range(1, 15)), $urls);

        $this->push(300, 60000);
        $pushed = array_map(fn (int $i) => $this->cache()->url("catalog/x/p{$i}.png", 'push'), range(1, 15));
        $this->assertSame(array_map(fn (int $i) => "/storage/cache/catalog/x/p{$i}-300x300.jpg", range(1, 15)), $pushed);
    }

    public function test_a_truncated_picture_gets_no_copy_and_no_temp_file(): void
    {
        $this->push(1000, 60000);
        $this->putFile('catalog/x/cut.png', substr(Images::png(400, 400, [10, 120, 200]), 0, 200));

        $this->assertNull($this->cache()->path('catalog/x/cut.png'));
        $this->assertSame('/storage/catalog/x/cut.png', $this->cache()->url('catalog/x/cut.png'));
        $this->assertNull($this->cache()->url('catalog/x/cut.png', 'push'));
        $this->assertSame(['catalog/x/cut.png'], $this->files());
    }

    public function test_upper_case_extension_source_is_cached_and_forgotten(): void
    {
        $this->putFile('catalog/x/Front.JPG', Images::jpeg(100, 100));
        $this->putFile('catalog/x/side.Jpeg', Images::jpeg(100, 100));

        $this->assertSame('cache/catalog/x/Front-200x200.jpg', $this->cache()->path('catalog/x/Front.JPG'));
        $this->assertSame('cache/catalog/x/side-200x200.jpg', $this->cache()->path('catalog/x/side.Jpeg'));

        $this->cache()->forget('catalog/x/Front.JPG');

        $this->assertSame(['cache/catalog/x/side-200x200.jpg'], Storage::disk('public')->files('cache/catalog/x'));
    }

    public function test_target_keeps_the_mark_suffix(): void
    {
        $this->assertSame('cache/catalog/a/b-1000x1000-w3f.jpg', MediaCache::target('catalog/a/b.png', 1000, '3f'));
        $this->assertSame('cache/top-200x200.jpg', MediaCache::target('top.png', 200));
        $this->assertSame(1, preg_match(MediaCache::copyPattern('b'), 'b-1000x1000-w3f.jpg'));
        $this->assertSame(0, preg_match(MediaCache::copyPattern('b'), 'b-c-1000x1000.jpg'));
    }

    public function test_copies_are_written_only_under_the_cache_dir(): void
    {
        $this->push(400, 60000);
        $this->putFile('catalog/x/a.png', Images::png(400, 200));
        $this->putFile('products/b.webp', Images::webp(120, 80));
        $before = $this->files();

        $this->cache()->path('catalog/x/a.png');
        $this->cache()->path('catalog/x/a.png', 'preview');
        $this->cache()->path('products/b.webp', 'push');

        $added = array_values(array_diff($this->files(), $before));
        $this->assertCount(3, $added);
        foreach ($added as $path) {
            $this->assertStringStartsWith('cache/', $path);
        }
    }

    public function test_a_cached_path_is_returned_as_it_is_and_unsafe_or_missing_sources_give_null(): void
    {
        $this->assertSame('cache/catalog/x/a-200x200.jpg', $this->cache()->path('cache/catalog/x/a-200x200.jpg'));
        $this->assertNull($this->cache()->path('catalog/../x/a.png'));
        $this->assertNull($this->cache()->path('catalog/x/missing.png'));
        $this->putFile('catalog/x/notes.png', 'not a picture');
        $this->assertNull($this->cache()->path('catalog/x/notes.png'));
        $this->assertSame('/storage/catalog/x/missing.png', $this->cache()->url('catalog/x/missing.png'));
        $this->assertNull($this->cache()->url(null));
    }

    public function test_an_unknown_size_is_refused(): void
    {
        $this->expectExceptionObject(new \InvalidArgumentException('Unknown media size [huge].'));

        $this->putFile('catalog/x/a.png', Images::png(40, 40));
        $this->cache()->path('catalog/x/a.png', 'huge');
    }

    public function test_a_side_below_one_is_refused(): void
    {
        config(['media.sizes.thumb' => ['side' => 0]]);
        $this->expectExceptionObject(new \InvalidArgumentException('Media size [thumb] needs a side of at least 1.'));

        $this->putFile('catalog/x/a.png', Images::png(40, 40));
        $this->cache()->url('catalog/x/a.png');
    }

    public function test_a_capped_kind_sharing_a_side_with_an_uncapped_one_stays_under_its_cap(): void
    {
        config(['media.sizes.preview' => ['side' => 1000]]);
        $this->push(1000, 60000);
        $this->putFile('catalog/x/big.jpg', Images::jpeg(1000, 1000, true));
        $disk = Storage::disk('public');

        $this->assertSame('cache/catalog/x/big-1000x1000.jpg', $this->cache()->path('catalog/x/big.jpg', 'preview'));
        $this->assertGreaterThan(60000, $disk->size('cache/catalog/x/big-1000x1000.jpg'));
        $this->assertNull($this->cache()->existing('catalog/x/big.jpg', 'push'));

        $this->assertSame('cache/catalog/x/big-1000x1000.jpg', $this->cache()->path('catalog/x/big.jpg', 'push'));
        $this->assertLessThanOrEqual(60000, $disk->size('cache/catalog/x/big-1000x1000.jpg'));
        $this->assertSame('/storage/cache/catalog/x/big-1000x1000.jpg', $this->cache()->existing('catalog/x/big.jpg', 'push'));
        $this->assertEqualsCanonicalizing(['catalog/x/big.jpg', 'cache/catalog/x/big-1000x1000.jpg'], $this->files());
    }

    public function test_a_copy_over_a_lowered_cap_is_rebuilt_or_gives_null(): void
    {
        $disk = Storage::disk('public');
        $this->putFile('catalog/x/big.jpg', Images::jpeg(1000, 1000, true));
        // An earlier, larger copy that is still newer than its original.
        $this->putFile('cache/catalog/x/big-1000x1000.jpg', Images::jpeg(1000, 1000, true));
        touch($disk->path('catalog/x/big.jpg'), time() - 60);
        $this->assertGreaterThan(60000, $disk->size('cache/catalog/x/big-1000x1000.jpg'));

        $this->push(1000, 60000);
        $this->assertSame('cache/catalog/x/big-1000x1000.jpg', $this->cache()->path('catalog/x/big.jpg', 'push'));
        $this->assertLessThanOrEqual(60000, $disk->size('cache/catalog/x/big-1000x1000.jpg'));

        $this->push(1000, 500);
        $this->assertNull($this->cache()->path('catalog/x/big.jpg', 'push'));
        $this->assertNull($this->cache()->url('catalog/x/big.jpg', 'push'));
        $this->assertNull($this->cache()->existing('catalog/x/big.jpg', 'push'));
        $this->assertEqualsCanonicalizing(['catalog/x/big.jpg', 'cache/catalog/x/big-1000x1000.jpg'], $this->files());
    }

    public function test_a_cover_copy_fills_the_square_with_the_center_of_the_picture(): void
    {
        // A wide picture: red on the left and right quarters, blue in the middle half.
        $image = imagecreatetruecolor(400, 200);
        imagefill($image, 0, 0, imagecolorallocate($image, 200, 30, 30));
        imagefilledrectangle($image, 100, 0, 299, 199, imagecolorallocate($image, 30, 30, 200));
        ob_start();
        imagepng($image);
        $this->putFile('catalog/x/wide.png', (string) ob_get_clean());

        $copy = $this->cache()->path('catalog/x/wide.png', 'thumb', true);

        $this->assertSame('cache/catalog/x/wide-200x200c.jpg', $copy);
        $tile = imagecreatefromjpeg(Storage::disk('public')->path($copy));
        $this->assertSame([200, 200], [imagesx($tile), imagesy($tile)]);
        foreach ([[2, 2], [197, 2], [2, 197], [197, 197], [100, 100]] as [$x, $y]) {
            $rgb = imagecolorsforindex($tile, imagecolorat($tile, $x, $y));
            $this->assertGreaterThan(150, $rgb['blue'], "({$x}, {$y}) is the picture's center, not white or its sides");
            $this->assertLessThan(80, $rgb['red'], "({$x}, {$y}) is the picture's center, not white or its sides");
        }

        // The whole copy keeps its own name beside it, and forgetting the picture takes both.
        $this->assertSame('cache/catalog/x/wide-200x200.jpg', $this->cache()->path('catalog/x/wide.png'));
        $this->assertSame(MediaUrl::for('cache/catalog/x/wide-200x200c.jpg'), $this->cache()->url('catalog/x/wide.png', 'thumb', true));
        $this->cache()->forget('catalog/x/wide.png');
        Storage::disk('public')->assertMissing('cache/catalog/x/wide-200x200c.jpg');
        Storage::disk('public')->assertMissing('cache/catalog/x/wide-200x200.jpg');
    }

    public function test_without_room_to_decode_no_copy_is_made_and_the_original_shows(): void
    {
        $this->putFile('catalog/x/a.png', Images::png(40, 20));
        config(['media.limits.max_decode_memory' => 1]);

        $this->assertNull($this->cache()->path('catalog/x/a.png'));
        $this->assertSame(MediaUrl::for('catalog/x/a.png'), $this->cache()->url('catalog/x/a.png'));
        $this->assertSame(['catalog/x/a.png'], $this->files());
    }

    public function test_copies_stop_once_the_request_has_spent_its_seconds(): void
    {
        $this->putFile('catalog/x/a.png', Images::png(40, 20));
        config(['media.limits.copy_seconds_per_request' => 0]);

        $this->assertSame(MediaUrl::for('catalog/x/a.png'), $this->cache()->url('catalog/x/a.png'));
        $this->assertSame(['catalog/x/a.png'], $this->files());
    }
}

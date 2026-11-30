<?php

namespace Tests\Feature\Media;

use App\Support\Media\MediaPath;
use App\Support\Media\MediaRules;
use InvalidArgumentException;
use Tests\TestCase;

class MediaConfigTest extends TestCase
{
    public function test_media_defaults(): void
    {
        $media = config('media');

        $this->assertSame('public', $media['disk']);
        $this->assertSame('media', $media['root']);
        $this->assertSame('/storage', $media['url']);
        $this->assertSame('cache', $media['cache_dir']);
        $this->assertSame(['thumb' => ['side' => 200], 'preview' => ['side' => 500]], $media['sizes']);
        $this->assertFalse($media['webp_to_jpeg']);
        $this->assertFalse($media['slug_names']);
        $this->assertSame('products', $media['product_folder']);
        $this->assertSame(['products'], $media['fixed_folders']);
        $this->assertSame(36000000, $media['limits']['max_decode_pixels']);
        $this->assertSame(104857600, $media['video']['max_bytes']);
        $this->assertTrue($media['routes']['enabled']);
        $this->assertSame('admin', $media['routes']['prefix']);
        $this->assertSame('admin.shell', $media['layout']);
        MediaPath::assertConfig();
    }

    public function test_a_root_that_is_not_one_folder_name_is_refused(): void
    {
        foreach (['catalog/x', '../x', ''] as $root) {
            config(['media.root' => $root]);
            try {
                MediaPath::assertConfig();
                $this->fail("Root {$root} was accepted.");
            } catch (InvalidArgumentException $e) {
                $this->assertStringStartsWith('media.root must be one folder name: ', $e->getMessage());
            }
        }
    }

    public function test_a_cache_dir_inside_the_root_or_tmp_is_refused(): void
    {
        foreach (['Catalog', 'tmp', 'TMP', 'a/b'] as $cache) {
            config(['media.root' => 'catalog', 'media.cache_dir' => $cache]);
            try {
                MediaPath::assertConfig();
                $this->fail("Cache directory {$cache} was accepted.");
            } catch (InvalidArgumentException $e) {
                $this->assertSame('media.cache_dir must be one folder beside the root, other than tmp', $e->getMessage());
            }
        }
    }

    public function test_a_non_local_disk_is_refused(): void
    {
        config(['filesystems.disks.public.driver' => 's3']);

        $this->expectExceptionObject(new InvalidArgumentException('media.disk must use the local driver'));
        MediaPath::assertConfig();
    }

    public function test_video_max_bytes_is_the_smallest_of_the_config_and_the_two_server_limits(): void
    {
        config(['media.video.max_bytes' => 104857600]);
        $expected = min(
            104857600,
            ...array_filter([
                ini_parse_quantity((string) ini_get('upload_max_filesize')),
                ini_parse_quantity((string) ini_get('post_max_size')),
            ], fn (int $bytes): bool => $bytes > 0),
        );

        $this->assertSame($expected, MediaRules::videoMaxBytes());

        config(['media.video.max_bytes' => 1000]);
        $this->assertSame(1000, MediaRules::videoMaxBytes());
    }

    public function test_the_smallest_video_limit_wins(): void
    {
        $this->assertSame(104857600, MediaRules::smallestVideoLimit(104857600, '200M', '1G'));
        $this->assertSame(64 * 1048576, MediaRules::smallestVideoLimit(104857600, '64M', '1G'));
        $this->assertSame(8 * 1048576, MediaRules::smallestVideoLimit(104857600, '64M', '8M'));
        $this->assertSame(2048, MediaRules::smallestVideoLimit('2048', '64M', '8M'));
        // 0 sets no limit for a server setting; an unreadable one sets none either.
        $this->assertSame(104857600, MediaRules::smallestVideoLimit(104857600, '0', ''));
        // A cap that is not a positive number takes no video at all.
        $this->assertSame(0, MediaRules::smallestVideoLimit('none', '64M', '8M'));
        $this->assertSame(0, MediaRules::smallestVideoLimit(-5, '64M', '8M'));
    }

    public function test_the_upload_rule_allows_the_largest_of_the_two_caps(): void
    {
        config(['media.video.max_bytes' => 1048576]);
        $this->assertContains('max:5120', (new MediaRules)->upload()['file']);

        config(['media.video.max_bytes' => 20 * 1048576]);
        if (MediaRules::videoMaxBytes() <= MediaRules::MAX_BYTES) {
            $this->markTestSkipped('Needs upload_max_filesize and post_max_size above 5M; this host has '.ini_get('upload_max_filesize').' and '.ini_get('post_max_size').'.');
        }
        $this->assertContains('max:'.(int) ceil(MediaRules::videoMaxBytes() / 1024), (new MediaRules)->upload()['file']);
    }
}

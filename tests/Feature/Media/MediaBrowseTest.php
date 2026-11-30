<?php

namespace Tests\Feature\Media;

use App\Support\Media\MediaCache;
use App\Support\Media\MediaLibrary;
use App\Support\Media\MediaReferences;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\Feature\Media\Fixtures\Images;
use Tests\Feature\Media\Fixtures\InteractsWithMedia;
use Tests\Feature\Media\Fixtures\Videos;
use Tests\Feature\Media\Fixtures\Rows;
use Tests\TestCase;

class MediaBrowseTest extends TestCase
{
    use InteractsWithMedia;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpMedia();
    }

    private function library(): MediaLibrary
    {
        return app(MediaLibrary::class);
    }

    /** @return list<string> */
    private function names(array $listing): array
    {
        return array_column($listing['files'], 'name');
    }

    public function test_browse_lists_folders_and_pictures_only(): void
    {
        $png = Images::png(4, 4);
        $this->putFile('catalog/a.png', $png);
        $this->putFile('catalog/b.gif', $png);
        $this->putFile('catalog/manual.pdf', 'pdf');
        $this->putFile('catalog/.hidden.png', $png);
        $this->putFile('catalog/.git/config', 'x');
        $this->putFile('catalog/Brand A/c.png', $png);

        $listing = $this->library()->browse('catalog');

        $this->assertSame(['a.png', 'b.gif'], $this->names($listing));
        $this->assertSame([['path' => 'catalog/Brand A', 'name' => 'Brand A', 'count' => 1]], $listing['folders']);
        $this->assertSame(2, $listing['total']);
    }

    public function test_items_carry_the_picker_fields(): void
    {
        $this->putFile('catalog/a.png', Images::png(8, 6));
        Rows::product(['image' => 'catalog/a.png']);

        $file = $this->library()->browse('catalog')['files'][0];

        $this->assertEqualsCanonicalizing(
            ['path', 'url', 'thumb', 'name', 'folder', 'width', 'height', 'size', 'usedBy', 'type', 'mime', 'durationMs', 'indexed'],
            array_keys($file),
        );
        // No library row here: the file is listed, typed by its content, and not indexed.
        $this->assertSame(['image', 'image/png', null, false], [$file['type'], $file['mime'], $file['durationMs'], $file['indexed']]);
        $this->assertSame('catalog/a.png', $file['path']);
        $this->assertSame('/storage/catalog/a.png', $file['url']);
        $this->assertSame('/storage/cache/catalog/a-200x200.jpg', $file['thumb']);
        $this->assertSame('a.png', $file['name']);
        $this->assertSame('catalog', $file['folder']);
        $this->assertSame(8, $file['width']);
        $this->assertSame(6, $file['height']);
        $this->assertSame(Storage::disk('public')->size('catalog/a.png'), $file['size']);
        $this->assertSame(['total' => 1, 'label' => 'products'], $file['usedBy']);
    }

    public function test_sixty_per_page_and_total(): void
    {
        $png = Images::png(2, 2);
        for ($i = 1; $i <= 61; $i++) {
            $this->putFile(sprintf('catalog/p%02d.png', $i), $png);
        }

        $first = $this->library()->browse('catalog');
        $second = $this->library()->browse('catalog', 2);

        $this->assertCount(60, $first['files']);
        $this->assertSame(61, $first['total']);
        $this->assertSame(['p61.png'], $this->names($second));
    }

    public function test_sort_newest(): void
    {
        $png = Images::png(2, 2);
        foreach (['a.png' => 1000, 'b.png' => 3000, 'c.png' => 2000] as $name => $time) {
            $this->putFile('catalog/'.$name, $png);
            touch(Storage::disk('public')->path('catalog/'.$name), $time);
        }

        $this->assertSame(['b.png', 'c.png', 'a.png'], $this->names($this->library()->browse('catalog', 1, 'newest')));
        $this->assertSame(['a.png', 'b.png', 'c.png'], $this->names($this->library()->browse('catalog', 1, 'bogus')));
    }

    public function test_names_sort_naturally_ignoring_case(): void
    {
        $png = Images::png(2, 2);
        foreach (['img10.png', 'Img2.png', 'img1.png'] as $name) {
            $this->putFile('catalog/'.$name, $png);
        }

        $this->assertSame(['img1.png', 'Img2.png', 'img10.png'], $this->names($this->library()->browse('catalog')));
    }

    public function test_search_finds_across_folders_ignoring_case(): void
    {
        $png = Images::png(2, 2);
        $this->putFile('catalog/Red Shoe.png', $png);
        $this->putFile('catalog/Brand A/deep/red-hat.png', $png);
        $this->putFile('catalog/blue.png', $png);
        $this->putFile('catalog/100%_sure.png', $png);

        $found = $this->library()->browse('catalog/Brand A', 1, 'name', 'RED');

        $this->assertSame(['red-hat.png', 'Red Shoe.png'], $this->names($found));
        $this->assertSame(2, $found['total']);
        $this->assertSame([], $found['folders']);
        $this->assertSame(['100%_sure.png'], $this->names($this->library()->browse('catalog', 1, 'name', '%_')));
    }

    public function test_browse_never_writes(): void
    {
        $this->putFile('catalog/a.png', Images::png(4, 4));
        $before = Storage::disk('public')->allDirectories();

        $listing = $this->library()->browse('catalog');
        $this->library()->tree();

        $this->assertCount(1, $listing['files']);
        $this->assertSame(0, DB::table('media_files')->count());
        $created = array_diff(Storage::disk('public')->allFiles(), ['catalog/a.png']);
        foreach ($created as $file) {
            $this->assertStringStartsWith('cache/', $file);
        }
        $this->assertSame([], array_diff(Storage::disk('public')->allDirectories(), $before, ['cache', 'cache/catalog']));

        try {
            $this->library()->browse('catalog/missing/deep');
            $this->fail('A missing folder must give 404.');
        } catch (NotFoundHttpException) {
            $this->assertFalse(Storage::disk('public')->directoryExists('catalog/missing'));
        }
    }

    public function test_hostile_and_encoded_folders_name_nothing(): void
    {
        foreach (['catalog/../x', 'catalog\\x', 'catalog/%2e%2e', '/etc', 'other'] as $folder) {
            try {
                $this->library()->browse($folder);
                $this->fail("{$folder} was listed.");
            } catch (NotFoundHttpException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame([], Storage::disk('public')->allDirectories());
    }

    public function test_a_fixed_folder_without_a_directory_lists_empty(): void
    {
        $listing = $this->library()->browse('catalog/products');

        $this->assertSame(['folders' => [], 'foldersMore' => false, 'files' => [], 'total' => 0, 'page' => 1, 'lastPage' => 1], $listing);
        $this->assertFalse(Storage::disk('public')->directoryExists('catalog/products'));
    }

    public function test_tree_is_cached_and_cleared_by_a_write(): void
    {
        Cache::forget(MediaLibrary::TREE_KEY);
        $this->putFile('catalog/Brand A/a.png', Images::png(2, 2));

        $tree = $this->library()->tree();
        $this->assertSame(['Brand A', 'products'], array_column($tree[0]['children'], 'name'));
        $this->assertSame('catalog', $tree[0]['path']);
        $this->assertSame(['tree', 'files', 'counts'], array_keys(Cache::get(MediaLibrary::TREE_KEY)));
        $this->assertSame(['catalog/Brand A/a.png'], Cache::get(MediaLibrary::TREE_KEY)['files']);

        Storage::disk('public')->makeDirectory('catalog/Quiet');
        $this->assertSame(['Brand A', 'products'], array_column($this->library()->tree()[0]['children'], 'name'));

        $this->library()->makeFolder('catalog', 'Loud');
        $this->assertSame(['Brand A', 'Loud', 'products', 'Quiet'], array_column($this->library()->tree()[0]['children'], 'name'));
    }

    public function test_a_scan_that_a_write_overtakes_is_not_cached(): void
    {
        Cache::forget(MediaLibrary::TREE_KEY);
        $this->putFile('catalog/Brand A/a.png', Images::png(2, 2));
        // Another request's write lands while this request's scan is running.
        $library = new class(app(MediaReferences::class), app(MediaCache::class)) extends MediaLibrary
        {
            protected function scan(): array
            {
                $listing = parent::scan();
                app(MediaLibrary::class)->makeFolder('catalog', 'Loud');

                return $listing;
            }
        };

        $this->assertSame(['Brand A', 'products'], array_column($library->tree()[0]['children'], 'name'));
        $this->assertNull(Cache::get(MediaLibrary::TREE_KEY), 'The listing from before the write is not cached.');
        $this->assertSame(['Brand A', 'Loud', 'products'], array_column($this->library()->tree()[0]['children'], 'name'));
        $this->assertNotNull(Cache::get(MediaLibrary::TREE_KEY), 'A scan no write overtook is cached.');
    }

    public function test_fixed_folders_appear_in_the_tree_before_they_exist(): void
    {
        $tree = $this->library()->tree();

        $this->assertSame([['path' => 'catalog/products', 'name' => 'products', 'count' => 0, 'fixed' => true, 'children' => []]], $tree[0]['children']);
        $this->assertFalse(Storage::disk('public')->directoryExists('catalog/products'));
    }

    public function test_upper_case_extensions_are_listed(): void
    {
        $this->putFile('catalog/x/Front.JPG', Images::jpeg(4, 4));
        $this->putFile('catalog/x/side.Jpeg', Images::jpeg(4, 4));
        $this->putFile('catalog/x/note.TXT', 'x');

        $listing = $this->library()->browse('catalog/x');

        $this->assertSame(['Front.JPG', 'side.Jpeg'], $this->names($listing));
        $this->assertSame('/storage/cache/catalog/x/Front-200x200.jpg', $listing['files'][0]['thumb']);
        $this->assertSame(['Front.JPG'], $this->names($this->library()->browse('catalog', 1, 'name', 'front')));
    }

    public function test_usage_covers_readable_paths_only(): void
    {
        Rows::product(['image' => 'catalog/a.png']);

        $usage = $this->library()->usage(['catalog/a.png', 'catalog/../x']);

        $this->assertSame(['catalog/a.png'], array_keys($usage));
        $this->assertSame(1, $usage['catalog/a.png']['total']);
    }

    public function test_pending_moves_counts_plan_files(): void
    {
        $this->assertSame(0, $this->library()->pendingMoves());

        Storage::disk('local')->put('media-moves/one.json', '{}');
        Storage::disk('local')->put('media-moves/two.json', '{}');

        $this->assertSame(2, $this->library()->pendingMoves());
    }

    public function test_dimensions_come_from_the_row_and_big_ones_are_null(): void
    {
        $this->putFile('catalog/a.png', Images::png(8, 6));
        $this->putFile('catalog/wide.png', Images::png(6001, 2));
        DB::table('media_files')->insert(['path' => 'catalog/a.png', 'width' => 99, 'height' => 98, 'created_at' => now(), 'updated_at' => now()]);

        $files = $this->library()->browse('catalog')['files'];

        $this->assertSame([99, 98], [$files[0]['width'], $files[0]['height']]);
        $this->assertSame([null, null], [$files[1]['width'], $files[1]['height']]);
    }

    public function test_links_inside_the_root_are_skipped_never_followed(): void
    {
        $outside = sys_get_temp_dir().'/media-outside-'.bin2hex(random_bytes(4));
        mkdir($outside);
        file_put_contents($outside.'/secret.png', Images::png(2, 2));
        $this->putFile('catalog/real.png', Images::png(2, 2));
        $root = Storage::disk('public')->path('catalog');
        symlink($outside, $root.'/linked');
        symlink($outside.'/secret.png', $root.'/secret-link.png');

        try {
            $listing = $this->library()->browse('catalog');
            $found = $this->library()->browse('catalog', 1, 'name', 'secret');
            $tree = $this->library()->tree();
            $this->artisan('media:index')->expectsOutput('Indexed 1 files.')->assertExitCode(0);

            $this->assertSame(['real.png'], $this->names($listing));
            $this->assertSame([], $listing['folders']);
            $this->assertSame([], $found['files']);
            $this->assertSame(['products'], array_column($tree[0]['children'], 'name'));
        } finally {
            @unlink($root.'/linked');
            @unlink($root.'/secret-link.png');
            @unlink($outside.'/secret.png');
            @rmdir($outside);
        }
    }

    public function test_a_video_is_listed_with_its_row_and_no_thumb(): void
    {
        $this->putFile('catalog/a.png', Images::png(4, 4));
        $this->putFile('catalog/clip.mp4', Videos::mp4(2000));
        $this->putFile('catalog/notes.txt', 'text');
        DB::table('media_files')->insert(['path' => 'catalog/clip.mp4', 'width' => null, 'height' => null, 'bytes' => 1, 'mime' => 'video/mp4', 'duration_ms' => 2000, 'created_at' => now(), 'updated_at' => now()]);

        $files = $this->library()->browse('catalog')['files'];

        $this->assertSame(['a.png', 'clip.mp4'], array_column($files, 'name'));
        $this->assertSame(['video', 'video/mp4', 2000, null, null, null], [
            $files[1]['type'], $files[1]['mime'], $files[1]['durationMs'], $files[1]['thumb'], $files[1]['width'], $files[1]['height'],
        ]);
        $this->assertSame('/storage/catalog/clip.mp4', $files[1]['url']);
    }
}

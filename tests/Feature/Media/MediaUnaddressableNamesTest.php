<?php

namespace Tests\Feature\Media;

use App\Support\Media\MediaCache;
use App\Support\Media\MediaLibrary;
use App\Support\Media\MediaReferences;
use App\Models\MediaFile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Media\Fixtures\Images;
use Tests\Feature\Media\Fixtures\InteractsWithMedia;
use Tests\TestCase;

/**
 * Files a person put on the disk by hand, under names the disk layer cannot address,
 * and files that went away after a listing was cached. A reader shows what it can and
 * never fails the whole page.
 */
class MediaUnaddressableNamesTest extends TestCase
{
    use InteractsWithMedia;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpMedia();
        Storage::disk('public')->makeDirectory('catalog/demo');
        $this->putFile('catalog/demo/good.png', Images::png(4, 4));
    }

    private function library(): MediaLibrary
    {
        return app(MediaLibrary::class);
    }

    /** Written with the native call, since the disk refuses to write such a name. */
    private function putRaw(string $path): void
    {
        file_put_contents(Storage::disk('public')->path($path), Images::png(4, 4));
    }

    /** @return list<string> */
    private function names(array $listing): array
    {
        return array_column($listing['files'], 'name');
    }

    /** @return array<string, array{string}> */
    public static function unaddressableNames(): array
    {
        return [
            'zero-width space' => ["a\u{200B}b.png"],
            'right-to-left override' => ["a\u{202E}gnp.png"],
            'byte order mark' => ["\u{FEFF}a.png"],
            'private use' => ["a\u{E000}.png"],
            'literal backslash' => ['a\\b.png'],
        ];
    }

    #[DataProvider('unaddressableNames')]
    public function test_a_folder_with_an_unaddressable_name_still_browses(string $name): void
    {
        $this->putRaw('catalog/demo/'.$name);

        $listing = $this->library()->browse('catalog/demo');
        $this->assertSame(['good.png'], $this->names($listing));
        $this->assertSame(1, $listing['total']);

        $this->assertSame(['good.png'], $this->names($this->library()->browse('catalog/demo', 1, 'newest')));
        $this->assertSame(['catalog/demo/good.png'], $this->library()->pictures());
        $this->assertSame(['good.png'], $this->names($this->library()->browse('catalog', 1, 'name', 'png')));
    }

    #[DataProvider('unaddressableNames')]
    public function test_a_folder_with_an_unaddressable_name_is_left_out_of_the_tree(string $name): void
    {
        $base = str_replace('.png', '', $name);
        Storage::disk('public')->makeDirectory('catalog/ok');
        @mkdir(Storage::disk('public')->path('catalog/'.$base));

        $children = array_column($this->library()->tree()[0]['children'], 'name');

        $this->assertNotContains($base, $children);
        $this->assertContains('ok', $children);
    }

    #[DataProvider('unaddressableNames')]
    public function test_the_index_command_skips_an_unaddressable_name(string $name): void
    {
        $this->putRaw('catalog/demo/'.$name);

        $this->artisan('media:index')->assertSuccessful();

        $this->assertSame(['catalog/demo/good.png'], MediaFile::query()->pluck('path')->all());
    }

    public function test_a_stored_path_with_a_format_character_gets_no_url_and_no_exception(): void
    {
        $this->putRaw("catalog/demo/a\u{200B}b.png");

        $this->assertNull(app(MediaCache::class)->url("catalog/demo/a\u{200B}b.png"));
        $this->assertNull(app(MediaCache::class)->path("catalog/demo/a\u{200B}b.png"));
    }

    public function test_a_search_hit_deleted_by_hand_is_dropped_not_thrown(): void
    {
        $this->putFile('catalog/demo/gone.png', Images::png(4, 4));
        $this->assertSame(['gone.png', 'good.png'], $this->names($this->library()->browse('catalog', 1, 'name', 'g')));

        // Deleted outside the library, so the cached file list still names it.
        unlink(Storage::disk('public')->path('catalog/demo/gone.png'));

        $byName = $this->library()->browse('catalog', 1, 'name', 'g');
        $this->assertSame(['good.png'], $this->names($byName));
        $this->assertSame(1, $byName['total']);

        $newest = $this->library()->browse('catalog', 1, 'newest', 'g');
        $this->assertSame(['good.png'], $this->names($newest));
        $this->assertSame(1, $newest['total']);
    }

    public function test_a_file_gone_between_listing_and_reading_is_dropped(): void
    {
        $library = new class(app(MediaReferences::class), app(MediaCache::class)) extends MediaLibrary
        {
            /** @return list<array<string, mixed>> */
            public function itemsOf(array $paths): array
            {
                return $this->items($paths);
            }
        };

        $items = $library->itemsOf(['catalog/demo/missing.png', 'catalog/demo/good.png']);

        $this->assertSame(['good.png'], array_column($items, 'name'));
    }

    public function test_renaming_a_name_with_a_backslash_is_refused_with_a_message(): void
    {
        $this->putRaw('catalog/demo/a\\b.png');
        // The disk reads the backslash as a slash, so this is the file it would find.
        $this->putFile('catalog/demo/a/b.png', Images::png(4, 4));

        try {
            $this->library()->rename('catalog/demo/a\\b.png', 'c');
            $this->fail('The rename was not refused.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('path', $e->errors());
        }

        $this->assertFileExists(Storage::disk('public')->path('catalog/demo/a\\b.png'));
        $this->assertFileExists(Storage::disk('public')->path('catalog/demo/a/b.png'));
    }
}

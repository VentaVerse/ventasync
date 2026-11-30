<?php

namespace Tests\Unit\Media;

use App\Support\Media\MediaPath;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MediaPathTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['media.root' => 'catalog']);
    }

    /** @return array<string, array{0: ?string}> */
    public static function escapeForms(): array
    {
        $forms = ['../x', 'catalog/../../.env', 'catalog/./x', '.', 'catalog\\..\\x', "catalog/a\0b.jpg",
            "catalog/a\x07b", "catalog/a\nb", "catalog/\xFF", null];

        return array_combine(array_map(fn ($form) => json_encode($form, JSON_INVALID_UTF8_SUBSTITUTE), $forms), array_map(fn ($form) => [$form], $forms));
    }

    #[DataProvider('escapeForms')]
    public function test_escape_forms_are_refused_by_every_strength(?string $path): void
    {
        $this->assertNull(MediaPath::readable($path));
        $this->assertNull(MediaPath::storable($path));
        $this->assertNull(MediaPath::writable($path, false));
    }

    /** @return array<string, array{string}> */
    public static function invisibleCharacters(): array
    {
        return [
            'zero-width space' => ["catalog/a\u{200B}b.png"],
            'zero-width joiner' => ["catalog/a\u{200D}b.png"],
            'right-to-left override' => ["catalog/a\u{202E}gnp.png"],
            'byte order mark' => ["catalog/\u{FEFF}a.png"],
            'soft hyphen' => ["catalog/a\u{00AD}b.png"],
            'private use' => ["catalog/a\u{E000}.png"],
        ];
    }

    /** The disk layer refuses every \p{C} character, so a path holding one could never be read. */
    #[DataProvider('invisibleCharacters')]
    public function test_format_and_private_characters_are_refused_by_every_strength(string $path): void
    {
        Storage::fake('public');

        $this->assertNull(MediaPath::readable($path));
        $this->assertNull(MediaPath::storable($path));
        $this->assertNull(MediaPath::writable($path, false));
        $this->assertNull(MediaPath::movable($path));
    }

    /** Values the catalog already holds must keep passing once the guard matches the disk layer. */
    public function test_previously_valid_paths_still_pass(): void
    {
        foreach (['products/old-sku.jpg', 'catalog/Ñino café.png', 'catalog/Brand A/DEMO-001.JPG', 'products\\old-sku.jpg',
            'catalog//x.jpg', 'catalog/.hidden.png', "catalog/a\u{00A0}b.jpg", 'catalog/😀.png', 'catalog/日本.webp',
            'https://example.com/a.jpg?x=1', 'catalog/%2e%2e/x', 'products/old sku (1).jpg'] as $path) {
            $this->assertSame($path, MediaPath::readable($path), $path);
        }

        foreach (['products/old-sku.jpg', 'catalog/Ñino café.png', 'products\\old-sku.jpg', 'catalog/😀.png',
            "catalog/a\u{00A0}b.jpg", 'catalog//x.jpg', 'catalog/.hidden.png', 'products/old sku (1).jpg'] as $path) {
            $this->assertSame($path, MediaPath::storable($path), $path);
        }
    }

    public function test_movable_refuses_a_backslash(): void
    {
        Storage::fake('public');

        foreach (['catalog\\x.jpg', 'catalog/a\\b.png', 'catalog/demo\\'] as $path) {
            $this->assertNull(MediaPath::movable($path), $path);
        }
        $this->assertSame('catalog/a.png', MediaPath::movable('catalog/a.png'));
    }

    public function test_storable_cases_are_readable_only(): void
    {
        foreach (['/etc/passwd', 'C:\\x', 'catalog/a :b.jpg', 'catalog/ a/b.jpg'] as $path) {
            $this->assertSame($path, MediaPath::readable($path), $path);
            $this->assertNull(MediaPath::storable($path), $path);
            $this->assertNull(MediaPath::writable($path, false), $path);
        }
    }

    public function test_library_only_cases_are_storable_but_not_writable(): void
    {
        $tooLong = 'catalog/'.str_repeat('a', 244).'.jpg';
        $this->assertSame(256, strlen($tooLong));

        foreach (['catalog//x', 'catalog/', 'catalog\\x', 'catalog/.hidden', $tooLong, 'media/x'] as $path) {
            $this->assertSame($path, MediaPath::storable($path), $path);
            $this->assertSame($path, MediaPath::readable($path), $path);
            $this->assertNull(MediaPath::writable($path, false), $path);
        }

        $fits = 'catalog/'.str_repeat('a', 243).'.jpg';
        $this->assertSame(255, strlen($fits));
        $this->assertSame($fits, MediaPath::writable($fits, false));
    }

    public function test_storable_allows_2048_characters_and_refuses_more(): void
    {
        $this->assertNotNull(MediaPath::storable(str_repeat('a', 2048)));
        $this->assertNull(MediaPath::storable(str_repeat('a', 2049)));
    }

    public function test_the_root_itself_is_writable_and_is_root(): void
    {
        $this->assertSame('catalog', MediaPath::writable('catalog', false));
        $this->assertTrue(MediaPath::isRoot('catalog'));
        $this->assertFalse(MediaPath::isRoot('Catalog'));
        $this->assertFalse(MediaPath::isRoot('catalog/x'));
    }

    public function test_encoded_dot_dot_is_a_plain_name(): void
    {
        $path = 'catalog/%2e%2e/x';
        $this->assertSame($path, MediaPath::readable($path));
        $this->assertSame($path, MediaPath::storable($path));
        $this->assertSame($path, MediaPath::writable($path, false));
    }

    public function test_movable_lets_a_colon_name_out_of_the_root(): void
    {
        Storage::fake('public');

        $this->assertSame('catalog/a :b.jpg', MediaPath::movable('catalog/a :b.jpg'));
        foreach (['brand/x.jpg', 'catalog//x', 'catalog/../x', 'catalog/'] as $path) {
            $this->assertNull(MediaPath::movable($path), $path);
        }
    }

    public function test_a_link_inside_the_root_pointing_outside_is_refused_on_disk(): void
    {
        Storage::fake('public');
        $disk = Storage::disk('public');
        $disk->makeDirectory('catalog');
        $target = sys_get_temp_dir().'/media-link-'.bin2hex(random_bytes(4));
        mkdir($target);

        try {
            if (! @symlink($target, $disk->path('catalog/out'))) {
                $this->markTestSkipped('This filesystem cannot make links.');
            }

            $this->assertNull(MediaPath::writable('catalog/out/x.jpg'));
            $this->assertNull(MediaPath::movable('catalog/out'));
            $this->assertSame('catalog/out/x.jpg', MediaPath::writable('catalog/out/x.jpg', false));
            $this->assertTrue(MediaPath::isLink('catalog/out/x.jpg'));
        } finally {
            @unlink($disk->path('catalog/out'));
            @rmdir($target);
        }
    }

    public function test_a_missing_deep_path_is_checked_against_its_deepest_existing_parent(): void
    {
        Storage::fake('public');
        Storage::disk('public')->makeDirectory('catalog/a');

        $this->assertSame('catalog/a/b/c/d.jpg', MediaPath::writable('catalog/a/b/c/d.jpg'));
        $this->assertSame('catalog/x/y.jpg', MediaPath::writable('catalog/x/y.jpg'));
        $this->assertFalse(MediaPath::isLink('catalog/a/b/c/d.jpg'));
    }

    public function test_a_backslash_cannot_walk_through_a_link_pointing_outside(): void
    {
        Storage::fake('public');
        $disk = Storage::disk('public');
        $disk->makeDirectory('catalog');
        $target = sys_get_temp_dir().'/media-link-'.bin2hex(random_bytes(4));
        mkdir($target);

        try {
            if (! @symlink($target, $disk->path('catalog/out'))) {
                $this->markTestSkipped('This filesystem cannot make links.');
            }

            $this->assertNull(MediaPath::movable('catalog/out\\x.jpg'));
            $this->assertNull(MediaPath::writable('catalog/out\\x.jpg', false));
            $this->assertTrue(MediaPath::isLink('catalog/out\\x.jpg'));
            $this->assertTrue(MediaPath::isLink('catalog/out/x.jpg'));
        } finally {
            @unlink($disk->path('catalog/out'));
            @rmdir($target);
        }
    }
}

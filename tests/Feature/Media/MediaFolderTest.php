<?php

namespace Tests\Feature\Media;

use App\Support\Media\MediaLibrary;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Media\Fixtures\InteractsWithMedia;
use Tests\TestCase;

class MediaFolderTest extends TestCase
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

    /** @return array<string, list<string>> */
    private function refusal(string $parent, string $name): array
    {
        try {
            $this->library()->makeFolder($parent, $name);
        } catch (ValidationException $e) {
            return $e->errors();
        }
        $this->fail("Expected {$parent} / {$name} to be refused.");
    }

    public function test_make_folder_trims_and_follows_the_name_rule(): void
    {
        Cache::put(MediaLibrary::TREE_KEY, ['stale']);

        $path = $this->library()->makeFolder('catalog', '  Sale 2026 ');

        $this->assertSame('catalog/Sale 2026', $path);
        $this->assertTrue(Storage::disk('public')->directoryExists('catalog/Sale 2026'));
        $this->assertNull(Cache::get(MediaLibrary::TREE_KEY));

        $errors = $this->refusal('catalog', 'trail.');
        $this->assertSame(['name'], array_keys($errors));
        $this->assertFalse(Storage::disk('public')->directoryExists('catalog/trail.'));

        foreach (['.hidden', '-dash', 'a/b', 'a:b', ''] as $bad) {
            $this->assertSame(['name'], array_keys($this->refusal('catalog', $bad)), $bad);
        }
    }

    public function test_a_missing_or_unsafe_parent_is_refused(): void
    {
        foreach (['catalog/gone', 'outside', 'catalog/../x', 'catalog/'] as $parent) {
            $this->assertSame(['name' => ['That folder no longer exists.']], $this->refusal($parent, 'Fine'), $parent);
        }
        $this->assertSame([], Storage::disk('public')->allDirectories());
    }

    public function test_a_fixed_parent_is_made_with_the_new_folder(): void
    {
        $this->assertSame('catalog/products/Shoes', $this->library()->makeFolder('catalog/products', 'Shoes'));
        $this->assertTrue(Storage::disk('public')->directoryExists('catalog/products/Shoes'));
    }

    public function test_a_case_twin_sibling_is_refused(): void
    {
        Storage::disk('public')->makeDirectory('catalog/holiday');

        $errors = $this->refusal('catalog', 'Holiday');

        $this->assertSame(['name'], array_keys($errors));
        $this->assertSame(['catalog/holiday'], Storage::disk('public')->directories('catalog'));
    }

    public function test_a_fixed_name_at_the_root_is_refused_ignoring_case(): void
    {
        $errors = $this->refusal('catalog', 'Products');

        $this->assertSame(['name'], array_keys($errors));
        $this->assertSame([], Storage::disk('public')->allDirectories());
    }

    public function test_the_fixed_name_is_allowed_deeper(): void
    {
        Storage::disk('public')->makeDirectory('catalog/Brand A');

        $this->assertSame('catalog/Brand A/Products', $this->library()->makeFolder('catalog/Brand A', 'Products'));
    }

    public function test_a_ninth_level_is_refused(): void
    {
        $eighth = 'catalog/'.implode('/', range(1, 8));
        Storage::disk('public')->makeDirectory('catalog/'.implode('/', range(1, 7)));

        $this->assertSame($eighth, $this->library()->makeFolder('catalog/'.implode('/', range(1, 7)), '8'));

        $errors = $this->refusal($eighth, '9');
        $this->assertSame(['name'], array_keys($errors));
        $this->assertFalse(Storage::disk('public')->directoryExists($eighth.'/9'));
    }

    public function test_a_path_over_255_is_refused(): void
    {
        $parent = 'catalog/'.implode('/', array_fill(0, 3, str_repeat('f', 60)));
        Storage::disk('public')->makeDirectory($parent);
        $this->assertSame(190, strlen($parent));

        $this->assertSame($parent.'/'.str_repeat('g', 60), $this->library()->makeFolder($parent, str_repeat('g', 60)));

        $deeper = $parent.'/'.str_repeat('g', 60);
        $errors = $this->refusal($deeper, 'abcd');
        $this->assertSame(['name'], array_keys($errors));
    }
}

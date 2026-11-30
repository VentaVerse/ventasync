<?php

namespace Tests\Feature\Media;

use App\Support\Media\MediaLibrary;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Media\Fixtures\Images;
use Tests\Feature\Media\Fixtures\InteractsWithMedia;
use Tests\Feature\Media\Fixtures\Rows;
use Tests\TestCase;

class ProductFolderTest extends TestCase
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

    private function brand(string $name): mixed
    {
        return Rows::brandNamed($name);
    }

    public function test_fixed_mode_gives_the_fixed_folder(): void
    {
        $this->assertSame('catalog/products', $this->library()->productFolder($this->brand('Brand A')));
        $this->assertSame('catalog/products', $this->library()->productFolder(null));
    }

    public function test_brand_mode_matches_an_existing_folder_ignoring_case(): void
    {
        config(['media.product_folder' => 'brand']);
        Storage::disk('public')->makeDirectory('catalog/BRAND A');
        Storage::disk('public')->makeDirectory('catalog/Demo-Brand');

        $this->assertSame('catalog/BRAND A', $this->library()->productFolder($this->brand('Brand A')));
        $this->assertSame('catalog/Demo-Brand', $this->library()->productFolder($this->brand('Demo Brand')));
    }

    public function test_brand_mode_falls_back_to_the_slug_then_no_brand(): void
    {
        config(['media.product_folder' => 'brand']);

        $this->assertSame('catalog/brand-a', $this->library()->productFolder($this->brand('Brand A')));
        $this->assertSame('catalog/_no_brand_', $this->library()->productFolder($this->brand('###')));
        $this->assertSame('catalog/_no_brand_', $this->library()->productFolder(null));
    }

    public function test_product_folder_never_writes(): void
    {
        config(['media.product_folder' => 'brand']);
        $this->library()->productFolder($this->brand('Brand A'));
        $this->library()->productFolder(null);

        config(['media.product_folder' => 'products']);
        $this->library()->productFolder(null);

        $this->assertSame([], Storage::disk('public')->allDirectories());
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_upload_for_product_makes_the_brand_folder(): void
    {
        config(['media.product_folder' => 'brand']);

        $paths = $this->library()->uploadForProduct([Images::upload('front.png', Images::png(4, 4))], $this->brand('Brand A'));

        $this->assertSame(['catalog/brand-a/front.png'], $paths);
        $this->assertTrue(Storage::disk('public')->fileExists('catalog/brand-a/front.png'));

        config(['media.product_folder' => 'products']);
        $this->assertSame(
            ['catalog/products/side.png'],
            $this->library()->uploadForProduct([Images::upload('side.png', Images::png(4, 4))], null),
        );
    }

    public function test_brand_mode_stores_a_brandless_product_in_the_no_brand_folder(): void
    {
        config(['media.product_folder' => 'brand']);

        $paths = $this->library()->uploadForProduct([Images::upload('front.png', Images::png(4, 4))], null);

        $this->assertSame(['catalog/_no_brand_/front.png'], $paths);
        $this->assertTrue(Storage::disk('public')->fileExists('catalog/_no_brand_/front.png'));
    }

    public function test_the_no_brand_folder_does_not_loosen_the_folder_name_rule(): void
    {
        config(['media.product_folder' => 'brand']);

        foreach (['_x', '_no_brand_'] as $name) {
            try {
                $this->library()->makeFolder('catalog', $name);
                $this->fail("{$name} was made.");
            } catch (ValidationException $e) {
                $this->assertSame(['name'], array_keys($e->errors()), $name);
            }
        }
        $this->assertSame([], Storage::disk('public')->allDirectories());
    }

    public function test_upload_for_product_uses_a_fixed_no_brand_folder(): void
    {
        config(['media.product_folder' => 'brand', 'media.fixed_folders' => ['_no_brand_']]);

        $paths = $this->library()->uploadForProduct([Images::upload('front.png', Images::png(4, 4))], null);

        $this->assertSame(['catalog/_no_brand_/front.png'], $paths);
    }
}

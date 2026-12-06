<?php

namespace Tests\Feature;

use App\Support\Media\MediaLibrary;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Media\Fixtures\Images;
use Tests\Feature\Media\Fixtures\InteractsWithMedia;
use Tests\Feature\Media\Fixtures\MediaUser;
use Tests\TestCase;

class NoBrandFolderTest extends TestCase
{
    use InteractsWithMedia;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $fixed = config('media.fixed_folders');
        $this->setUpMedia();
        config(['media.fixed_folders' => $fixed]);
    }

    private function library(): MediaLibrary
    {
        return app(MediaLibrary::class);
    }

    public function test_no_folder_is_fixed_and_brand_plays_no_part(): void
    {
        $this->assertSame([], config('media.fixed_folders'));
        $this->assertNull(config('media.product_folder'));
        $this->assertFalse(Route::has('products.media_folder'));
        $this->assertSame([], $this->library()->tree()[0]['children']);
    }

    public function test_the_no_brand_folder_is_an_ordinary_folder(): void
    {
        $user = MediaUser::make();
        Storage::disk('public')->makeDirectory('catalog/_no_brand_');
        $this->library()->makeFolder('catalog', 'Shelf', $user);

        $node = collect($this->library()->tree()[0]['children'])->firstWhere('path', 'catalog/_no_brand_');
        $this->assertFalse($node['fixed']);

        $this->assertSame(['catalog/_no_brand_' => 'catalog/Shelf/_no_brand_'], $this->library()->move(['catalog/_no_brand_'], 'catalog/Shelf', $user));
        $this->assertSame(['catalog/Shelf/_no_brand_' => 'catalog/Shelf/Unbranded'], $this->library()->rename('catalog/Shelf/_no_brand_', 'Unbranded', $user));

        $this->library()->delete(['catalog/Shelf/Unbranded'], $user);
        $this->assertFalse(Storage::disk('public')->directoryExists('catalog/Shelf/Unbranded'));
    }

    public function test_uploads_go_to_the_folder_given(): void
    {
        $user = MediaUser::make();
        $this->library()->makeFolder('catalog', 'Spring', $user);

        $paths = $this->library()->upload([Images::upload('front.png', Images::png(4, 4))], 'catalog/Spring', $user);

        $this->assertSame(['catalog/Spring/front.png'], $paths);
        $this->assertFalse(Storage::disk('public')->directoryExists('catalog/_no_brand_'));
    }
}

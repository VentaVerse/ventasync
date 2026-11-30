<?php

namespace Tests\Feature\Media;

use App\Support\Media\Http\MediaController;
use App\Support\Media\Http\MediaLibraryConfig;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Route;
use Tests\Feature\Media\Fixtures\BuildsMediaAccess;
use Tests\Feature\Media\Fixtures\InteractsWithMedia;
use Tests\TestCase;

/**
 * An ability without its endpoint draws no tool: an app that mounts only the library's read
 * endpoints gives an uploader no upload, though `can.upload` still says the ability is held.
 */
class MediaLibraryEndpointsTest extends TestCase
{
    use BuildsMediaAccess;
    use InteractsWithMedia;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpMedia();
        config(['media.routes.enabled' => true]);

        // Only the read endpoints are mounted.
        Route::setRoutes(new RouteCollection);
        Route::prefix('admin/media')->name('media.')->middleware(['web', 'auth'])->group(function (): void {
            Route::get('browse', [MediaController::class, 'browse'])->name('browse');
            Route::get('tree', [MediaController::class, 'tree'])->name('tree');
        });
        Route::getRoutes()->refreshNameLookups();
    }

    public function test_the_upload_ability_without_the_upload_endpoint_gives_no_upload_url(): void
    {
        $this->assertFalse(Route::has('media.upload'));

        $config = MediaLibraryConfig::for($this->userWithKeys(['media.view', 'media.upload', 'media.edit'], 'Rosa Cruz', 'Uploaders'));

        $this->assertTrue($config['can']['upload']);
        $this->assertTrue($config['can']['edit']);
        $this->assertSame(['browse', 'tree'], array_keys((array) $config['urls']));
        $this->assertArrayNotHasKey('upload', (array) $config['urls']);
        $this->assertArrayNotHasKey('folder', (array) $config['urls']);
    }
}

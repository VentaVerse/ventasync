<?php

namespace Tests\Feature\Media;

use App\Support\AdminPermissions;
use App\Support\Media\Http\MediaLibraryConfig;
use App\Support\Media\Import\PinnedFetcher;
use App\Support\Media\Import\UrlImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Media\Fixtures\BuildsMediaAccess;
use Tests\Feature\Media\Fixtures\Images;
use Tests\Feature\Media\Fixtures\InteractsWithMedia;
use Tests\Feature\Media\Fixtures\FakeFetcher;
use Tests\TestCase;

/** "Import from a web address" in the media library's settings, and the import endpoint's answer. */
class MediaLibraryImportConfigTest extends TestCase
{
    use BuildsMediaAccess;
    use InteractsWithMedia;
    use RefreshDatabase;

    private FakeFetcher $fetcher;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpMedia();
        Storage::disk('public')->makeDirectory('catalog/demo');
        config(['media.routes.enabled' => true]);
        Route::getRoutes()->refreshNameLookups();
        $this->fetcher = new FakeFetcher;
        $this->app->instance(PinnedFetcher::class, $this->fetcher);
        $this->app->forgetInstance(UrlImporter::class);
    }

    public function test_the_import_url_is_listed_only_for_an_upload_permission_holder(): void
    {
        $uploader = $this->userWithKeys(['media.view', 'media.upload'], 'Ana Lim', 'Uploaders');
        $viewer = $this->userWithKeys(['media.view', 'media.edit', 'media.delete'], 'Rosa Cruz', 'Editors');

        $this->assertSame(route('media.import'), MediaLibraryConfig::for($uploader)['urls']->import);
        $this->assertObjectNotHasProperty('import', MediaLibraryConfig::for($viewer)['urls']);

        $html = $this->actingAs($uploader)->get('/admin/media')->assertOk()->getContent();
        $this->assertStringContainsString(json_encode(route('media.import'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT), $html);

        $this->assertSame('media.upload', app(AdminPermissions::class)->requirementFor('media.import', 'POST'));
    }

    public function test_the_import_endpoint_answers_200_403_and_422(): void
    {
        $this->actingAs($this->userWithKeys(['media.view'], 'Rosa Cruz', 'Viewers'));
        $this->postJson('/admin/media/import', ['url' => 'https://images.example.com/a.png', 'folder' => 'catalog/demo'])->assertForbidden();

        $this->actingAs($this->userWithKeys(['media.view', 'media.upload'], 'Ana Lim', 'Uploaders'));
        $this->postJson('/admin/media/import', ['url' => 'not an address', 'folder' => 'catalog/demo'])
            ->assertStatus(422)->assertJsonValidationErrors('url');

        $this->fetcher->answers = [['93.184.216.34']];
        $this->fetcher->body = Images::png(7, 4);
        $this->postJson('/admin/media/import', ['url' => 'https://images.example.com/side.png', 'folder' => 'catalog/demo'])
            ->assertOk()
            ->assertJsonPath('path', 'catalog/demo/side.png')
            ->assertJsonPath('files.0.path', 'catalog/demo/side.png')
            ->assertJsonPath('files.0.width', 7)
            ->assertJsonPath('files.0.height', 4);
    }
}

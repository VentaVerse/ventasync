<?php

namespace Tests\Feature\Media;

use App\Support\Media\MediaLibrary;
use App\Support\Media\MediaUnavailable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Media\Fixtures\Images;
use Tests\Feature\Media\Fixtures\InteractsWithMedia;
use Tests\TestCase;

class MediaNotInstalledTest extends TestCase
{
    use InteractsWithMedia;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpMedia();
        Schema::drop('media_files');
        Storage::disk('public')->makeDirectory('catalog/demo');
    }

    public function test_writes_throw_503_before_touching_the_disk(): void
    {
        $library = app(MediaLibrary::class);
        $this->assertFalse($library->installed());

        $writes = [
            'upload' => fn () => $library->upload([Images::upload('a.png', Images::png(4, 4))], 'catalog/products'),
            'store' => fn () => $library->store(Images::png(4, 4), 'a.png', 'catalog/products'),
            'makeFolder' => fn () => $library->makeFolder('catalog/products', 'Shoes'),
        ];

        foreach ($writes as $name => $write) {
            try {
                $write();
                $this->fail("{$name} wrote without the media table.");
            } catch (MediaUnavailable $e) {
                $response = $e->render();
                $this->assertSame(503, $response->getStatusCode(), $name);
                $this->assertSame(['message' => 'The media library is being updated.'], $response->getData(true), $name);
            }
        }

        $this->assertSame(['catalog', 'catalog/demo'], Storage::disk('public')->allDirectories());
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_installed_is_asked_once_per_request(): void
    {
        $this->assertFalse(app(MediaLibrary::class)->installed());
        $this->app->forgetScopedInstances();
        $this->assertFalse(app(MediaLibrary::class)->installed());
    }

    public function test_browse_answers_without_reading_rows(): void
    {
        Storage::disk('public')->put('catalog/demo/a.png', Images::png(8, 6));
        $queries = [];
        DB::listen(function ($query) use (&$queries) {
            $queries[] = $query->sql;
        });

        $listing = app(MediaLibrary::class)->browse('catalog/demo');

        $this->assertSame(8, $listing['files'][0]['width']);
        $this->assertSame(6, $listing['files'][0]['height']);
        $this->assertSame([], array_filter($queries, fn (string $sql): bool => preg_match('/\bfrom\s+[`"]?media_files/i', $sql) === 1));
    }

    public function test_delete_throws_503_and_removes_nothing(): void
    {
        Storage::disk('public')->put('catalog/demo/a.png', Images::png(4, 4));

        try {
            app(MediaLibrary::class)->delete(['catalog/demo/a.png']);
            $this->fail('delete ran without the media table.');
        } catch (MediaUnavailable $e) {
            $this->assertSame(503, $e->render()->getStatusCode());
        }

        $this->assertSame(['catalog/demo/a.png'], Storage::disk('public')->allFiles());
    }
}

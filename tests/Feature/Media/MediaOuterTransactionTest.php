<?php

namespace Tests\Feature\Media;

use App\Support\Media\MediaCache;
use App\Support\Media\MediaLibrary;
use App\Support\Media\MediaMover;
use App\Support\Media\MediaReferences;
use App\Models\MediaFile;
use Closure;
use Database\Factories\MediaFileFactory;
use Illuminate\Database\DatabaseTransactionsManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use LogicException;
use Tests\Feature\Media\Fixtures\Images;
use Tests\Feature\Media\Fixtures\InteractsWithMedia;
use Tests\Feature\Media\Fixtures\Rows;
use Tests\TestCase;

/**
 * The disk cannot roll back with the database, so a delete, move or rename inside the
 * caller's own transaction is refused before anything changes. The test framework's
 * own wrapping transaction is not the caller's and does not count.
 */
class MediaOuterTransactionTest extends TestCase
{
    use InteractsWithMedia;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpMedia();
        Storage::disk('public')->makeDirectory('catalog/demo');
        Storage::disk('public')->makeDirectory('catalog/other');
        $this->putFile('catalog/demo/a.png', Images::png(2, 2));
        MediaFileFactory::new()->create(['path' => 'catalog/demo/a.png']);
        $this->putFile('catalog/demo/b.png', Images::png(2, 2));
        MediaFileFactory::new()->create(['path' => 'catalog/demo/b.png']);
    }

    private function library(): MediaLibrary
    {
        return app(MediaLibrary::class);
    }

    private function assertRefusedInsideTransaction(Closure $write): void
    {
        $product = Rows::product(['image' => 'catalog/demo/a.png']);

        try {
            DB::transaction($write);
            $this->fail('The write ran inside the caller\'s transaction.');
        } catch (LogicException $e) {
            $this->assertStringContainsString('open database transaction', $e->getMessage());
        }

        $disk = Storage::disk('public');
        $this->assertTrue($disk->exists('catalog/demo/a.png'));
        $this->assertTrue($disk->exists('catalog/demo/b.png'));
        $this->assertSame(['catalog/demo/a.png', 'catalog/demo/b.png'], $disk->files('catalog/demo'));
        $this->assertSame([], $disk->files('catalog/other'));
        $this->assertSame(['catalog/demo/a.png', 'catalog/demo/b.png'], MediaFile::query()->orderBy('path')->pluck('path')->all());
        $this->assertSame('catalog/demo/a.png', $product->fresh()->image);
        $this->assertSame([], app(MediaMover::class)->plans());
    }

    public function test_delete_inside_a_transaction_is_refused_and_changes_nothing(): void
    {
        $this->assertRefusedInsideTransaction(fn () => $this->library()->delete(['catalog/demo/b.png']));
    }

    public function test_move_inside_a_transaction_is_refused_and_changes_nothing(): void
    {
        $this->assertRefusedInsideTransaction(fn () => $this->library()->move(['catalog/demo/a.png'], 'catalog/other'));
    }

    public function test_rename_inside_a_transaction_is_refused_and_changes_nothing(): void
    {
        $this->assertRefusedInsideTransaction(fn () => $this->library()->rename('catalog/demo/a.png', 'renamed'));
    }

    public function test_the_same_writes_run_outside_a_transaction(): void
    {
        $this->assertSame(['catalog/demo/a.png' => 'catalog/demo/c.png'], $this->library()->rename('catalog/demo/a.png', 'c'));
        $this->assertSame(['catalog/demo/c.png' => 'catalog/other/c.png'], $this->library()->move(['catalog/demo/c.png'], 'catalog/other'));
        $this->library()->delete(['catalog/demo/b.png']);

        $this->assertSame(['catalog/other/c.png'], MediaFile::query()->pluck('path')->all());
    }

    /** Outside tests, every open transaction is the caller's: none is taken for a wrapper. */
    public function test_an_app_transaction_manager_counts_every_open_transaction(): void
    {
        $manager = new DatabaseTransactionsManager;
        $manager->begin('mysql', 1);
        $manager->begin('mysql', 2);
        $this->app->instance('db.transactions', $manager);

        $library = new class(app(MediaReferences::class), app(MediaCache::class)) extends MediaLibrary
        {
            public function wrapping(string $connection): int
            {
                return $this->wrappingTransactions($connection);
            }
        };

        $this->assertSame(0, $library->wrapping('mysql'));
    }

    /** An outer rollback after these leaves only a file without a row, which shows as unused. */
    public function test_upload_and_store_are_allowed_inside_a_transaction(): void
    {
        DB::transaction(function () {
            $this->library()->upload([UploadedFile::fake()->createWithContent('up.png', Images::png(2, 2))], 'catalog/demo');
            $this->library()->store(Images::png(2, 2), 'given.png', 'catalog/demo');
        });

        $this->assertTrue(Storage::disk('public')->exists('catalog/demo/up.png'));
        $this->assertTrue(Storage::disk('public')->exists('catalog/demo/given.png'));
    }
}

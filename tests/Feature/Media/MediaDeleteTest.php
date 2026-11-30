<?php

namespace Tests\Feature\Media;

use App\Support\Media\Events\MediaDeleted;
use App\Support\Media\MediaCache;
use App\Support\Media\MediaInUse;
use App\Support\Media\MediaLibrary;
use App\Support\Media\MediaPath;
use App\Support\Media\MediaReferences;
use App\Models\MediaFile;
use Database\Factories\MediaFileFactory;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\Feature\Media\Fixtures\Images;
use Tests\Feature\Media\Fixtures\InteractsWithMedia;
use Tests\Feature\Media\Fixtures\MediaUser;
use Tests\Feature\Media\Fixtures\Videos;
use Tests\Feature\Media\Fixtures\Rows;
use Tests\TestCase;

class MediaDeleteTest extends TestCase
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

    private function picture(string $path): void
    {
        $this->putFile($path, Images::png(4, 4));
        MediaFileFactory::new()->create(['path' => $path]);
    }

    private function use(string $path): void
    {
        Rows::variant(['product_id' => Rows::product()->id, 'image' => $path]);
    }

    /** @return array<string, list<string>> */
    private function refusal(array $paths): array
    {
        try {
            $this->library()->delete($paths);
        } catch (ValidationException $e) {
            return $e->errors();
        }
        $this->fail('Expected the delete to be refused.');
    }

    public function test_an_unused_picture_is_deleted_with_its_row_and_copies(): void
    {
        $this->picture('catalog/demo/a.jpg');
        $this->picture('catalog/demo/ab.jpg');
        $copy = MediaCache::target('catalog/demo/a.jpg', 200);
        $other = MediaCache::target('catalog/demo/ab.jpg', 200);
        $this->putFile($copy, 'x');
        $this->putFile($other, 'x');
        Cache::put(MediaLibrary::TREE_KEY, ['stale']);

        $this->library()->delete(['catalog/demo/a.jpg']);

        $disk = Storage::disk('public');
        $this->assertFalse($disk->exists('catalog/demo/a.jpg'));
        $this->assertFalse($disk->exists($copy));
        $this->assertTrue($disk->exists($other));
        $this->assertSame(['catalog/demo/ab.jpg'], MediaFile::query()->pluck('path')->all());
        $this->assertNull(Cache::get(MediaLibrary::TREE_KEY));
    }

    public function test_a_used_picture_is_kept_and_reported(): void
    {
        $this->picture('catalog/a.jpg');
        $this->use('catalog/a.jpg');

        try {
            $this->library()->delete(['catalog/a.jpg']);
            $this->fail('Expected MediaInUse.');
        } catch (MediaInUse $e) {
            $this->assertSame('a.jpg is used by 1 product', $e->getMessage());
            $this->assertSame(['catalog/a.jpg' => ['total' => 1, 'label' => 'products', 'uses' => [['label' => 'products', 'count' => 1]]]], $e->usage);
            $this->assertSame([], $e->deleted);
            $response = $e->render();
            $this->assertSame(422, $response->getStatusCode());
            $this->assertSame('a.jpg is used by 1 product', $response->getData(true)['message']);
        }

        $this->assertTrue(Storage::disk('public')->exists('catalog/a.jpg'));
        $this->assertSame(1, MediaFile::query()->count());
    }

    public function test_unused_pictures_in_the_same_call_are_still_deleted(): void
    {
        $this->picture('catalog/a.jpg');
        $this->picture('catalog/b.jpg');
        $this->use('catalog/a.jpg');
        $seen = [];
        Event::listen(MediaDeleted::class, function (MediaDeleted $event) use (&$seen) {
            $seen[] = $event->paths;
        });

        try {
            $this->library()->delete(['catalog/a.jpg', 'catalog/b.jpg']);
            $this->fail('Expected MediaInUse.');
        } catch (MediaInUse $e) {
            $this->assertSame(['catalog/a.jpg'], array_keys($e->usage));
            $this->assertSame(['catalog/b.jpg'], $e->deleted);
            $this->assertSame(['catalog/b.jpg'], $e->render()->getData(true)['deleted']);
        }

        $this->assertTrue(Storage::disk('public')->exists('catalog/a.jpg'));
        $this->assertFalse(Storage::disk('public')->exists('catalog/b.jpg'));
        $this->assertSame(['catalog/a.jpg'], MediaFile::query()->pluck('path')->all());
        $this->assertSame([['catalog/b.jpg']], $seen);
    }

    public function test_only_an_empty_folder_is_deleted(): void
    {
        $this->putFile('catalog/full/manual.pdf', 'pdf');
        Storage::disk('public')->makeDirectory('catalog/empty');
        $this->putFile(MediaCache::target('catalog/empty/x.jpg', 200), 'x');

        $this->assertSame(['paths.0' => ['full is not empty.']], $this->refusal(['catalog/full']));
        $this->assertTrue(Storage::disk('public')->exists('catalog/full/manual.pdf'));

        $this->library()->delete(['catalog/empty']);

        $this->assertFalse(Storage::disk('public')->directoryExists('catalog/empty'));
        $this->assertFalse(Storage::disk('public')->directoryExists('cache/catalog/empty'));
    }

    public function test_sale_2026_never_touches_salex2026(): void
    {
        $this->picture('catalog/Sale_2026/a.jpg');
        $this->picture('catalog/SaleX2026/a.jpg');

        $this->library()->delete(['catalog/Sale_2026/a.jpg']);

        $this->assertTrue(Storage::disk('public')->exists('catalog/SaleX2026/a.jpg'));
        $this->assertSame(['catalog/SaleX2026/a.jpg'], MediaFile::query()->pluck('path')->all());
    }

    public function test_the_root_and_fixed_folders_are_never_deleted(): void
    {
        Storage::disk('public')->makeDirectory('catalog/products');

        $this->assertSame(['paths.0' => ['catalog cannot be deleted.']], $this->refusal(['catalog']));
        $this->assertSame(['paths.0' => ['products cannot be deleted.']], $this->refusal(['catalog/products']));
        $this->assertTrue(Storage::disk('public')->directoryExists('catalog/products'));
    }

    public function test_a_non_picture_file_is_refused(): void
    {
        $this->picture('catalog/a.jpg');
        $this->putFile('catalog/manual.pdf', 'pdf');

        $errors = $this->refusal(['catalog/a.jpg', 'catalog/manual.pdf', 'catalog/gone.jpg', '../x']);

        $this->assertSame(['paths.1', 'paths.2', 'paths.3'], array_keys($errors));
        $this->assertSame(['manual.pdf is not a JPG, PNG or WebP image.'], $errors['paths.1']);
        $this->assertTrue(Storage::disk('public')->exists('catalog/a.jpg'));
        $this->assertTrue(Storage::disk('public')->exists('catalog/manual.pdf'));
    }

    public function test_a_link_is_never_followed(): void
    {
        if (! function_exists('symlink')) {
            $this->markTestSkipped('symlink is not available.');
        }
        $outside = sys_get_temp_dir().'/media-outside-'.bin2hex(random_bytes(4));
        mkdir($outside);
        file_put_contents($outside.'/secret.png', Images::png(2, 2));
        $this->putFile('catalog/real/a.png', Images::png(2, 2));
        $root = Storage::disk('public')->path('catalog');
        symlink($outside, $root.'/linked');
        symlink($outside.'/secret.png', $root.'/secret-link.png');

        try {
            $errors = $this->refusal(['catalog/secret-link.png', 'catalog/linked/secret.png', 'catalog/linked']);

            $this->assertSame(['paths.0', 'paths.1', 'paths.2'], array_keys($errors));
            $this->assertFileExists($outside.'/secret.png');
            $this->assertTrue(is_link($root.'/secret-link.png'));
            $this->assertTrue(is_link($root.'/linked'));
        } finally {
            @unlink($root.'/secret-link.png');
            @unlink($root.'/linked');
            @unlink($outside.'/secret.png');
            @rmdir($outside);
        }
    }

    public function test_a_file_in_tmp_survives(): void
    {
        $this->picture('catalog/a.jpg');
        Storage::disk('public')->put('tmp/keep.txt', 'keep');
        Storage::disk('public')->put('catalog/tmp/keep.txt', 'keep');

        $this->library()->delete(['catalog/a.jpg']);
        $this->refusal(['tmp/keep.txt']);

        $this->assertTrue(Storage::disk('public')->exists('tmp/keep.txt'));
        $this->assertTrue(Storage::disk('public')->exists('catalog/tmp/keep.txt'));
    }

    public function test_media_deleted_fires_after_commit_with_only_deleted_paths(): void
    {
        $this->picture('catalog/a.jpg');
        $this->picture('catalog/b.jpg');
        Storage::disk('public')->makeDirectory('catalog/empty');
        $user = MediaUser::make();
        $seen = [];
        Event::listen(MediaDeleted::class, function (MediaDeleted $event) use (&$seen) {
            $seen[] = [$event->paths, $event->userId, $event->userName];
        });

        $this->library()->delete(['catalog/a.jpg', 'catalog/empty'], $user);
        $this->assertSame([[['catalog/a.jpg', 'catalog/empty'], $user->id, 'Juan Dela Cruz']], $seen);
        $this->assertInstanceOf(ShouldDispatchAfterCommit::class, new MediaDeleted([], null, null));

        $this->use('catalog/b.jpg');
        try {
            $this->library()->delete(['catalog/b.jpg']);
        } catch (MediaInUse) {
        }
        $this->assertCount(1, $seen);

        $this->refusal(['catalog/gone.jpg']);
        $this->assertCount(1, $seen);
    }

    public function test_duplicate_paths_are_deleted_once(): void
    {
        $this->picture('catalog/a.jpg');
        $seen = [];
        Event::listen(MediaDeleted::class, function (MediaDeleted $event) use (&$seen) {
            $seen[] = $event->paths;
        });

        $this->library()->delete(['catalog/a.jpg', 'catalog/a.jpg']);

        $this->assertSame([['catalog/a.jpg']], $seen);
        $this->assertSame(0, MediaFile::query()->count());
    }

    public function test_a_path_inside_another_named_path_is_refused_before_anything_is_deleted(): void
    {
        $this->picture('catalog/x/a.jpg');
        $this->picture('catalog/b.jpg');

        $errors = $this->refusal(['catalog/b.jpg', 'catalog/x', 'catalog/x/a.jpg']);

        $this->assertSame(['paths.1', 'paths.2'], array_keys($errors));
        $this->assertSame(['x is not empty.'], $errors['paths.1']);
        $this->assertSame(['a.jpg is inside another folder in this delete.'], $errors['paths.2']);
        $this->assertTrue(Storage::disk('public')->exists('catalog/b.jpg'));
        $this->assertTrue(Storage::disk('public')->exists('catalog/x/a.jpg'));
        $this->assertSame(2, MediaFile::query()->count());
    }

    public function test_a_folder_that_gains_a_file_after_the_check_is_kept_with_its_file(): void
    {
        Storage::disk('public')->makeDirectory('catalog/racy');
        $library = new class(app(MediaReferences::class), app(MediaCache::class)) extends MediaLibrary
        {
            protected function removeFolder(string $path): bool
            {
                file_put_contents(MediaPath::disk()->path($path).'/late.png', 'late');

                return parent::removeFolder($path);
            }
        };
        $seen = [];
        Event::listen(MediaDeleted::class, function (MediaDeleted $event) use (&$seen) {
            $seen[] = $event->paths;
        });

        try {
            $library->delete(['catalog/racy']);
            $this->fail('Expected a refusal.');
        } catch (ValidationException $e) {
            $this->assertSame(['paths.0' => ['racy is not empty.']], $e->errors());
        }

        $this->assertTrue(Storage::disk('public')->exists('catalog/racy/late.png'));
        $this->assertSame([], $seen);
    }

    public function test_a_rolled_back_delete_leaves_the_files_and_rows(): void
    {
        $this->picture('catalog/a.jpg');
        $copy = MediaCache::target('catalog/a.jpg', 200);
        $this->putFile($copy, 'x');
        $seen = [];
        Event::listen(MediaDeleted::class, function (MediaDeleted $event) use (&$seen) {
            $seen[] = $event->paths;
        });
        DB::listen(function ($query) {
            if (str_starts_with(strtolower($query->sql), 'delete')) {
                throw new RuntimeException('row delete failed');
            }
        });

        try {
            $this->library()->delete(['catalog/a.jpg']);
            $this->fail('Expected the failure.');
        } catch (RuntimeException $e) {
            $this->assertSame('row delete failed', $e->getMessage());
        }

        $this->assertTrue(Storage::disk('public')->exists('catalog/a.jpg'));
        $this->assertTrue(Storage::disk('public')->exists($copy));
        $this->assertSame(1, MediaFile::query()->count());
        $this->assertSame([], $seen);
    }
}

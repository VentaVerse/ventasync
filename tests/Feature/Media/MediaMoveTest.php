<?php

namespace Tests\Feature\Media;

use App\Support\Media\Contracts\MediaReferenceSource;
use App\Support\Media\Events\MediaMoved;
use App\Support\Media\MediaCache;
use App\Support\Media\MediaLibrary;
use App\Support\Media\MediaMover;
use App\Support\Media\MediaReferences;
use App\Support\Media\MediaRules;
use Database\Factories\MediaFileFactory;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use RuntimeException;
use Tests\Feature\Media\Fixtures\Images;
use Tests\Feature\Media\Fixtures\InteractsWithMedia;
use Tests\Feature\Media\Fixtures\MediaUser;
use Tests\Feature\Media\Fixtures\ThrowingSource;
use Tests\Feature\Media\Fixtures\Rows;
use Tests\TestCase;

class MediaMoveTest extends TestCase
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
        $this->putFile($path, Images::png(2, 2));
        MediaFileFactory::new()->create(['path' => $path]);
    }

    /** @return array<string, list<string>> */
    private function refusal(array $paths, string $folder): array
    {
        try {
            $this->library()->move($paths, $folder);
        } catch (ValidationException $e) {
            return $e->errors();
        }
        $this->fail('Expected the move to be refused.');
    }

    /** @return list<string> */
    private function refusalOfRename(string $path, string $name): array
    {
        try {
            $this->library()->rename($path, $name);
        } catch (ValidationException $e) {
            return $e->errors()['name'] ?? $e->errors()['path'];
        }
        $this->fail('Expected the rename to be refused.');
    }

    /** Every file on the public disk, so a refusal can be shown to have moved nothing. */
    private function files(): array
    {
        $files = Storage::disk('public')->allFiles();
        sort($files);

        return $files;
    }

    /** @return array<string, int> the five core columns, each holding the path once */
    private function useEverywhere(string $path): array
    {
        $product = Rows::product(['image' => $path]);
        $gallery = DB::table('product_images')->insertGetId(['product_id' => $product->id, 'path' => $path, 'sort_order' => 0]);
        $variation = Rows::variant(['product_id' => $product->id, 'image' => $path]);
        $category = Rows::category(['image' => $path]);
        $brand = Rows::brand(['image' => $path]);

        return [
            'products' => $product->id,
            'product_images' => $gallery,
            'product_variants' => $variation->id,
            'categories' => $category->id,
            'brands' => $brand->id,
        ];
    }

    /** @param array<string, int> $ids */
    private function assertEverywhere(string $expected, array $ids): void
    {
        foreach ($ids as $table => $id) {
            $column = $table === 'product_images' ? 'path' : 'image';
            $this->assertSame($expected, DB::table($table)->where('id', $id)->value($column), $table);
        }
    }

    public function test_moving_a_wildcard_folder_repoints_every_source_and_only_exact_prefixes(): void
    {
        Storage::disk('public')->makeDirectory('catalog/archive');
        $this->picture('catalog/50%_off/a.jpg');
        $this->picture('catalog/50X_off/a.jpg');
        $this->picture('catalog/Sale_2026/a.jpg');
        $this->picture('catalog/SaleX2026/a.jpg');
        $hit = $this->useEverywhere('catalog/50%_off/a.jpg');
        $decoy = $this->useEverywhere('catalog/50X_off/a.jpg');
        $sale = $this->useEverywhere('catalog/Sale_2026/a.jpg');
        $saleDecoy = $this->useEverywhere('catalog/SaleX2026/a.jpg');

        $moves = $this->library()->move(['catalog/50%_off', 'catalog/Sale_2026'], 'catalog/archive');

        $this->assertSame([
            'catalog/50%_off' => 'catalog/archive/50%_off',
            'catalog/Sale_2026' => 'catalog/archive/Sale_2026',
        ], $moves);
        $this->assertEverywhere('catalog/archive/50%_off/a.jpg', $hit);
        $this->assertEverywhere('catalog/archive/Sale_2026/a.jpg', $sale);
        $this->assertEverywhere('catalog/50X_off/a.jpg', $decoy);
        $this->assertEverywhere('catalog/SaleX2026/a.jpg', $saleDecoy);

        $rows = DB::table('media_files')->orderBy('path')->pluck('path')->all();
        $this->assertSame([
            'catalog/50X_off/a.jpg',
            'catalog/SaleX2026/a.jpg',
            'catalog/archive/50%_off/a.jpg',
            'catalog/archive/Sale_2026/a.jpg',
        ], $rows);
        $disk = Storage::disk('public');
        $this->assertTrue($disk->exists('catalog/archive/50%_off/a.jpg'));
        $this->assertTrue($disk->exists('catalog/50X_off/a.jpg'));
        $this->assertFalse($disk->exists('catalog/50%_off'));
        $this->assertSame([], app(MediaMover::class)->plans());
    }

    public function test_two_hundred_paths_repoint_with_one_call_per_source(): void
    {
        Storage::disk('public')->makeDirectory('catalog/target');
        $paths = [];
        for ($i = 1; $i <= MediaRules::MAX_MOVE; $i++) {
            $paths[] = $path = sprintf('catalog/source/p%03d.png', $i);
            $this->putFile($path, Images::png(1, 1));
        }
        $product = Rows::product(['image' => 'catalog/source/p001.png']);
        $spy = new class implements MediaReferenceSource
        {
            public array $calls = [];

            public function label(): string
            {
                return 'spies';
            }

            public function countsAsUse(): bool
            {
                return false;
            }

            public function owners(array $paths): array
            {
                return [];
            }

            public function repointMany(array $moves): int
            {
                $this->calls[] = $moves;

                return 0;
            }
        };
        app(MediaReferences::class)->register($spy);

        $selects = ['products' => 0, 'product_images' => 0, 'product_variants' => 0, 'categories' => 0, 'brands' => 0];
        DB::listen(function (QueryExecuted $query) use (&$selects) {
            foreach (array_keys($selects) as $table) {
                if (preg_match('/^select .* from [`"]'.$table.'[`"]/i', $query->sql) === 1) {
                    $selects[$table]++;
                }
            }
        });

        $moves = $this->library()->move($paths, 'catalog/target');

        $this->assertCount(MediaRules::MAX_MOVE, $moves);
        $limit = (int) ceil(MediaRules::MAX_MOVE / 100);
        foreach ($selects as $table => $count) {
            $this->assertGreaterThan(0, $count, $table);
            $this->assertLessThanOrEqual($limit, $count, $table);
        }
        $this->assertCount(1, $spy->calls);
        $this->assertSame($moves, $spy->calls[0]);
        $this->assertSame('catalog/target/p001.png', DB::table('products')->where('id', $product->id)->value('image'));
        $this->assertCount(MediaRules::MAX_MOVE, Storage::disk('public')->files('catalog/target'));
    }

    public function test_a_201st_path_is_refused(): void
    {
        Storage::disk('public')->makeDirectory('catalog/target');
        $paths = [];
        for ($i = 1; $i <= MediaRules::MAX_MOVE + 1; $i++) {
            $paths[] = $path = "catalog/source/p{$i}.png";
            $this->putFile($path, Images::png(1, 1));
        }
        $before = $this->files();

        $errors = $this->refusal($paths, 'catalog/target');

        $this->assertSame(['Move at most 200 pictures or folders at a time.'], $errors['paths']);
        $this->assertSame($before, $this->files());
    }

    public function test_a_throw_part_way_moves_files_back_and_repoints_nothing(): void
    {
        Storage::disk('public')->makeDirectory('catalog/target');
        $this->picture('catalog/demo/a.jpg');
        $this->picture('catalog/demo/b.jpg');
        $a = $this->useEverywhere('catalog/demo/a.jpg');
        app(MediaReferences::class)->register(new ThrowingSource);
        Event::fake([MediaMoved::class]);

        try {
            $this->library()->move(['catalog/demo/a.jpg', 'catalog/demo/b.jpg'], 'catalog/target');
            $this->fail('Expected the move to throw.');
        } catch (RuntimeException $e) {
            $this->assertSame('repoint failed', $e->getMessage());
        }

        $disk = Storage::disk('public');
        $this->assertTrue($disk->exists('catalog/demo/a.jpg'));
        $this->assertTrue($disk->exists('catalog/demo/b.jpg'));
        $this->assertSame([], $disk->files('catalog/target'));
        $this->assertEverywhere('catalog/demo/a.jpg', $a);
        $this->assertSame(['catalog/demo/a.jpg', 'catalog/demo/b.jpg'], DB::table('media_files')->orderBy('path')->pluck('path')->all());
        $this->assertSame([], app(MediaMover::class)->plans());
        Event::assertNotDispatched(MediaMoved::class);
    }

    public function test_a_throw_after_the_index_is_repointed_rolls_back_every_source_and_row(): void
    {
        Storage::disk('public')->makeDirectory('catalog/target');
        $this->picture('catalog/demo/a.jpg');
        $a = $this->useEverywhere('catalog/demo/a.jpg');
        $thrown = false;
        DB::listen(function (QueryExecuted $query) use (&$thrown) {
            if (! $thrown && preg_match('/^update [`"]media_files[`"]/i', $query->sql) === 1) {
                $thrown = true;
                throw new RuntimeException('index update failed');
            }
        });

        try {
            $this->library()->move(['catalog/demo/a.jpg'], 'catalog/target');
            $this->fail('Expected the move to throw.');
        } catch (RuntimeException $e) {
            $this->assertSame('index update failed', $e->getMessage());
        }

        $this->assertTrue(Storage::disk('public')->exists('catalog/demo/a.jpg'));
        $this->assertFalse(Storage::disk('public')->exists('catalog/target/a.jpg'));
        $this->assertEverywhere('catalog/demo/a.jpg', $a);
        $this->assertSame(['catalog/demo/a.jpg'], DB::table('media_files')->pluck('path')->all());
        $this->assertSame([], app(MediaMover::class)->plans());
    }

    public function test_a_failed_move_back_keeps_the_plan_for_the_recover_command(): void
    {
        Storage::disk('public')->makeDirectory('catalog/target');
        $this->picture('catalog/demo/a.jpg');
        app(MediaReferences::class)->register(new ThrowingSource);
        // Something takes the old name before the move back, so the file cannot return.
        DB::listen(function (QueryExecuted $query) {
            if (! Storage::disk('public')->exists('catalog/demo/a.jpg')) {
                Storage::disk('public')->put('catalog/demo/a.jpg/x', 'x');
            }
        });

        try {
            $this->library()->move(['catalog/demo/a.jpg'], 'catalog/target');
            $this->fail('Expected the move to throw.');
        } catch (RuntimeException) {
        }

        $this->assertTrue(Storage::disk('public')->exists('catalog/target/a.jpg'));
        $this->assertCount(1, app(MediaMover::class)->plans());
    }

    public function test_media_moved_fires_once_after_commit_with_the_whole_map(): void
    {
        Storage::disk('public')->makeDirectory('catalog/target');
        Storage::disk('public')->makeDirectory('catalog/demo/inner');
        $this->picture('catalog/demo/a.jpg');
        $user = MediaUser::make('Maria Santos');
        Event::fake([MediaMoved::class]);

        $this->library()->move(['catalog/demo/a.jpg', 'catalog/demo/inner'], 'catalog/target', $user);

        $this->assertContains(ShouldDispatchAfterCommit::class, class_implements(MediaMoved::class));
        Event::assertDispatchedTimes(MediaMoved::class, 1);
        Event::assertDispatched(MediaMoved::class, fn (MediaMoved $event): bool => $event->moves === [
            'catalog/demo/a.jpg' => 'catalog/target/a.jpg',
            'catalog/demo/inner' => 'catalog/target/inner',
        ] && $event->userId === $user->id && $event->userName === 'Maria Santos');
    }

    public function test_a_taken_name_in_the_target_is_refused_ignoring_case(): void
    {
        $this->picture('catalog/demo/Photo.jpg');
        $this->picture('catalog/target/photo.png');
        Storage::disk('public')->makeDirectory('catalog/demo/Brand A');
        Storage::disk('public')->makeDirectory('catalog/target/brand a');
        $this->picture('catalog/other/photo.jpg');
        $before = $this->files();

        $errors = $this->refusal(['catalog/demo/Photo.jpg', 'catalog/demo/Brand A'], 'catalog/target');

        $this->assertSame(['Photo.jpg already exists in that folder.'], $errors['paths.0']);
        $this->assertSame(['Brand A already exists in that folder.'], $errors['paths.1']);

        // Two pictures in one call that would land on the same stem are refused too.
        $errors = $this->refusal(['catalog/demo/Photo.jpg', 'catalog/other/photo.jpg'], 'catalog/demo/Brand A');
        $this->assertSame(['photo.jpg already exists in that folder.'], $errors['paths.1']);
        $this->assertSame($before, $this->files());
    }

    public function test_a_move_past_path_max_or_depth_is_refused_before_anything_moves(): void
    {
        $deep = 'catalog/'.implode('/', array_fill(0, MediaRules::FOLDER_DEPTH_MAX, 'd'));
        Storage::disk('public')->makeDirectory($deep);
        Storage::disk('public')->makeDirectory('catalog/x/y');
        $this->picture('catalog/x/y/a.jpg');

        $errors = $this->refusal(['catalog/x'], 'catalog/d/d/d/d/d/d/d');
        $this->assertSame(['Folders go at most 8 levels deep.'], $errors['paths.0']);

        // The moved folder fits, but a picture inside it would overflow.
        $long = 'catalog/'.str_repeat('L', 60).'/'.str_repeat('M', 60).'/'.str_repeat('N', 60);
        Storage::disk('public')->makeDirectory($long);
        $name = str_repeat('p', 80).'.jpg';
        $this->picture('catalog/x/'.$name);
        $before = $this->files();

        $errors = $this->refusal(['catalog/x/y', 'catalog/x/'.$name], $long);
        $this->assertSame([$name.' would make a path longer than 255 characters.'], $errors['paths.1']);
        $this->assertArrayNotHasKey('paths.0', $errors);

        $short = 'catalog/'.str_repeat('L', 60).'/'.str_repeat('M', 60).'/'.str_repeat('Q', 50);
        Storage::disk('public')->makeDirectory($short);
        $before = $this->files();

        $errors = $this->refusal(['catalog/x'], $short);
        $this->assertSame(['x would make a path longer than 255 characters.'], $errors['paths.0']);
        $this->assertSame($before, $this->files());
        $this->assertTrue(Storage::disk('public')->exists('catalog/x/y/a.jpg'));
        $this->assertSame([], app(MediaMover::class)->plans());
    }

    public function test_cached_copies_of_moved_pictures_are_removed(): void
    {
        Storage::disk('public')->makeDirectory('catalog/target');
        $this->picture('catalog/demo/a.jpg');
        $this->picture('catalog/demo/ab.jpg');
        $this->picture('catalog/folder/c.jpg');
        $copy = MediaCache::target('catalog/demo/a.jpg', 200);
        $kept = MediaCache::target('catalog/demo/ab.jpg', 200);
        $inside = MediaCache::target('catalog/folder/c.jpg', 200);
        foreach ([$copy, $kept, $inside] as $path) {
            $this->putFile($path, 'x');
        }

        $this->library()->move(['catalog/demo/a.jpg', 'catalog/folder'], 'catalog/target');

        $disk = Storage::disk('public');
        $this->assertFalse($disk->exists($copy));
        $this->assertFalse($disk->exists($inside));
        $this->assertTrue($disk->exists($kept));
    }

    public function test_overlapping_paths_in_one_call_are_refused_before_anything_moves(): void
    {
        Storage::disk('public')->makeDirectory('catalog/target');
        Storage::disk('public')->makeDirectory('catalog/demo/child');
        $this->picture('catalog/demo/a.jpg');
        $before = $this->files();

        $errors = $this->refusal(['catalog/demo', 'catalog/demo/a.jpg', 'catalog/demo'], 'catalog/target');
        $this->assertSame(['a.jpg is inside another folder in this move.'], $errors['paths.1']);
        $this->assertCount(1, $errors);

        $errors = $this->refusal(['catalog/demo'], 'catalog/demo');
        $this->assertSame(['demo cannot be moved into itself.'], $errors['paths.0']);

        $errors = $this->refusal(['catalog/demo'], 'catalog/demo/child');
        $this->assertSame(['demo cannot be moved into itself.'], $errors['paths.0']);

        $this->assertSame($before, $this->files());
        $this->assertSame([], app(MediaMover::class)->plans());

        // The same path twice folds into one move.
        Event::fake([MediaMoved::class]);
        $moves = $this->library()->move(['catalog/demo/a.jpg', 'catalog/demo/a.jpg'], 'catalog/target');
        $this->assertSame(['catalog/demo/a.jpg' => 'catalog/target/a.jpg'], $moves);
        $this->assertTrue(Storage::disk('public')->exists('catalog/target/a.jpg'));
    }

    public function test_the_root_a_fixed_folder_or_a_path_outside_the_root_cannot_be_moved(): void
    {
        Storage::disk('public')->makeDirectory('catalog/target');
        Storage::disk('public')->makeDirectory('catalog/products');
        $this->putFile('brand/logo.png', Images::png(1, 1));
        $before = $this->files();

        $errors = $this->refusal(['catalog', 'catalog/products', 'brand/logo.png', 'catalog/../brand/logo.png'], 'catalog/target');

        $this->assertSame(['catalog cannot be moved.'], $errors['paths.0']);
        $this->assertSame(['products cannot be moved.'], $errors['paths.1']);
        $this->assertSame(['logo.png cannot be moved.'], $errors['paths.2']);
        $this->assertSame(['logo.png cannot be moved.'], $errors['paths.3']);
        $this->assertSame($before, $this->files());
    }

    public function test_a_missing_or_outside_target_is_refused(): void
    {
        $this->picture('catalog/demo/a.jpg');

        $this->assertSame([MediaLibrary::FOLDER_GONE], $this->refusal(['catalog/demo/a.jpg'], 'catalog/nowhere')['to']);
        $this->assertSame([MediaLibrary::FOLDER_GONE], $this->refusal(['catalog/demo/a.jpg'], 'brand')['to']);
        $this->assertTrue(Storage::disk('public')->exists('catalog/demo/a.jpg'));
    }

    public function test_moving_into_the_root_is_allowed_but_a_plan_onto_the_root_is_refused(): void
    {
        $this->picture('catalog/demo/a.jpg');

        $this->assertSame(['catalog/demo/a.jpg' => 'catalog/a.jpg'], $this->library()->move(['catalog/demo/a.jpg'], 'catalog'));

        $mover = new class(app(MediaReferences::class), app(MediaCache::class)) extends MediaMover
        {
            public function applyPlan(array $plan): array
            {
                return $this->apply($plan, null);
            }
        };
        Storage::disk('public')->makeDirectory('catalog/demo/inner');

        $this->expectException(InvalidArgumentException::class);
        try {
            $mover->applyPlan(['catalog/demo/inner' => 'catalog']);
        } finally {
            $this->assertTrue(Storage::disk('public')->directoryExists('catalog/demo/inner'));
            $this->assertSame([], app(MediaMover::class)->plans());
        }
    }

    public function test_a_folder_cannot_take_a_fixed_folders_name(): void
    {
        Storage::disk('public')->makeDirectory('catalog/demo/Products');
        Storage::disk('public')->makeDirectory('catalog/demo/products');
        $before = $this->files();

        $this->assertSame(['Products is the name of a fixed folder.'], $this->refusal(['catalog/demo/Products'], 'catalog')['paths.0']);
        $this->assertSame(['Products is the name of a fixed folder.'], $this->refusalOfRename('catalog/demo', 'Products'));

        $mover = new class(app(MediaReferences::class), app(MediaCache::class)) extends MediaMover
        {
            public function applyPlan(array $plan): array
            {
                return $this->apply($plan, null);
            }
        };
        try {
            $mover->applyPlan(['catalog/demo/products' => 'catalog/products']);
            $this->fail('Expected the plan to be refused.');
        } catch (InvalidArgumentException) {
        }

        $this->assertSame($before, $this->files());
        $this->assertTrue(Storage::disk('public')->directoryExists('catalog/demo/products'));
        $this->assertFalse(Storage::disk('public')->directoryExists('catalog/products'));
    }

    public function test_a_file_appearing_at_the_target_after_the_check_is_not_overwritten(): void
    {
        Storage::disk('public')->makeDirectory('catalog/target');
        $this->picture('catalog/demo/a.jpg');
        $product = Rows::product(['image' => 'catalog/demo/a.jpg'])->id;
        $mover = new class(app(MediaReferences::class), app(MediaCache::class)) extends MediaMover
        {
            protected function place(string $source, string $target): bool
            {
                file_put_contents($target, 'someone else');

                return parent::place($source, $target);
            }
        };

        try {
            $mover->move(['catalog/demo/a.jpg'], 'catalog/target');
            $this->fail('Expected the move to fail.');
        } catch (RuntimeException) {
        }

        $disk = Storage::disk('public');
        $this->assertSame('someone else', $disk->get('catalog/target/a.jpg'));
        $this->assertSame(Images::png(2, 2), $disk->get('catalog/demo/a.jpg'));
        $this->assertSame('catalog/demo/a.jpg', DB::table('products')->where('id', $product)->value('image'));
        $this->assertSame(['catalog/demo/a.jpg'], DB::table('media_files')->pluck('path')->all());
        $this->assertSame([], app(MediaMover::class)->plans());
    }

    public function test_a_move_holds_the_library_lock_until_its_plan_is_gone(): void
    {
        Storage::disk('public')->makeDirectory('catalog/target');
        $this->picture('catalog/demo/a.jpg');
        $held = null;
        DB::listen(function (QueryExecuted $query) use (&$held) {
            if ($held === null && preg_match('/^update [`"]media_files[`"]/i', $query->sql) === 1) {
                $handle = fopen(Storage::disk('local')->path(MediaMover::LOCK_FILE), 'c');
                $held = ! flock($handle, LOCK_EX | LOCK_NB);
                fclose($handle);
            }
        });

        $this->library()->move(['catalog/demo/a.jpg'], 'catalog/target');

        $this->assertTrue($held);
        $handle = fopen(Storage::disk('local')->path(MediaMover::LOCK_FILE), 'c');
        $this->assertTrue(flock($handle, LOCK_EX | LOCK_NB));
        fclose($handle);
    }

    public function test_a_source_or_target_through_a_link_is_refused(): void
    {
        $outside = sys_get_temp_dir().'/media-move-'.uniqid();
        mkdir($outside);
        file_put_contents($outside.'/a.png', Images::png(1, 1));
        $disk = Storage::disk('public');
        $disk->makeDirectory('catalog/target');
        $this->picture('catalog/demo/b.jpg');
        symlink($outside, $disk->path('catalog/linked'));

        try {
            $this->assertSame(['a.png cannot be moved.'], $this->refusal(['catalog/linked/a.png'], 'catalog/target')['paths.0']);
            $this->assertSame(['linked cannot be moved.'], $this->refusal(['catalog/linked'], 'catalog/target')['paths.0']);
            $this->assertSame([MediaLibrary::FOLDER_GONE], $this->refusal(['catalog/demo/b.jpg'], 'catalog/linked')['to']);
            $this->assertTrue(file_exists($outside.'/a.png'));
            $this->assertFalse(file_exists($outside.'/b.jpg'));
            $this->assertTrue($disk->exists('catalog/demo/b.jpg'));
        } finally {
            unlink($disk->path('catalog/linked'));
            @unlink($outside.'/a.png');
            rmdir($outside);
        }
    }
}

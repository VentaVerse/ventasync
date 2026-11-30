<?php

namespace Tests\Feature\Media;

use App\Support\Media\Events\MediaMoved;
use App\Support\Media\MediaLibrary;
use App\Support\Media\MediaMover;
use Database\Factories\MediaFileFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Media\Fixtures\Images;
use Tests\Feature\Media\Fixtures\InteractsWithMedia;
use Tests\Feature\Media\Fixtures\Rows;
use Tests\TestCase;

class MediaRecoverTest extends TestCase
{
    use InteractsWithMedia;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpMedia();
    }

    private function picture(string $path): void
    {
        $this->putFile($path, Images::png(2, 2));
        MediaFileFactory::new()->create(['path' => $path]);
    }

    /** @param array<string, string> $moves */
    private function plan(string $name, array $moves): string
    {
        $file = MediaMover::PLAN_DIR.'/'.$name.'.json';
        Storage::disk('local')->put($file, json_encode(['moves' => $moves], JSON_UNESCAPED_SLASHES));

        return $file;
    }

    public function test_a_plan_left_after_the_commit_is_reversed(): void
    {
        Storage::disk('public')->makeDirectory('catalog/target');
        $this->picture('catalog/demo/a.jpg');
        $this->picture('catalog/folder/b.jpg');
        $a = Rows::product(['image' => 'catalog/demo/a.jpg'])->id;
        $b = Rows::product(['image' => 'catalog/folder/b.jpg'])->id;
        $moves = app(MediaLibrary::class)->move(['catalog/demo/a.jpg', 'catalog/folder'], 'catalog/target');
        $file = $this->plan('left-after-commit', $moves);
        Event::fake([MediaMoved::class]);

        $this->artisan('media:recover')
            ->expectsOutput("Reversed 2 moves from {$file}.")
            ->assertExitCode(0);

        $disk = Storage::disk('public');
        $this->assertTrue($disk->exists('catalog/demo/a.jpg'));
        $this->assertTrue($disk->exists('catalog/folder/b.jpg'));
        $this->assertSame([], $disk->allFiles('catalog/target'));
        $this->assertSame('catalog/demo/a.jpg', DB::table('products')->where('id', $a)->value('image'));
        $this->assertSame('catalog/folder/b.jpg', DB::table('products')->where('id', $b)->value('image'));
        $this->assertSame(['catalog/demo/a.jpg', 'catalog/folder/b.jpg'], DB::table('media_files')->orderBy('path')->pluck('path')->all());
        $this->assertSame([], app(MediaMover::class)->plans());
        Event::assertDispatched(MediaMoved::class, fn (MediaMoved $event): bool => $event->moves === [
            'catalog/target/a.jpg' => 'catalog/demo/a.jpg',
            'catalog/target/folder' => 'catalog/folder',
        ] && $event->userId === null && $event->userName === null);
    }

    public function test_a_plan_left_before_the_commit_is_reversed(): void
    {
        $this->picture('catalog/demo/a.jpg');
        $other = 'catalog/target/b.jpg';
        $this->picture($other);
        $a = Rows::product(['image' => 'catalog/demo/a.jpg'])->id;
        $b = Rows::product(['image' => $other])->id;
        // The disk rename happened, the transaction never did.
        Storage::disk('public')->move('catalog/demo/a.jpg', 'catalog/target/a.jpg');
        $file = $this->plan('left-before-commit', ['catalog/demo/a.jpg' => 'catalog/target/a.jpg']);

        $this->artisan('media:recover')
            ->expectsOutput("Reversed 1 moves from {$file}.")
            ->assertExitCode(0);

        $this->assertTrue(Storage::disk('public')->exists('catalog/demo/a.jpg'));
        $this->assertFalse(Storage::disk('public')->exists('catalog/target/a.jpg'));
        $this->assertSame('catalog/demo/a.jpg', DB::table('products')->where('id', $a)->value('image'));
        $this->assertSame($other, DB::table('products')->where('id', $b)->value('image'));
        $this->assertSame(['catalog/demo/a.jpg', $other], DB::table('media_files')->orderBy('path')->pluck('path')->all());
        $this->assertSame([], app(MediaMover::class)->plans());
    }

    public function test_no_plan_prints_nothing_to_do(): void
    {
        $this->artisan('media:recover')
            ->expectsOutput('No unfinished moves.')
            ->assertExitCode(0);
    }

    public function test_pending_moves_counts_plans(): void
    {
        $this->picture('catalog/demo/a.jpg');
        $this->picture('catalog/demo/b.jpg');
        Storage::disk('public')->move('catalog/demo/a.jpg', 'catalog/a.jpg');
        Storage::disk('public')->move('catalog/demo/b.jpg', 'catalog/b.jpg');
        $first = $this->plan('first', ['catalog/demo/a.jpg' => 'catalog/a.jpg']);
        $second = $this->plan('second', ['catalog/demo/b.jpg' => 'catalog/b.jpg']);
        touch(Storage::disk('local')->path($first), time() - 60);

        $this->assertSame(2, app(MediaLibrary::class)->pendingMoves());

        $this->artisan('media:recover')
            ->expectsOutput("Reversed 1 moves from {$first}.")
            ->expectsOutput("Reversed 1 moves from {$second}.")
            ->assertExitCode(0);

        $this->assertSame(0, app(MediaLibrary::class)->pendingMoves());
        $this->assertTrue(Storage::disk('public')->exists('catalog/demo/a.jpg'));
        $this->assertTrue(Storage::disk('public')->exists('catalog/demo/b.jpg'));
    }

    public function test_a_colon_name_that_cannot_be_written_back_is_finished_instead(): void
    {
        $this->picture('catalog/a :b.jpg');
        $product = Rows::product(['image' => 'catalog/a :b.jpg'])->id;
        Storage::disk('public')->move('catalog/a :b.jpg', 'catalog/a-b.jpg');
        $file = $this->plan('colon', ['catalog/a :b.jpg' => 'catalog/a-b.jpg']);

        $this->artisan('media:recover')
            ->expectsOutput("Reversed 1 moves from {$file}.")
            ->assertExitCode(0);

        $this->assertTrue(Storage::disk('public')->exists('catalog/a-b.jpg'));
        $this->assertSame('catalog/a-b.jpg', DB::table('products')->where('id', $product)->value('image'));
        $this->assertSame(['catalog/a-b.jpg'], DB::table('media_files')->pluck('path')->all());
        $this->assertSame([], app(MediaMover::class)->plans());
    }

    public function test_recover_skips_while_a_move_holds_the_lock(): void
    {
        $this->picture('catalog/demo/a.jpg');
        Storage::disk('public')->move('catalog/demo/a.jpg', 'catalog/a.jpg');
        $file = $this->plan('in-flight', ['catalog/demo/a.jpg' => 'catalog/a.jpg']);
        $handle = fopen(Storage::disk('local')->path(MediaMover::LOCK_FILE), 'c');
        $this->assertTrue(flock($handle, LOCK_EX | LOCK_NB));

        try {
            $this->artisan('media:recover')
                ->expectsOutput('A rename or move is in progress, so nothing was reversed. Run this again when it finishes.')
                ->assertExitCode(1);
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }

        $this->assertTrue(Storage::disk('local')->exists($file));
        $this->assertTrue(Storage::disk('public')->exists('catalog/a.jpg'));
        $this->assertFalse(Storage::disk('public')->exists('catalog/demo/a.jpg'));
        $this->assertSame(['catalog/demo/a.jpg'], DB::table('media_files')->pluck('path')->all());
    }

    public function test_a_conflict_in_one_entry_changes_nothing_and_a_rerun_restores(): void
    {
        Storage::disk('public')->makeDirectory('catalog/target');
        $this->picture('catalog/demo/a.jpg');
        $this->picture('catalog/demo/b.jpg');
        $a = Rows::product(['image' => 'catalog/demo/a.jpg'])->id;
        $b = Rows::product(['image' => 'catalog/demo/b.jpg'])->id;
        $moves = app(MediaLibrary::class)->move(['catalog/demo/a.jpg', 'catalog/demo/b.jpg'], 'catalog/target');
        $file = $this->plan('conflict', $moves);
        // Entries are put back last first, so the conflict sits on the one reached second.
        $this->putFile('catalog/demo/a.jpg', 'in the way');
        $image = fn (int $id) => DB::table('products')->where('id', $id)->value('image');

        $this->artisan('media:recover')
            ->expectsOutput("{$file} could not be reversed: Both catalog/target/a.jpg and catalog/demo/a.jpg exist.")
            ->assertExitCode(1);

        $disk = Storage::disk('public');
        $this->assertTrue($disk->exists('catalog/target/a.jpg'));
        $this->assertTrue($disk->exists('catalog/target/b.jpg'));
        $this->assertFalse($disk->exists('catalog/demo/b.jpg'));
        $this->assertSame('catalog/target/a.jpg', $image($a));
        $this->assertSame('catalog/target/b.jpg', $image($b));
        $this->assertTrue(Storage::disk('local')->exists($file));

        $disk->delete('catalog/demo/a.jpg');
        $this->artisan('media:recover')
            ->expectsOutput("Reversed 2 moves from {$file}.")
            ->assertExitCode(0);

        $this->assertTrue($disk->exists('catalog/demo/a.jpg'));
        $this->assertTrue($disk->exists('catalog/demo/b.jpg'));
        $this->assertSame('catalog/demo/a.jpg', $image($a));
        $this->assertSame('catalog/demo/b.jpg', $image($b));
        $this->assertSame(['catalog/demo/a.jpg', 'catalog/demo/b.jpg'], DB::table('media_files')->orderBy('path')->pluck('path')->all());
        $this->assertSame(0, app(MediaLibrary::class)->pendingMoves());
    }

    public function test_an_unsafe_plan_is_left_in_place_and_reported(): void
    {
        $this->putFile('brand/logo.png', Images::png(1, 1));
        $file = $this->plan('unsafe', ['brand/logo.png' => 'catalog/logo.png']);

        $this->artisan('media:recover')
            ->expectsOutput("{$file} could not be reversed: Unsafe media move refused.")
            ->assertExitCode(1);

        $this->assertTrue(Storage::disk('public')->exists('brand/logo.png'));
        $this->assertTrue(Storage::disk('local')->exists($file));
    }
}

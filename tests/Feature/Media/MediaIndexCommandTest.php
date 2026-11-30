<?php

namespace Tests\Feature\Media;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Media\Fixtures\Images;
use Tests\Feature\Media\Fixtures\InteractsWithMedia;
use Tests\Feature\Media\Fixtures\Videos;
use Tests\TestCase;

class MediaIndexCommandTest extends TestCase
{
    use InteractsWithMedia;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpMedia();
    }

    public function test_index_fills_missing_rows_once(): void
    {
        $this->putFile('catalog/a.png', Images::png(8, 6));
        $this->putFile('catalog/Brand A/b.JPG', Images::jpeg(4, 4));
        $this->putFile('catalog/c.webp', Images::webp(3, 3));
        DB::table('media_files')->insert(['path' => 'catalog/c.webp', 'width' => 1, 'height' => 1, 'created_at' => now(), 'updated_at' => now()]);

        $this->artisan('media:index')->expectsOutput('Indexed 2 files.')->assertExitCode(0);

        $row = DB::table('media_files')->where('path', 'catalog/a.png')->first();
        $this->assertSame([8, 6, 'image/png'], [(int) $row->width, (int) $row->height, $row->mime]);
        $this->assertGreaterThan(0, (int) $row->bytes);
        $this->assertSame('image/jpeg', DB::table('media_files')->where('path', 'catalog/Brand A/b.JPG')->value('mime'));
        $this->assertSame(1, (int) DB::table('media_files')->where('path', 'catalog/c.webp')->value('width'));

        $this->artisan('media:index')->expectsOutput('Indexed 0 files.')->assertExitCode(0);
        $this->assertSame(3, DB::table('media_files')->count());
    }

    public function test_index_skips_non_pictures(): void
    {
        $this->putFile('catalog/fake.png', 'not a picture');
        $this->putFile('catalog/manual.pdf', 'pdf');
        $this->putFile('catalog/.hidden.png', Images::png(2, 2));

        $this->artisan('media:index')->expectsOutput('Indexed 0 files.')->assertExitCode(0);

        $this->assertSame(0, DB::table('media_files')->count());
    }

    public function test_index_fails_without_the_table(): void
    {
        \Illuminate\Support\Facades\Schema::drop('media_files');

        $this->artisan('media:index')->assertFailed();
    }

    public function test_index_probes_videos_and_skips_a_fake_one(): void
    {
        $mp4 = Videos::mp4(4200);
        $this->putFile('catalog/clip.mp4', $mp4);
        $this->putFile('catalog/screen.WEBM', Videos::webm(null));
        $this->putFile('catalog/fake.mov', '<html>not a video</html>');
        $this->putFile('catalog/picture.mp4', Images::png(4, 4));

        $this->artisan('media:index')->expectsOutput('Indexed 2 files.')->assertExitCode(0);

        $row = DB::table('media_files')->where('path', 'catalog/clip.mp4')->first();
        $this->assertSame([null, null, strlen($mp4), 'video/mp4', 4200], [$row->width, $row->height, (int) $row->bytes, $row->mime, (int) $row->duration_ms]);
        $webm = DB::table('media_files')->where('path', 'catalog/screen.WEBM')->first();
        $this->assertSame(['video/webm', null], [$webm->mime, $webm->duration_ms]);
        $this->assertSame(['catalog/clip.mp4', 'catalog/screen.WEBM'], DB::table('media_files')->orderBy('path')->pluck('path')->all());
    }

    public function test_thumb_copies_beside_their_original_are_not_listed_or_indexed(): void
    {
        $this->putFile('catalog/a.png', Images::png(8, 6));
        $this->putFile('catalog/a_thumb.png', Images::png(4, 3));

        $this->artisan('media:index')->expectsOutput('Indexed 1 files.')->assertExitCode(0);

        $this->assertSame(['catalog/a.png'], DB::table('media_files')->pluck('path')->all());
    }

    public function test_prune_removes_rows_whose_file_is_gone_and_thumb_copies_beside_originals(): void
    {
        $this->putFile('catalog/a.png', Images::png(8, 6));
        $this->putFile('catalog/a_thumb.png', Images::png(4, 3));
        $this->putFile('catalog/demo/b.jpg', Images::jpeg(4, 4));
        $this->putFile('catalog/demo/b_thumb.jpg', Images::jpeg(2, 2));
        // No original beside it: it is left where it is.
        $this->putFile('catalog/demo/lone_thumb.jpg', Images::jpeg(2, 2));
        DB::table('media_files')->insert(['path' => 'catalog/gone.png', 'width' => 1, 'height' => 1, 'created_at' => now(), 'updated_at' => now()]);

        $this->artisan('media:index')->assertExitCode(0);
        $this->assertTrue(Storage::disk('public')->exists('catalog/a_thumb.png'), 'Without --prune nothing is removed.');
        $this->assertSame(1, DB::table('media_files')->where('path', 'catalog/gone.png')->count());

        $this->artisan('media:index', ['--prune' => true])
            ->expectsOutput('Removed 1 rows whose file is gone, kept 0 that could not be checked.')
            ->expectsOutput('Removed 2 _thumb copies.')
            ->assertExitCode(0);

        $this->assertSame(['catalog/a.png', 'catalog/demo/b.jpg', 'catalog/demo/lone_thumb.jpg'], Storage::disk('public')->allFiles('catalog'));
        $this->assertSame(['catalog/a.png', 'catalog/demo/b.jpg'], DB::table('media_files')->orderBy('path')->pluck('path')->all());
    }

    public function test_prune_refuses_to_remove_most_rows_without_force(): void
    {
        $this->putFile('catalog/a.png', Images::png(2, 2));
        $rows = [];
        foreach (range(1, 101) as $n) {
            $rows[] = ['path' => "catalog/gone-{$n}.png", 'width' => 1, 'height' => 1, 'created_at' => now(), 'updated_at' => now()];
        }
        DB::table('media_files')->insert($rows);

        $this->artisan('media:index', ['--prune' => true])->assertFailed();
        $this->assertSame(102, DB::table('media_files')->count());

        $this->artisan('media:index', ['--prune' => true, '--force' => true])->assertExitCode(0);
        $this->assertSame(['catalog/a.png'], DB::table('media_files')->pluck('path')->all());
    }

    public function test_prune_removes_no_row_while_the_root_is_missing(): void
    {
        DB::table('media_files')->insert(['path' => 'catalog/a.png', 'width' => 1, 'height' => 1, 'created_at' => now(), 'updated_at' => now()]);

        $this->artisan('media:index', ['--prune' => true])->assertFailed();

        $this->assertSame(1, DB::table('media_files')->count());
    }
}

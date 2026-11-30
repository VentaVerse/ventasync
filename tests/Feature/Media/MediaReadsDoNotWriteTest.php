<?php

namespace Tests\Feature\Media;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Media\Fixtures\BuildsMediaAccess;
use Tests\Feature\Media\Fixtures\Images;
use Tests\Feature\Media\Fixtures\InteractsWithMedia;
use Tests\Feature\Media\Fixtures\MediaUser;
use Tests\TestCase;

class MediaReadsDoNotWriteTest extends TestCase
{
    use BuildsMediaAccess;
    use InteractsWithMedia;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpMedia();
        config(['media.routes.enabled' => true]);
        $this->actingAs($this->mediaUser(['view']));
    }

    /** @return array<string, string> path => content hash, for every file on the disk */
    private function files(string $disk, string $under = ''): array
    {
        $found = [];
        foreach (Storage::disk($disk)->allFiles($under) as $path) {
            $found[$path] = md5((string) Storage::disk($disk)->get($path));
        }

        return $found;
    }

    public function test_reads_for_a_missing_folder_answer_404(): void
    {
        $this->getJson($this->mediaUrl('browse?folder=catalog/missing/deep'))->assertNotFound();
        $this->getJson($this->mediaUrl('tree?folder=catalog/missing/deep'))->assertOk();
        $this->getJson($this->mediaUrl('usage?folder=catalog/missing/deep'))->assertOk();

        Storage::disk('public')->assertMissing('catalog/missing');
        $this->assertSame(0, DB::table('media_files')->count());
    }

    public function test_no_get_changes_the_root_or_the_index(): void
    {
        for ($i = 0; $i < 3; $i++) {
            $this->putFile("catalog/demo/p{$i}.png", Images::png(300, 300));
        }
        $this->putFile('catalog/demo/Upper.JPG', Images::jpeg(300, 300));
        Storage::disk('public')->makeDirectory('catalog/demo/inner');

        $before = $this->files('public', 'catalog');
        $rows = DB::table('media_files')->orderBy('id')->get()->all();
        $local = $this->files('local');

        $reads = [
            $this->mediaUrl('browse?folder=catalog/demo'),
            $this->mediaUrl('browse?folder=catalog/demo&sort=newest'),
            $this->mediaUrl('browse?folder=catalog&q=p1'),
            $this->mediaUrl('browse?folder=catalog/products'),
            $this->mediaUrl('tree'),
            $this->mediaUrl('usage?paths[]=catalog/demo/p0.png&paths[]=catalog/demo/Upper.JPG'),
            $this->mediaUrl('usage?folder=catalog/demo'),
        ];
        foreach ($reads as $read) {
            $this->getJson($read)->assertOk();
        }

        $this->assertSame($before, $this->files('public', 'catalog'));
        $this->assertEquals($rows, DB::table('media_files')->orderBy('id')->get()->all());
        $this->assertSame($local, $this->files('local'));
        foreach (array_keys($this->files('public')) as $path) {
            $this->assertTrue(str_starts_with($path, 'catalog/') || str_starts_with($path, 'cache/'), $path);
        }
    }

    public function test_a_user_without_the_key_is_refused_with_403(): void
    {
        $this->putFile('catalog/demo/p0.png', Images::png(300, 300));
        $before = $this->files('public');
        $rows = DB::table('media_files')->orderBy('id')->get()->all();
        $this->actingAs($this->mediaUser([], 'Pedro Reyes'));

        foreach ([$this->mediaUrl('browse?folder=catalog/missing/deep'), $this->mediaUrl('browse?folder=catalog/demo'), $this->mediaUrl('tree'), $this->mediaUrl('usage?folder=catalog/demo')] as $read) {
            $this->getJson($read)->assertForbidden();
        }

        $this->assertSame($before, $this->files('public'));
        $this->assertEquals($rows, DB::table('media_files')->orderBy('id')->get()->all());
    }
}

<?php

namespace Tests\Feature\Media;

use App\Support\Media\ColumnReference;
use App\Support\Media\MediaReferences;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\Feature\Media\Fixtures\InteractsWithMedia;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MediaReferencesJsonTest extends TestCase
{
    use InteractsWithMedia;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpMedia();
        Schema::create('media_json_fixture', function ($table) {
            $table->id();
            $table->text('data')->nullable();
        });
        app(MediaReferences::class)->register(ColumnReference::json('media_json_fixture', 'data', 'channels'));
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('media_json_fixture');
        parent::tearDown();
    }

    public function test_a_plain_list_and_a_keyed_object_are_counted_and_repointed(): void
    {
        $list = DB::table('media_json_fixture')->insertGetId(['data' => '["catalog/a.jpg","catalog/b.jpg"]']);
        $keyed = DB::table('media_json_fixture')->insertGetId(['data' => '{"main":{"path":"catalog/a.jpg"},"n":3,"e":{}}']);
        $other = DB::table('media_json_fixture')->insertGetId(['data' => '["catalog/A.jpg"]']);
        $refs = app(MediaReferences::class);

        $this->assertSame(2, $refs->usage(['catalog/a.jpg'])['catalog/a.jpg']['total']);
        $this->assertSame(1, $refs->usage(['catalog/A.jpg'])['catalog/A.jpg']['total']);

        $rows = $refs->repointMany(['catalog/a.jpg' => 'catalog/c.jpg']);

        $this->assertSame(2, $rows['channels']);
        $data = fn (int $id) => DB::table('media_json_fixture')->where('id', $id)->value('data');
        $this->assertSame('["catalog\/c.jpg","catalog\/b.jpg"]', str_replace('catalog/', 'catalog\/', $data($list)));
        $this->assertSame('{"main":{"path":"catalog/c.jpg"},"n":3,"e":{}}', $data($keyed));
        $this->assertSame('["catalog/A.jpg"]', $data($other));
    }

    public function test_a_folder_inside_json_is_rewritten_by_prefix(): void
    {
        $id = DB::table('media_json_fixture')->insertGetId(['data' => '["catalog/f/a.jpg","catalog/fx/a.jpg"]']);

        app(MediaReferences::class)->repointMany(['catalog/f' => 'catalog/g']);

        $this->assertSame('["catalog/g/a.jpg","catalog/fx/a.jpg"]', DB::table('media_json_fixture')->where('id', $id)->value('data'));
    }

    public function test_a_row_with_an_integer_beyond_php_is_refused_and_left_unchanged(): void
    {
        $raw = '{"id":12345678901234567890,"path":"catalog/a.jpg"}';
        $id = DB::table('media_json_fixture')->insertGetId(['data' => $raw]);

        try {
            app(MediaReferences::class)->repointMany(['catalog/a.jpg' => 'catalog/b.jpg']);
            $this->fail('The move was not refused.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('media_json_fixture.data row '.$id, $e->getMessage());
        }

        $this->assertSame($raw, DB::table('media_json_fixture')->where('id', $id)->value('data'));
    }
}

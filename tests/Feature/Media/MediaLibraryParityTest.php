<?php

namespace Tests\Feature\Media;

use App\Support\Media\MediaLibrary;
use App\Support\Media\MediaRules;
use App\Models\MediaFile;
use App\Support\Media\VideoProbe;
use Database\Factories\MediaFileFactory;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Media\Fixtures\BuildsMediaAccess;
use Tests\Feature\Media\Fixtures\Images;
use Tests\Feature\Media\Fixtures\InteractsWithMedia;
use Tests\Feature\Media\Fixtures\Videos;
use Tests\Feature\Media\Fixtures\Rows;
use Tests\TestCase;

/**
 * The answer fields the media library component reads: paging, folder counts, search folders,
 * where-used details, the stored picture's entry after an upload, the renamed path, the in-use
 * refusal, and 429 as a JSON message. Each changed endpoint answers 200, 403 and 422.
 */
class MediaLibraryParityTest extends TestCase
{
    use BuildsMediaAccess;
    use InteractsWithMedia;
    use RefreshDatabase;

    private const KEYS = ['media.view', 'media.upload', 'media.edit', 'media.delete'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpMedia();
        config(['media.routes.enabled' => true]);
        Storage::disk('public')->makeDirectory('catalog/demo');
    }

    /**
     * Each key set gets its own group, so a later sign-in never shares an earlier one's grants.
     *
     * @param  list<string>  $keys
     */
    private function signIn(array $keys = self::KEYS): void
    {
        $this->actingAs($this->mediaUser(array_map(fn (string $key): string => str_replace('media.', '', $key), $keys), 'Maria Santos '.count($this->signedIn)));
        $this->signedIn[] = $keys;
    }

    /** @var list<list<string>> */
    private array $signedIn = [];

    public function test_browse_gives_the_page_the_last_page_and_each_folders_count(): void
    {
        $this->signIn(['media.view']);
        $png = Images::png(2, 2);
        for ($i = 0; $i < MediaRules::PER_PAGE + 1; $i++) {
            $this->putFile(sprintf('catalog/demo/p%03d.png', $i), $png);
        }
        $this->putFile('catalog/demo/inner/deep/x.png', $png);
        Storage::disk('public')->makeDirectory('catalog/demo/empty');

        $this->getJson($this->mediaUrl('browse?folder=catalog/demo'))
            ->assertOk()
            ->assertJsonPath('page', 1)
            ->assertJsonPath('lastPage', 2)
            ->assertJsonPath('total', MediaRules::PER_PAGE + 1)
            ->assertJsonPath('folders', [
                ['path' => 'catalog/demo/empty', 'name' => 'empty', 'count' => 0],
                ['path' => 'catalog/demo/inner', 'name' => 'inner', 'count' => 1],
            ]);

        $this->getJson($this->mediaUrl('browse?folder=catalog/demo&page=2'))
            ->assertOk()
            ->assertJsonPath('page', 2)
            ->assertJsonPath('lastPage', 2)
            ->assertJsonCount(1, 'files');

        $this->getJson($this->mediaUrl('browse?folder=catalog/demo/empty'))
            ->assertOk()->assertJsonPath('lastPage', 1)->assertJsonPath('total', 0);
    }

    public function test_a_search_gives_matching_folders_from_the_whole_root(): void
    {
        $this->signIn(['media.view']);
        $this->putFile('catalog/Summer Sale/banner.png', Images::png(2, 2));
        $this->putFile('catalog/demo/summer-hat.png', Images::png(2, 2));
        Storage::disk('public')->makeDirectory('catalog/demo/Old summer');

        $response = $this->getJson($this->mediaUrl('browse?folder=catalog/demo&q=summer'))->assertOk();

        $this->assertSame(['catalog/demo/summer-hat.png'], array_column($response->json('files'), 'path'));
        $this->assertSame([
            ['path' => 'catalog/demo/Old summer', 'name' => 'Old summer', 'count' => 0],
            ['path' => 'catalog/Summer Sale', 'name' => 'Summer Sale', 'count' => 1],
        ], $response->json('folders'));
        $this->assertFalse($response->json('foldersMore'));

        // The folders come with the first page only.
        $this->getJson($this->mediaUrl('browse?folder=catalog/demo&q=summer&page=2'))
            ->assertOk()->assertJsonPath('folders', [])->assertJsonPath('foldersMore', false);
    }

    public function test_search_folders_are_capped_and_a_folder_gone_since_the_listing_is_dropped(): void
    {
        $this->signIn(['media.view']);
        for ($i = 0; $i <= MediaRules::SEARCH_FOLDERS_MAX; $i++) {
            Storage::disk('public')->makeDirectory(sprintf('catalog/demo/lot %03d', $i));
        }

        $response = $this->getJson($this->mediaUrl('browse?folder=catalog&q=lot'))->assertOk();
        $this->assertCount(MediaRules::SEARCH_FOLDERS_MAX, $response->json('folders'));
        $this->assertTrue($response->json('foldersMore'));
        $this->assertSame('catalog/demo/lot 000', $response->json('folders.0.path'));

        // Removed by other means while the listing is still cached.
        Storage::disk('public')->deleteDirectory('catalog/demo/lot 000');
        $this->assertSame('catalog/demo/lot 001', $this->getJson($this->mediaUrl('browse?folder=catalog&q=lot'))->json('folders.0.path'));
    }

    public function test_every_tree_level_is_in_natural_order(): void
    {
        $this->signIn(['media.view']);
        foreach (['img10', 'Zeta', 'img2', 'alpha'] as $name) {
            Storage::disk('public')->makeDirectory("catalog/demo/{$name}");
        }

        $demo = collect($this->getJson($this->mediaUrl('tree'))->assertOk()->json('0.children'))->firstWhere('name', 'demo');

        $this->assertSame(['alpha', 'img2', 'img10', 'Zeta'], array_column($demo['children'], 'name'));
    }

    public function test_a_listing_cached_in_another_shape_is_rebuilt_and_a_write_refreshes_it(): void
    {
        $this->signIn(['media.view', 'media.upload', 'media.edit']);
        $this->putFile('catalog/demo/a.png', Images::png(2, 2));
        // The shape an earlier release cached, without counts.
        Cache::put(MediaLibrary::TREE_KEY, ['tree' => [], 'files' => []]);

        $this->getJson($this->mediaUrl('tree'))->assertOk()->assertJsonPath('0.count', 1);

        $this->post($this->mediaUrl('upload'), ['folder' => 'catalog/demo', 'files' => [Images::upload('b.png', Images::png(2, 2))]], ['Accept' => 'application/json'])
            ->assertOk();
        $this->getJson($this->mediaUrl('tree'))->assertOk()->assertJsonPath('0.count', 2);
        $this->postJson($this->mediaUrl('folders'), ['parent' => 'catalog', 'name' => 'New'])->assertOk();
        $this->assertContains('New', array_column($this->getJson($this->mediaUrl('tree'))->json('0.children'), 'name'));
    }

    public function test_a_page_past_the_end_answers_empty_with_the_page_given(): void
    {
        $this->signIn(['media.view']);
        $this->putFile('catalog/demo/a.png', Images::png(2, 2));

        $this->getJson($this->mediaUrl('browse?folder=catalog/demo&page=5'))
            ->assertOk()->assertJsonPath('files', [])->assertJsonPath('page', 5)->assertJsonPath('lastPage', 1)->assertJsonPath('total', 1);
    }

    public function test_browse_items_carry_the_chosen_image_fields(): void
    {
        $this->signIn(['media.view']);
        $this->putFile('catalog/demo/a.png', Images::png(6, 3));
        Rows::product('catalog/demo/a.png');

        $file = $this->getJson($this->mediaUrl('browse?folder=catalog/demo'))->assertOk()->json('files.0');

        $this->assertSame(['path', 'url', 'thumb', 'name', 'folder', 'width', 'height', 'size', 'usedBy', 'type', 'mime', 'durationMs', 'indexed'], array_keys($file));
        $this->assertSame(6, $file['width']);
        $this->assertSame(3, $file['height']);
        $this->assertSame(['total' => 1, 'label' => 'products'], $file['usedBy']);
    }

    public function test_browse_refuses_without_the_view_key_and_on_bad_input(): void
    {
        $this->signIn(['media.upload', 'media.edit', 'media.delete']);
        $this->getJson($this->mediaUrl('browse?folder=catalog'))->assertForbidden();
        $this->getJson($this->mediaUrl('tree'))->assertForbidden();
        $this->getJson($this->mediaUrl('usage?paths[]=catalog/a.png'))->assertForbidden();

        $this->signIn(['media.view']);
        $this->getJson($this->mediaUrl('browse?folder=catalog&sort=modified'))->assertStatus(422)->assertJsonValidationErrors('sort');
        $this->getJson($this->mediaUrl('browse?folder=catalog&page=0'))->assertStatus(422)->assertJsonValidationErrors('page');
        $this->getJson($this->mediaUrl('browse?folder=catalog&q=').str_repeat('a', MediaRules::FILE_NAME_MAX + 1))
            ->assertStatus(422)->assertJsonValidationErrors('q');
    }

    public function test_the_tree_gives_each_folders_count_and_whether_it_is_fixed(): void
    {
        $this->signIn(['media.view']);
        $png = Images::png(2, 2);
        $this->putFile('catalog/top.png', $png);
        $this->putFile('catalog/demo/a.png', $png);
        $this->putFile('catalog/demo/inner/b.png', $png);
        $this->putFile('catalog/demo/inner/notes.txt', 'x');

        $tree = $this->getJson($this->mediaUrl('tree'))->assertOk()->json();

        $this->assertSame('catalog', $tree[0]['path']);
        $this->assertSame(3, $tree[0]['count']);
        $this->assertTrue($tree[0]['fixed']);
        $children = array_column($tree[0]['children'], null, 'name');
        $this->assertSame(2, $children['demo']['count']);
        $this->assertFalse($children['demo']['fixed']);
        $this->assertSame(1, $children['demo']['children'][0]['count']);
        $this->assertSame(0, $children['products']['count']);
        $this->assertTrue($children['products']['fixed']);
    }

    public function test_usage_gives_each_kind_and_its_count(): void
    {
        $this->signIn(['media.view']);
        Rows::product('catalog/demo/a.png'); Rows::product('catalog/demo/a.png');
        Rows::brand('catalog/demo/a.png');
        Rows::product('catalog/demo/b.png');

        $response = $this->getJson($this->mediaUrl('usage?paths[]=catalog/demo/a.png&paths[]=catalog/demo/b.png&paths[]=catalog/demo/c.png'))
            ->assertOk();

        $this->assertSame([
            'total' => 3, 'label' => null,
            'uses' => [['label' => 'products', 'count' => 2], ['label' => 'brands', 'count' => 1]],
        ], $response->json()['catalog/demo/a.png']);
        $this->assertSame(['total' => 1, 'label' => 'products', 'uses' => [['label' => 'products', 'count' => 1]]], $response->json()['catalog/demo/b.png']);
        $this->assertSame(['total' => 0, 'label' => null, 'uses' => []], $response->json()['catalog/demo/c.png']);

        $this->getJson($this->mediaUrl('usage?paths=catalog/demo/a.png'))->assertStatus(422)->assertJsonValidationErrors('paths');
        $this->getJson($this->mediaUrl('usage?paths[]=catalog/demo/a.png&paths[]=catalog/demo/a.png'))->assertStatus(422);
    }

    public function test_upload_answers_with_the_stored_pictures_entries(): void
    {
        $this->signIn(['media.view', 'media.upload']);

        $response = $this->post($this->mediaUrl('upload'), [
            'folder' => 'catalog/demo',
            'files' => [Images::upload('front.png', Images::png(8, 5)), Images::upload('back.png', Images::png(3, 3))],
        ], ['Accept' => 'application/json'])->assertOk();

        $this->assertSame(['catalog/demo/front.png', 'catalog/demo/back.png'], array_values($response->json('paths')));
        $this->assertSame(['catalog/demo/front.png', 'catalog/demo/back.png'], array_column($response->json('files'), 'path'));
        $this->assertSame(8, $response->json('files.0.width'));
        $this->assertSame(5, $response->json('files.0.height'));
        $this->assertSame('catalog/demo', $response->json('files.0.folder'));
        $this->assertSame(['total' => 0, 'label' => null], $response->json('files.0.usedBy'));
    }

    public function test_a_video_stored_copy_that_no_longer_matches_is_a_422_keyed_by_its_file(): void
    {
        config(['media.video.max_bytes' => 104857600]);
        // The first probe passes; the probe of the stored copy then finds something else.
        $this->app->instance(VideoProbe::class, new class extends VideoProbe
        {
            public int $calls = 0;

            public function probe(string $absolute): ?array
            {
                $this->calls++;

                return $this->calls === 1 ? parent::probe($absolute) : null;
            }
        });
        $this->signIn(['media.view', 'media.upload']);

        $this->post($this->mediaUrl('upload'), ['folder' => 'catalog/demo', 'files' => [Images::upload('clip.mp4', Videos::mp4())]], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonPath('errors', ['files.0' => ['clip.mp4 could not be stored. Try again.']]);
        $this->assertSame([], Storage::disk('public')->files('catalog/demo'));
        $this->assertSame(0, MediaFile::query()->count());
    }

    public function test_browse_says_which_files_have_a_library_row(): void
    {
        $this->signIn(['media.view']);
        Storage::disk('public')->put('catalog/demo/kept.mp4', Videos::mp4());
        Storage::disk('public')->put('catalog/demo/loose.mp4', Videos::mp4());
        Storage::disk('public')->put('catalog/demo/loose.png', Images::png(2, 2));
        MediaFileFactory::new()->create(['path' => 'catalog/demo/kept.mp4', 'mime' => 'video/mp4', 'width' => null, 'height' => null]);

        $files = collect($this->getJson($this->mediaUrl('browse?folder=catalog/demo'))->assertOk()->json('files'))->keyBy('path');

        $this->assertSame(['video', true], [$files['catalog/demo/kept.mp4']['type'], $files['catalog/demo/kept.mp4']['indexed']]);
        $this->assertSame(['video', false], [$files['catalog/demo/loose.mp4']['type'], $files['catalog/demo/loose.mp4']['indexed']]);
        $this->assertSame(['image', false], [$files['catalog/demo/loose.png']['type'], $files['catalog/demo/loose.png']['indexed']]);
    }

    public function test_upload_refuses_without_the_upload_key_and_on_bad_input(): void
    {
        $this->signIn(['media.view', 'media.edit', 'media.delete']);
        $this->post($this->mediaUrl('upload'), ['folder' => 'catalog/demo', 'files' => [Images::upload('a.png', Images::png(2, 2))]], ['Accept' => 'application/json'])
            ->assertForbidden();

        $this->signIn(['media.view', 'media.upload']);
        $this->postJson($this->mediaUrl('upload'), ['folder' => 'catalog/demo'])->assertStatus(422)->assertJsonValidationErrors('file');
        $this->post($this->mediaUrl('upload'), ['files' => [Images::upload('a.png', Images::png(2, 2))]], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonValidationErrors('folder');
        Storage::disk('public')->assertMissing('catalog/demo/a.png');
    }

    public function test_rename_answers_with_the_new_path_for_a_picture_and_a_folder(): void
    {
        $this->signIn(['media.view', 'media.edit']);
        $this->putFile('catalog/demo/a.png', Images::png(2, 2));
        MediaFileFactory::new()->create(['path' => 'catalog/demo/a.png']);

        $this->postJson($this->mediaUrl('rename'), ['path' => 'catalog/demo/a.png', 'name' => 'Front'])
            ->assertOk()
            ->assertJsonPath('path', 'catalog/demo/Front.png')
            ->assertJsonPath('moved', ['catalog/demo/a.png' => 'catalog/demo/Front.png']);

        // Nothing changes: the same path, and nothing moved.
        $this->postJson($this->mediaUrl('rename'), ['path' => 'catalog/demo/Front.png', 'name' => 'Front'])
            ->assertOk()
            ->assertJsonPath('path', 'catalog/demo/Front.png')
            ->assertJsonPath('moved', []);

        $this->postJson($this->mediaUrl('rename'), ['path' => 'catalog/demo', 'name' => 'Shoots'])
            ->assertOk()
            ->assertJsonPath('path', 'catalog/Shoots');
        Storage::disk('public')->assertExists('catalog/Shoots/Front.png');
    }

    public function test_rename_refuses_without_the_edit_key_and_on_bad_input(): void
    {
        $this->putFile('catalog/demo/a.png', Images::png(2, 2));
        $this->signIn(['media.view', 'media.upload', 'media.delete']);
        $this->postJson($this->mediaUrl('rename'), ['path' => 'catalog/demo/a.png', 'name' => 'b'])->assertForbidden();

        $this->signIn(['media.view', 'media.edit']);
        $this->postJson($this->mediaUrl('rename'), ['path' => 'catalog/demo/a.png'])->assertStatus(422)->assertJsonValidationErrors('name');
        $this->postJson($this->mediaUrl('rename'), ['path' => 'catalog/products', 'name' => 'x'])
            ->assertStatus(422)->assertJsonPath('message', 'products cannot be renamed.');
        Storage::disk('public')->assertExists('catalog/demo/a.png');
    }

    public function test_folders_are_made_renamed_moved_and_deleted_only_when_empty(): void
    {
        $this->signIn();
        $this->putFile('catalog/demo/a.png', Images::png(2, 2));
        MediaFileFactory::new()->create(['path' => 'catalog/demo/a.png']);

        $this->postJson($this->mediaUrl('folders'), ['parent' => 'catalog', 'name' => 'Brand A'])->assertOk()->assertJsonPath('path', 'catalog/Brand A');
        $this->postJson($this->mediaUrl('move'), ['paths' => ['catalog/demo'], 'to' => 'catalog/Brand A'])
            ->assertOk()->assertJsonPath('moved', ['catalog/demo' => 'catalog/Brand A/demo']);
        $this->deleteJson($this->mediaUrl('files'), ['paths' => ['catalog/Brand A/demo']])
            ->assertStatus(422)->assertJsonPath('message', 'demo is not empty.');

        $this->deleteJson($this->mediaUrl('files'), ['paths' => ['catalog/Brand A/demo/a.png']])->assertOk();
        $this->deleteJson($this->mediaUrl('files'), ['paths' => ['catalog/Brand A/demo']])
            ->assertOk()->assertJsonPath('deleted', ['catalog/Brand A/demo']);
        $this->assertFalse(Storage::disk('public')->directoryExists('catalog/Brand A/demo'));
    }

    public function test_a_refused_delete_names_each_kind_that_uses_the_picture(): void
    {
        $this->signIn();
        $this->putFile('catalog/demo/a.png', Images::png(2, 2));
        $this->putFile('catalog/demo/b.png', Images::png(2, 2));
        MediaFileFactory::new()->create(['path' => 'catalog/demo/a.png']);
        MediaFileFactory::new()->create(['path' => 'catalog/demo/b.png']);
        Rows::product('catalog/demo/a.png');
        Rows::brand('catalog/demo/a.png');

        $this->deleteJson($this->mediaUrl('files'), ['paths' => ['catalog/demo/a.png', 'catalog/demo/b.png']])
            ->assertStatus(422)
            ->assertJsonPath('message', 'a.png is used in 2 places')
            ->assertJsonPath('deleted', ['catalog/demo/b.png'])
            ->assertJsonPath('usage', ['catalog/demo/a.png' => [
                'total' => 2, 'label' => null,
                'uses' => [['label' => 'products', 'count' => 1], ['label' => 'brands', 'count' => 1]],
            ]]);
        Storage::disk('public')->assertExists('catalog/demo/a.png');

        $this->signIn(['media.view', 'media.upload', 'media.edit']);
        $this->deleteJson($this->mediaUrl('files'), ['paths' => ['catalog/demo/a.png']])->assertForbidden();
        $this->signIn(['media.view', 'media.delete']);
        $this->deleteJson($this->mediaUrl('files'), ['paths' => []])->assertStatus(422)->assertJsonValidationErrors('paths');
    }

    public function test_a_throttled_read_or_write_answers_429_with_a_json_message(): void
    {
        $this->signIn();
        $id = auth()->id();
        // Each limiter's own counter, filled to one below its limit.
        RateLimiter::increment(md5('media-reads'.'media-reads:'.$id), 60, 239);
        RateLimiter::increment(md5('media-writes'.'media-writes:'.$id), 60, 59);

        $this->getJson($this->mediaUrl('tree'))->assertOk();
        $read = $this->getJson($this->mediaUrl('tree'))->assertStatus(429);
        $this->assertIsString($read->json('message'));
        $this->assertNotSame('', $read->json('message'));
        $this->assertNotNull($read->headers->get('Retry-After'));
        $this->assertArrayNotHasKey('trace', $read->json());

        $this->postJson($this->mediaUrl('folders'), ['parent' => 'catalog', 'name' => 'one'])->assertOk();
        $write = $this->postJson($this->mediaUrl('folders'), ['parent' => 'catalog', 'name' => 'two'])->assertStatus(429);
        $this->assertIsString($write->json('message'));
        $this->assertFalse(Storage::disk('public')->directoryExists('catalog/two'));
    }
}

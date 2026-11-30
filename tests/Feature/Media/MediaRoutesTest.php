<?php

namespace Tests\Feature\Media;

use App\Models\MediaFile;
use Database\Factories\MediaFileFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Media\Fixtures\BuildsMediaAccess;
use Tests\Feature\Media\Fixtures\Images;
use Tests\Feature\Media\Fixtures\InteractsWithMedia;
use Tests\Feature\Media\Fixtures\MediaUser;
use Tests\Feature\Media\Fixtures\Rows;
use Tests\TestCase;

class MediaRoutesTest extends TestCase
{
    use BuildsMediaAccess;
    use InteractsWithMedia;
    use RefreshDatabase;

    private const KEYS = ['media.view', 'media.upload', 'media.edit', 'media.delete'];


    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpMedia();
        Storage::disk('public')->makeDirectory('catalog/demo');
    }

    private function enable(): void
    {
        config(['media.routes.enabled' => true]);
    }

    /** @param  list<string>  $keys */
    private function signIn(array $keys = self::KEYS): \App\Models\User
    {
        $user = $this->mediaUser(array_map(fn (string $key): string => str_replace('media.', '', $key), $keys));
        $this->actingAs($user);

        return $user;
    }

    /** A cached route outlives the flag, so each endpoint checks it again when called. */
    public function test_a_mounted_route_answers_404_once_the_flag_is_off(): void
    {
        $this->enable();
        $this->signIn();
        $this->getJson($this->mediaUrl('browse?folder=catalog'))->assertOk();

        config(['media.routes.enabled' => false]);

        $this->getJson($this->mediaUrl('browse?folder=catalog'))->assertNotFound();
        $this->getJson($this->mediaUrl('tree'))->assertNotFound();
        $this->getJson($this->mediaUrl('usage'))->assertNotFound();
        $this->postJson($this->mediaUrl('folders'), ['parent' => 'catalog', 'name' => 'x'])->assertNotFound();
        $this->postJson($this->mediaUrl('upload'), ['folder' => 'catalog/demo'])->assertNotFound();
        $this->postJson($this->mediaUrl('rename'), ['path' => 'catalog/demo', 'name' => 'y'])->assertNotFound();
        $this->postJson($this->mediaUrl('move'), ['paths' => ['catalog/demo'], 'to' => 'catalog'])->assertNotFound();
        $this->deleteJson($this->mediaUrl('files'), ['paths' => ['catalog/demo']])->assertNotFound();
        $this->assertTrue(Storage::disk('public')->directoryExists('catalog/demo'));
        $this->assertFalse(Storage::disk('public')->directoryExists('catalog/x'));
    }

    public function test_a_huge_page_is_refused_not_a_server_error(): void
    {
        $this->enable();
        $this->signIn();

        foreach (['9223372036854775807', '9223372036854775808', '100001'] as $page) {
            $this->getJson($this->mediaUrl('browse?folder=catalog&page=').$page)
                ->assertStatus(422)
                ->assertJsonValidationErrors('page');
        }
        $this->getJson($this->mediaUrl('browse?folder=catalog&page=100000'))->assertOk()->assertJsonPath('files', []);
    }

    public function test_a_guest_is_refused(): void
    {
        $this->enable();

        $this->getJson($this->mediaUrl('browse?folder=catalog'))->assertUnauthorized();
        $this->postJson($this->mediaUrl('folders'), ['parent' => 'catalog', 'name' => 'x'])->assertUnauthorized();
    }

    public function test_browse_returns_the_picker_shape(): void
    {
        $this->enable();
        $this->signIn();
        $this->putFile('catalog/demo/a.png', Images::png(4, 4));
        Storage::disk('public')->makeDirectory('catalog/demo/inner');

        $this->getJson($this->mediaUrl('browse?folder=catalog/demo'))
            ->assertOk()
            ->assertJsonStructure(['folders' => [['path', 'name']], 'files' => [['path']], 'total'])
            ->assertJsonPath('total', 1)
            ->assertJsonPath('files.0.path', 'catalog/demo/a.png');

        $this->getJson($this->mediaUrl('browse?folder=catalog/missing'))->assertNotFound();
        $this->getJson($this->mediaUrl('tree'))->assertOk()->assertJsonPath('0.path', 'catalog');
        $this->getJson($this->mediaUrl('usage?paths[]=catalog/demo/a.png'))->assertOk();
    }

    public function test_upload_stores_and_returns_paths(): void
    {
        $this->enable();
        $this->signIn();

        $this->post($this->mediaUrl('upload'), [
            'folder' => 'catalog/demo',
            'files' => [Images::upload('front.png', Images::png(8, 8))],
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('paths', ['catalog/demo/front.png']);

        Storage::disk('public')->assertExists('catalog/demo/front.png');
        $this->assertSame(['catalog/demo/front.png'], MediaFile::query()->pluck('path')->all());
    }

    public function test_the_other_writes_answer_with_json(): void
    {
        $this->enable();
        $this->signIn();
        $this->putFile('catalog/demo/a.png', Images::png(4, 4));
        MediaFileFactory::new()->create(['path' => 'catalog/demo/a.png']);

        $this->postJson($this->mediaUrl('folders'), ['parent' => 'catalog', 'name' => 'Brand A'])
            ->assertOk()->assertJsonPath('path', 'catalog/Brand A');
        $this->postJson($this->mediaUrl('rename'), ['path' => 'catalog/demo/a.png', 'name' => 'b.png'])
            ->assertOk()->assertJsonPath('moved', ['catalog/demo/a.png' => 'catalog/demo/b.png']);
        $this->postJson($this->mediaUrl('move'), ['paths' => ['catalog/demo/b.png'], 'to' => 'catalog/Brand A'])
            ->assertOk()->assertJsonPath('moved', ['catalog/demo/b.png' => 'catalog/Brand A/b.png']);
        $this->deleteJson($this->mediaUrl('files'), ['paths' => ['catalog/Brand A/b.png']])->assertOk();
        Storage::disk('public')->assertMissing('catalog/Brand A/b.png');
    }

    public function test_delete_in_use_answers_422_with_usage(): void
    {
        $this->enable();
        $this->signIn();
        $this->putFile('catalog/demo/a.png', Images::png(4, 4));
        $this->putFile('catalog/demo/b.png', Images::png(4, 4));
        MediaFileFactory::new()->create(['path' => 'catalog/demo/a.png']);
        MediaFileFactory::new()->create(['path' => 'catalog/demo/b.png']);
        Rows::variant(Rows::product(), 'catalog/demo/a.png');

        $response = $this->deleteJson($this->mediaUrl('files'), ['paths' => ['catalog/demo/a.png', 'catalog/demo/b.png']])
            ->assertStatus(422)
            ->assertJsonPath('deleted', ['catalog/demo/b.png']);
        $this->assertSame(1, $response->json('usage')['catalog/demo/a.png']['total']);

        Storage::disk('public')->assertExists('catalog/demo/a.png');
        Storage::disk('public')->assertMissing('catalog/demo/b.png');
    }

    public function test_writes_answer_503_when_not_installed(): void
    {
        $this->enable();
        $this->signIn();
        Schema::drop('media_files');

        $this->postJson($this->mediaUrl('folders'), ['parent' => 'catalog', 'name' => 'x'])
            ->assertStatus(503)
            ->assertJsonPath('message', 'The media library is being updated.');
    }

    public function test_a_get_cannot_delete(): void
    {
        $this->enable();
        $this->signIn();

        $this->putFile('catalog/a.png', Images::png(2, 2));

        $this->assertContains($this->getJson($this->mediaUrl('files?paths[]=catalog/a.png'))->status(), [404, 405]);
        Storage::disk('public')->assertExists('catalog/a.png');
    }

    public function test_a_non_string_path_is_refused(): void
    {
        $this->enable();
        $this->signIn();

        $this->deleteJson($this->mediaUrl('files'), ['paths' => [['catalog/a.png']]])->assertStatus(422);
        $this->postJson($this->mediaUrl('move'), ['paths' => [['x']], 'to' => 'catalog'])->assertStatus(422);
        $this->postJson($this->mediaUrl('upload'), ['folder' => ['catalog']])->assertStatus(422);
        $this->getJson($this->mediaUrl('browse?folder[]=catalog'))->assertStatus(422);
    }

    public function test_a_user_without_the_key_is_refused_with_403(): void
    {
        $this->enable();
        $this->putFile('catalog/demo/a.png', Images::png(4, 4));
        MediaFileFactory::new()->create(['path' => 'catalog/demo/a.png']);

        $this->actingAs($this->mediaUser([], 'Pedro Reyes'));
        $this->getJson($this->mediaUrl('browse?folder=catalog'))
            ->assertForbidden();
        $this->getJson($this->mediaUrl('tree'))->assertForbidden();

        // Upload alone does not arrange folders: adding one needs media.edit.
        $this->signIn(['media.view', 'media.upload']);
        $this->getJson($this->mediaUrl('browse?folder=catalog'))->assertOk();
        $this->postJson($this->mediaUrl('folders'), ['parent' => 'catalog', 'name' => 'x'])
            ->assertForbidden();
        $this->postJson($this->mediaUrl('rename'), ['path' => 'catalog/demo/a.png', 'name' => 'b.png'])->assertForbidden();
        $this->postJson($this->mediaUrl('move'), ['paths' => ['catalog/demo/a.png'], 'to' => 'catalog'])->assertForbidden();
        $this->deleteJson($this->mediaUrl('files'), ['paths' => ['catalog/demo/a.png']])->assertForbidden();

        $this->actingAs($this->mediaUser(['view'], 'Maria Santos'));
        $this->post($this->mediaUrl('upload'), [
            'folder' => 'catalog/demo',
            'files' => [Images::upload('front.png', Images::png(8, 8))],
        ], ['Accept' => 'application/json'])->assertForbidden();

        $this->assertFalse(Storage::disk('public')->directoryExists('catalog/x'));
        Storage::disk('public')->assertExists('catalog/demo/a.png');
        Storage::disk('public')->assertMissing('catalog/demo/front.png');
        $this->assertSame(['catalog/demo/a.png'], MediaFile::query()->pluck('path')->all());
    }

    public function test_writes_are_rate_limited_at_60(): void
    {
        $this->enable();
        $this->signIn();

        for ($i = 0; $i < 60; $i++) {
            $this->postJson($this->mediaUrl('folders'), ['parent' => 'catalog', 'name' => 'n'.$i])->assertOk();
        }
        $this->postJson($this->mediaUrl('folders'), ['parent' => 'catalog', 'name' => 'last'])->assertStatus(429);
    }
}

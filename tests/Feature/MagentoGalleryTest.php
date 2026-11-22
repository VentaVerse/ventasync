<?php

namespace Tests\Feature;

use App\Extensions\ExtensionManager;
use Extensions\Magento\MagentoExtension;
use Extensions\Magento\Services\Magento\MagentoClient;
use Extensions\Magento\Services\Magento\MagentoGallery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\FakesMagento;
use Tests\TestCase;

class MagentoGalleryTest extends TestCase
{
    use FakesMagento;
    use RefreshDatabase;

    private const ROLES = ['image', 'small_image', 'thumbnail'];

    protected function setUp(): void
    {
        parent::setUp();

        $manager = $this->app->make(ExtensionManager::class);
        $manager->install('magento');
        $manager->enable('magento');
        $this->app->register(MagentoExtension::class);

        Storage::fake('public');
        foreach (['a' => 10, 'b' => 20] as $name => $size) {
            $picture = UploadedFile::fake()->image("{$name}.jpg", $size, $size);
            Storage::disk('public')->put("catalog/{$name}.jpg", file_get_contents($picture->getRealPath()));
        }
        Storage::disk('public')->put('catalog/c.webp', 'RIFF' . "\0\0\0\0" . 'WEBP');
        $this->fakeMagento();
    }

    private function sync(array $paths): array
    {
        return (new MagentoGallery(MagentoClient::forStore($this->magentoStore())))->sync('TEE-1', $paths, 'Tee');
    }

    private function token(string $path): string
    {
        return MagentoGallery::token(Storage::disk('public')->get($path));
    }

    private function entry(int $id, string $file, int $position, array $types = []): array
    {
        return ['id' => $id, 'media_type' => 'image', 'label' => 'Tee', 'position' => $position, 'disabled' => false, 'types' => $types, 'file' => $file];
    }

    private function twoOnTheStore(): void
    {
        $this->magentoAnswers['GET products/TEE-1/media'] = [
            $this->entry(11, '/v/s/' . $this->token('catalog/a.jpg') . '.jpg', 1, self::ROLES),
            $this->entry(12, '/v/s/' . $this->token('catalog/b.jpg') . '_1.jpg', 2),
        ];
    }

    public function test_the_fixture_pictures_have_different_bytes(): void
    {
        $this->assertNotSame($this->token('catalog/a.jpg'), $this->token('catalog/b.jpg'));
    }

    public function test_the_token_is_vs_and_sixteen_hex_of_the_sha1(): void
    {
        $this->assertSame('vs' . substr(sha1('abc'), 0, 16), MagentoGallery::token('abc'));
    }

    public function test_a_first_sync_uploads_each_picture_once_and_only_the_first_carries_the_roles(): void
    {
        $this->magentoAnswers['GET products/TEE-1/media'] = [];
        $this->magentoAnswers['POST products/TEE-1/media'] = '21';

        $out = $this->sync(['catalog/a.jpg', 'catalog/b.jpg', 'catalog/a.jpg']);

        $this->assertSame(['uploaded' => 2, 'kept' => 0, 'removed' => 0, 'dropped' => 0, 'error' => null], $out);
        $posts = $this->magentoCalls('POST', 'products/TEE-1/media');
        $this->assertCount(2, $posts);
        $this->assertSame(self::ROLES, $posts[0]['body']['entry']['types']);
        $this->assertSame([], $posts[1]['body']['entry']['types']);
        $this->assertSame([1, 2], array_map(fn ($c) => $c['body']['entry']['position'], $posts));
        $this->assertSame($this->token('catalog/a.jpg') . '.jpg', $posts[0]['body']['entry']['content']['name']);
        $this->assertSame($this->token('catalog/b.jpg') . '.jpg', $posts[1]['body']['entry']['content']['name']);
        $this->assertSame('image/jpeg', $posts[0]['body']['entry']['content']['type']);
        $this->assertSame(base64_encode(Storage::disk('public')->get('catalog/a.jpg')), $posts[0]['body']['entry']['content']['base64_encoded_data']);
        $this->assertSame('Tee', $posts[0]['body']['entry']['label']);
        $this->assertSame('image', $posts[0]['body']['entry']['media_type']);
        $this->assertFalse($posts[0]['body']['entry']['disabled']);
        $this->assertSame('all', $posts[0]['scope']);
    }

    public function test_a_second_sync_with_the_same_pictures_uploads_nothing(): void
    {
        $this->twoOnTheStore();

        $out = $this->sync(['catalog/a.jpg', 'catalog/b.jpg']);

        $this->assertSame(['uploaded' => 0, 'kept' => 2, 'removed' => 0, 'dropped' => 0, 'error' => null], $out);
        $this->assertCount(1, $this->magentoCalls, 'one read and nothing else');
    }

    public function test_a_reorder_moves_the_roles_and_positions_without_uploading(): void
    {
        $this->twoOnTheStore();
        $this->magentoAnswers['PUT products/TEE-1/media/11'] = '11';
        $this->magentoAnswers['PUT products/TEE-1/media/12'] = '12';

        $out = $this->sync(['catalog/b.jpg', 'catalog/a.jpg']);

        $this->assertSame(['uploaded' => 0, 'kept' => 2, 'removed' => 0, 'dropped' => 0, 'error' => null], $out);

        $puts = collect($this->magentoCalls)->where('method', 'PUT')->values();
        $this->assertSame(['products/TEE-1/media/12', 'products/TEE-1/media/11'], $puts->pluck('path')->all());
        $this->assertSame(self::ROLES, $puts[0]['body']['entry']['types']);
        $this->assertSame(1, $puts[0]['body']['entry']['position']);
        $this->assertSame('/v/s/' . $this->token('catalog/b.jpg') . '_1.jpg', $puts[0]['body']['entry']['file']);
        $this->assertSame([], $puts[1]['body']['entry']['types']);
        $this->assertSame(2, $puts[1]['body']['entry']['position']);
        $this->assertSame([], $this->magentoCalls('POST', 'products/TEE-1/media'));
    }

    public function test_pictures_not_wanted_and_duplicates_are_deleted_and_an_empty_list_touches_nothing(): void
    {
        $tokenA = $this->token('catalog/a.jpg');
        $this->magentoAnswers['GET products/TEE-1/media'] = [
            $this->entry(11, "/v/s/{$tokenA}.jpg", 1, self::ROLES),
            $this->entry(13, '/m/y/my_photo.jpg', 2),
            $this->entry(14, "/v/s/{$tokenA}_2.jpg", 3),
        ];
        $this->magentoAnswers['DELETE products/TEE-1/media/13'] = 'true';
        $this->magentoAnswers['DELETE products/TEE-1/media/14'] = 'true';

        $out = $this->sync(['catalog/a.jpg']);

        $this->assertEqualsCanonicalizing(['products/TEE-1/media/13', 'products/TEE-1/media/14'], collect($this->magentoCalls)->where('method', 'DELETE')->pluck('path')->all());
        $this->assertSame(['uploaded' => 0, 'kept' => 1, 'removed' => 2, 'dropped' => 0, 'error' => null], $out);
        $this->assertSame([], collect($this->magentoCalls)->whereIn('method', ['POST', 'PUT'])->all());

        $this->magentoCalls = [];
        $this->assertSame(['uploaded' => 0, 'kept' => 0, 'removed' => 0, 'dropped' => 0, 'error' => null], $this->sync([]));
        $this->assertSame([], $this->magentoCalls);
    }

    public function test_a_type_magento_does_not_take_and_a_missing_file_are_dropped(): void
    {
        $this->magentoAnswers['GET products/TEE-1/media'] = [];
        $this->magentoAnswers['POST products/TEE-1/media'] = '21';

        $out = $this->sync(['catalog/c.webp', 'catalog/gone.jpg', 'catalog/a.jpg']);

        $this->assertSame(2, $out['dropped']);
        $this->assertSame(1, $out['uploaded']);
        $this->assertNull($out['error']);
        $posts = $this->magentoCalls('POST', 'products/TEE-1/media');
        $this->assertCount(1, $posts);
        $this->assertSame(1, $posts[0]['body']['entry']['position']);
        $this->assertSame(self::ROLES, $posts[0]['body']['entry']['types']);
    }

    public function test_every_picture_dropped_leaves_the_gallery_alone(): void
    {
        $out = $this->sync(['catalog/c.webp', 'catalog/gone.jpg']);

        $this->assertSame(['uploaded' => 0, 'kept' => 0, 'removed' => 0, 'dropped' => 2, 'error' => null], $out);
        $this->assertSame([], $this->magentoCalls);
    }

    public function test_the_first_refused_upload_stops_and_says_why(): void
    {
        $this->magentoAnswers['GET products/TEE-1/media'] = [];
        $this->magentoAnswers['POST products/TEE-1/media'] = [400, ['message' => 'The image content is invalid. Verify the content and try again.']];

        $out = $this->sync(['catalog/a.jpg', 'catalog/b.jpg']);

        $this->assertSame('The image content is invalid. Verify the content and try again.', $out['error']);
        $this->assertSame(0, $out['uploaded']);
        $this->assertCount(1, $this->magentoCalls('POST', 'products/TEE-1/media'));
    }

    public function test_an_unreadable_gallery_stops_before_any_change(): void
    {
        $this->magentoAnswers['GET products/TEE-1/media'] = [401, ['message' => 'The consumer isn\'t authorized to access %resources.', 'parameters' => ['resources' => 'Magento_Catalog::products']]];

        $out = $this->sync(['catalog/a.jpg']);

        $this->assertNotNull($out['error']);
        $this->assertCount(1, $this->magentoCalls);
    }

    public function test_a_sku_with_a_slash_is_encoded_in_every_path(): void
    {
        $this->magentoAnswers['GET products/A%2FB/media'] = [];
        $this->magentoAnswers['POST products/A%2FB/media'] = '21';

        $out = (new MagentoGallery(MagentoClient::forStore($this->magentoStore())))->sync('A/B', ['catalog/a.jpg'], 'Tee');

        $this->assertSame(1, $out['uploaded']);
        $this->assertCount(1, $this->magentoCalls('POST', 'products/A%2FB/media'));
    }
}

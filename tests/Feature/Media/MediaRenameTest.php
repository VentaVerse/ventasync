<?php

namespace Tests\Feature\Media;

use App\Support\Media\Events\MediaMoved;
use App\Support\Media\MediaCache;
use App\Support\Media\MediaLibrary;
use Database\Factories\MediaFileFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Media\Fixtures\Images;
use Tests\Feature\Media\Fixtures\InteractsWithMedia;
use Tests\Feature\Media\Fixtures\Rows;
use Tests\TestCase;

class MediaRenameTest extends TestCase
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
    private function refusal(string $path, string $name): array
    {
        try {
            $this->library()->rename($path, $name);
        } catch (ValidationException $e) {
            return $e->errors();
        }
        $this->fail('Expected the rename to be refused.');
    }

    private function image(int $id): ?string
    {
        return DB::table('products')->where('id', $id)->value('image');
    }

    public function test_rename_a_file_keeps_its_extension_and_repoints(): void
    {
        $this->picture('catalog/demo/Front.JPG');
        $this->picture('catalog/demo/a.jpg');
        $this->picture('catalog/demo/b.jpg');
        $front = Rows::product(['image' => 'catalog/demo/Front.JPG'])->id;
        $copy = MediaCache::target('catalog/demo/Front.JPG', 200);
        $this->putFile($copy, 'x');
        Event::fake([MediaMoved::class]);

        $moves = $this->library()->rename('catalog/demo/Front.JPG', 'Back side');

        $this->assertSame(['catalog/demo/Front.JPG' => 'catalog/demo/Back side.JPG'], $moves);
        $this->assertSame('catalog/demo/Back side.JPG', $this->image($front));
        $this->assertTrue(Storage::disk('public')->exists('catalog/demo/Back side.JPG'));
        $this->assertFalse(Storage::disk('public')->exists('catalog/demo/Front.JPG'));
        $this->assertFalse(Storage::disk('public')->exists($copy));
        $this->assertSame(1, DB::table('media_files')->where('path', 'catalog/demo/Back side.JPG')->count());
        Event::assertDispatched(MediaMoved::class, fn (MediaMoved $event): bool => $event->moves === $moves && $event->userId === null);

        // A typed extension equal to the current one is dropped, not doubled.
        $this->assertSame(['catalog/demo/a.jpg' => 'catalog/demo/c.jpg'], $this->library()->rename('catalog/demo/a.jpg', 'c.JPG'));

        // Inner dots become dashes, so no double extension reaches the disk.
        $this->assertSame(['catalog/demo/b.jpg' => 'catalog/demo/a-php.jpg'], $this->library()->rename('catalog/demo/b.jpg', 'a.php.jpg'));
        $this->assertSame(['catalog/demo/a-php.jpg' => 'catalog/demo/shell-php.jpg'], $this->library()->rename('catalog/demo/a-php.jpg', 'shell.php'));
    }

    public function test_a_colon_name_can_be_renamed_out(): void
    {
        $this->picture('catalog/a :b.jpg');
        $product = Rows::product(['image' => 'catalog/a :b.jpg'])->id;

        $moves = $this->library()->rename('catalog/a :b.jpg', 'a-b');

        $this->assertSame(['catalog/a :b.jpg' => 'catalog/a-b.jpg'], $moves);
        $this->assertSame('catalog/a-b.jpg', $this->image($product));
        $this->assertTrue(Storage::disk('public')->exists('catalog/a-b.jpg'));
        $this->assertSame(['catalog/a-b.jpg'], DB::table('media_files')->pluck('path')->all());
    }

    public function test_rename_a_folder_trims_and_checks_the_rule(): void
    {
        $this->picture('catalog/Brand A/a.jpg');
        $product = Rows::product(['image' => 'catalog/Brand A/a.jpg'])->id;

        $this->assertSame(['catalog/Brand A' => 'catalog/Brand B'], $this->library()->rename('catalog/Brand A', '  Brand B  '));
        $this->assertSame('catalog/Brand B/a.jpg', $this->image($product));
        $this->assertTrue(Storage::disk('public')->exists('catalog/Brand B/a.jpg'));

        $this->assertStringStartsWith('A folder name starts with a letter or number', $this->refusal('catalog/Brand B', '.hidden')['name'][0]);
        $this->assertStringStartsWith('A folder name must be 1 to 60 characters.', $this->refusal('catalog/Brand B', '   ')['name'][0]);
        $this->assertSame(['Products is the name of a fixed folder.'], $this->refusal('catalog/Brand B', 'Products')['name']);
        $this->assertTrue(Storage::disk('public')->exists('catalog/Brand B/a.jpg'));
    }

    public function test_a_case_twin_rename_is_refused(): void
    {
        $this->picture('catalog/demo/a.jpg');
        $this->picture('catalog/demo/B.png');
        Storage::disk('public')->makeDirectory('catalog/Demo A');
        Storage::disk('public')->makeDirectory('catalog/other');

        $this->assertSame(['b.jpg already exists in that folder.'], $this->refusal('catalog/demo/a.jpg', 'b')['name']);
        $this->assertSame(['demo a already exists in that folder.'], $this->refusal('catalog/other', 'demo a')['name']);
        $this->assertTrue(Storage::disk('public')->exists('catalog/demo/a.jpg'));
        $this->assertTrue(Storage::disk('public')->directoryExists('catalog/other'));
    }

    public function test_the_root_and_fixed_folders_cannot_be_renamed(): void
    {
        Storage::disk('public')->makeDirectory('catalog/products');
        $this->putFile('brand/logo.png', Images::png(1, 1));

        $this->assertSame(['catalog cannot be renamed.'], $this->refusal('catalog', 'shop')['path']);
        $this->assertSame(['products cannot be renamed.'], $this->refusal('catalog/products', 'items')['path']);
        $this->assertSame(['logo.png cannot be renamed.'], $this->refusal('brand/logo.png', 'mark')['path']);
        $this->assertSame(['gone.jpg no longer exists.'], $this->refusal('catalog/gone.jpg', 'here')['path']);
        $this->assertTrue(Storage::disk('public')->directoryExists('catalog/products'));
        $this->assertTrue(Storage::disk('public')->exists('brand/logo.png'));
    }

    public function test_a_case_only_rename_of_itself_is_allowed(): void
    {
        $this->picture('catalog/Demo/Photo.jpg');
        $product = Rows::product(['image' => 'catalog/Demo/Photo.jpg'])->id;

        $this->assertSame(['catalog/Demo/Photo.jpg' => 'catalog/Demo/photo.jpg'], $this->library()->rename('catalog/Demo/Photo.jpg', 'photo'));
        $this->assertSame(['catalog/Demo' => 'catalog/demo'], $this->library()->rename('catalog/Demo', 'demo'));

        $this->assertSame('catalog/demo/photo.jpg', $this->image($product));
        $this->assertSame(['catalog/demo/photo.jpg'], DB::table('media_files')->pluck('path')->all());
        $this->assertSame(['catalog/demo/photo.jpg'], Storage::disk('public')->allFiles('catalog'));
    }
}

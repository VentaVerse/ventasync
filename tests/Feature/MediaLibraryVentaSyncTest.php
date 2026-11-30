<?php

namespace Tests\Feature;

use App\Models\Admin\Permission;
use App\Models\Admin\UserGroup;
use App\Models\MediaFile;
use App\Models\Setting;
use App\Models\User;
use App\Services\Media\ImageCache;
use App\Services\PermissionCatalog;
use App\Support\Media\Contracts\MediaSizes;
use App\Support\Media\MediaCache;
use App\Support\Media\MediaLibrary;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Media\Fixtures\Images;
use Tests\Feature\Media\Fixtures\Rows;
use Tests\TestCase;

/**
 * VentaSync's side of the shared media library: sizes from Settings, the Media library
 * permission row, the Master Catalog references, cache names shared with ImageCache, and the
 * product form's uploads landing in the brand folder.
 */
class MediaLibraryVentaSyncTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Storage::fake('local');
        Storage::disk('public')->makeDirectory('catalog/demo');
        ImageCache::forget();
    }

    private function userWith(array $keys): User
    {
        $group = UserGroup::create(['name' => 'Media '.uniqid('', true)]);
        $group->permissions()->sync(Permission::whereIn('key', $keys)->pluck('id')->all());

        return User::factory()->create(['user_group_id' => $group->id]);
    }

    private function viewer(): User
    {
        return $this->userWith(['view_catalog/product_image']);
    }

    private function manager(): User
    {
        return $this->userWith(['view_catalog/product_image', 'manage_catalog/product_image', 'view_catalog/product', 'manage_catalog/product']);
    }

    public function test_sizes_come_from_settings_within_their_limits(): void
    {
        Setting::singleton()->forceFill(['image_thumb_size' => 320, 'image_preview_size' => 5000, 'image_push_size' => 1200])->save();
        ImageCache::forget();

        $sizes = app(MediaSizes::class);
        $this->assertSame(320, $sizes->side('thumb'));
        $this->assertSame(ImageCache::DEFAULTS['preview'], $sizes->side('preview'), 'a size outside its limits falls back to the default');
        $this->assertSame(1200, $sizes->side('push'));
        $this->assertSame(1000000, $sizes->maxBytes('push'));
        $this->assertNull($sizes->maxBytes('thumb'));
        $this->assertSame(320, ImageCache::side(ImageCache::THUMB));
        $this->assertSame(1200, ImageCache::side(ImageCache::PUSH));
    }

    public function test_the_library_answers_to_the_media_library_row_and_adds_no_permission(): void
    {
        $catalog = app(PermissionCatalog::class);
        $keys = $catalog->keys();

        $this->assertContains('view_catalog/product_image', $keys);
        $this->assertContains('manage_catalog/product_image', $keys);
        foreach ($keys as $key) {
            $this->assertStringNotContainsString('support', $key);
            $this->assertStringNotContainsString('media_controller', $key);
        }
        $this->assertSame('Media library', $catalog->rowLabel('catalog/product_image'));
        $this->assertSame('catalog/product_image', $catalog->keyForController(\App\Support\Media\Http\MediaController::class));
        $this->assertSame('catalog/product_image', $catalog->keyForController(\App\Support\Media\Import\ImportController::class));
        $folderRoute = app('router')->getRoutes()->getByName('products.media_folder');
        $this->assertSame('catalog/product_image', $catalog->keyForRoute($folderRoute, \App\Http\Controllers\Catalog\ProductMediaFolderController::class));
    }

    public function test_a_view_tier_can_browse_but_not_change_anything(): void
    {
        Storage::disk('public')->put('catalog/demo/a.png', Images::png(4, 4));
        $this->actingAs($this->viewer());

        $this->get(route('media.index'))->assertOk()->assertSee('id="media-library-config"', false);
        $this->getJson(route('media.browse', ['folder' => 'catalog/demo']))->assertOk()->assertJsonPath('files.0.path', 'catalog/demo/a.png');
        $this->getJson(route('media.tree'))->assertOk();

        $this->post(route('media.upload'), ['folder' => 'catalog/demo', 'file' => UploadedFile::fake()->image('b.png', 5, 5)], ['Accept' => 'application/json'])->assertForbidden();
        $this->postJson(route('media.folders'), ['parent' => 'catalog', 'name' => 'New'])->assertForbidden();
        $this->postJson(route('media.rename'), ['path' => 'catalog/demo/a.png', 'name' => 'c'])->assertForbidden();
        $this->postJson(route('media.move'), ['paths' => ['catalog/demo/a.png'], 'to' => 'catalog'])->assertForbidden();
        $this->deleteJson(route('media.delete'), ['paths' => ['catalog/demo/a.png']])->assertForbidden();
        $this->postJson(route('media.import'), ['url' => 'https://example.com/a.png', 'folder' => 'catalog/demo'])->assertForbidden();
        $this->postJson(route('products.media_folder'), ['brand_id' => null])->assertForbidden();

        Storage::disk('public')->assertExists('catalog/demo/a.png');
    }

    public function test_someone_without_the_row_cannot_open_the_library(): void
    {
        $this->actingAs($this->userWith(['view_catalog/product']));

        $this->getJson(route('media.browse', ['folder' => 'catalog/demo']))->assertForbidden();
        $this->get(route('media.index'))->assertForbidden();
    }

    public function test_a_manage_tier_can_use_every_door(): void
    {
        $this->actingAs($this->manager());

        $this->get(route('media.index'))->assertOk();
        $path = $this->post(route('media.upload'), ['folder' => 'catalog/demo', 'file' => UploadedFile::fake()->image('front.png', 5, 5)], ['Accept' => 'application/json'])
            ->assertOk()->json('paths.0');
        $this->assertSame('catalog/demo/front.png', $path);
        $this->assertTrue(MediaFile::where('path', $path)->exists());

        $this->postJson(route('media.folders'), ['parent' => 'catalog', 'name' => 'Brand A'])->assertOk()->assertJsonPath('path', 'catalog/Brand A');
        $this->postJson(route('media.rename'), ['path' => $path, 'name' => 'back'])->assertOk()->assertJsonPath('path', 'catalog/demo/back.png');
        $this->postJson(route('media.move'), ['paths' => ['catalog/demo/back.png'], 'to' => 'catalog/Brand A'])->assertOk();
        $this->deleteJson(route('media.delete'), ['paths' => ['catalog/Brand A/back.png']])->assertOk();
        Storage::disk('public')->assertMissing('catalog/Brand A/back.png');
    }

    public function test_a_master_catalog_picture_refuses_delete_and_a_listing_only_one_deletes(): void
    {
        foreach (['used.png', 'listing.png'] as $name) {
            Storage::disk('public')->put('catalog/demo/'.$name, Images::png(4, 4));
        }
        $product = Rows::product(['image' => 'catalog/demo/used.png']);
        if (Schema::hasTable('ch_shopee_listings')) {
            Schema::disableForeignKeyConstraints();
            DB::table('ch_shopee_listings')->insert([
                'store_id' => 1, 'product_id' => $product->id, 'image_order' => json_encode(['catalog/demo/listing.png']),
            ]);
            Schema::enableForeignKeyConstraints();
        }

        $this->actingAs($this->manager());

        $this->deleteJson(route('media.delete'), ['paths' => ['catalog/demo/used.png']])
            ->assertStatus(422)
            ->assertJsonFragment(['uses' => [['label' => 'products', 'count' => 1]]]);
        Storage::disk('public')->assertExists('catalog/demo/used.png');

        $this->deleteJson(route('media.delete'), ['paths' => ['catalog/demo/listing.png']])->assertOk();
        Storage::disk('public')->assertMissing('catalog/demo/listing.png');
    }

    public function test_each_master_catalog_column_counts_and_follows_a_move(): void
    {
        Storage::disk('public')->put('catalog/demo/a.png', Images::png(4, 4));
        $product = Rows::product();
        $gallery = Rows::gallery($product->id, 'catalog/demo/a.png');
        $variation = Rows::variant(['product_id' => $product->id, 'image' => 'catalog/demo/a.png']);
        $brand = Rows::brand(['image' => 'catalog/demo/a.png']);
        $category = Rows::category(['image' => 'catalog/demo/a.png']);

        $usage = app(MediaLibrary::class)->usage(['catalog/demo/a.png']);
        $this->assertSame(3, $usage['catalog/demo/a.png']['total'] ?? null, 'the gallery and the Variation count once for their product, plus the brand and the category');

        Storage::disk('public')->makeDirectory('catalog/moved');
        app(MediaLibrary::class)->move(['catalog/demo/a.png'], 'catalog/moved', $this->manager());

        $this->assertSame('catalog/moved/a.png', DB::table('product_images')->where('product_image_id', $gallery)->value('image'));
        $this->assertSame('catalog/moved/a.png', DB::table('product_variations')->where('id', $variation->id)->value('image'));
        $this->assertSame('catalog/moved/a.png', DB::table('brands')->where('brand_id', $brand->id)->value('image'));
        $this->assertSame('catalog/moved/a.png', DB::table('categories')->where('category_id', $category->id)->value('image'));
    }

    public function test_cache_names_are_the_librarys_and_its_forget_clears_imagecache_copies(): void
    {
        $this->assertSame(MediaCache::target('catalog/Brand/x.png', 200), ImageCache::target('catalog/Brand/x.png', 200));
        $this->assertSame('cache/catalog/Brand/x-200x200.jpg', ImageCache::target('catalog/Brand/x.png', 200));
        $this->assertSame('cache/catalog/Brand/x-1000x1000-wabc123.jpg', ImageCache::target('catalog/Brand/x.png', 1000, 'abc123'));
        $this->assertSame(MediaCache::target('catalog/Brand/x.png', 1000, 'abc123'), ImageCache::target('catalog/Brand/x.png', 1000, 'abc123'));

        Storage::disk('public')->put('catalog/demo/a.png', Images::png(40, 40));
        $thumb = ImageCache::path('catalog/demo/a.png', ImageCache::THUMB);
        $push = ImageCache::path('catalog/demo/a.png', ImageCache::PUSH);
        $this->assertSame('cache/catalog/demo/a-200x200.jpg', $thumb);
        $this->assertNotNull(app(MediaCache::class)->existing('catalog/demo/a.png', 'thumb'), 'a copy ImageCache made is the one the library shows');
        Storage::disk('public')->put('cache/catalog/demo/a-1000x1000-w0f0f0f.jpg', 'marked');

        $this->actingAs($this->manager());
        $this->deleteJson(route('media.delete'), ['paths' => ['catalog/demo/a.png']])->assertOk();

        Storage::disk('public')->assertMissing($thumb);
        Storage::disk('public')->assertMissing($push);
        Storage::disk('public')->assertMissing('cache/catalog/demo/a-1000x1000-w0f0f0f.jpg');
    }

    public function test_the_product_form_uploads_into_the_brand_folder(): void
    {
        $brandId = DB::table('brands')->insertGetId(['name' => 'Tide Pod'], 'brand_id');
        $this->actingAs($this->manager());

        $folder = $this->postJson(route('products.media_folder'), ['brand_id' => $brandId])->assertOk()->json('folder');
        $this->assertSame('catalog/tide-pod', $folder);
        $this->assertTrue(Storage::disk('public')->directoryExists('catalog/tide-pod'));

        $path = $this->post(route('media.upload'), ['folder' => $folder, 'file' => UploadedFile::fake()->image('pack.jpg', 5, 5)], ['Accept' => 'application/json'])
            ->assertOk()->json('paths.0');
        $this->assertSame('catalog/tide-pod/pack.jpg', $path);

        Storage::disk('public')->makeDirectory('catalog/Acme');
        $acme = DB::table('brands')->insertGetId(['name' => 'acme'], 'brand_id');
        $this->postJson(route('products.media_folder'), ['brand_id' => $acme])->assertOk()->assertJsonPath('folder', 'catalog/Acme');

        $this->postJson(route('products.media_folder'), ['brand_id' => null])->assertOk()->assertJsonPath('folder', 'catalog/_no_brand_');
        $this->assertTrue(Storage::disk('public')->directoryExists('catalog/_no_brand_'));
    }

    public function test_the_edit_form_opens_the_library_at_the_products_brand_folder(): void
    {
        $brandId = DB::table('brands')->insertGetId(['name' => 'Tide Pod'], 'brand_id');
        $product = Rows::product(['brand_id' => $brandId]);
        DB::table('product_descriptions')->insert([
            'product_id' => $product->id, 'language_id' => (int) config('catalog.default_language_id'), 'name' => 'Pods',
            'description' => '', 'meta_title' => '', 'meta_description' => '', 'meta_keyword' => '', 'tag' => '',
        ]);

        $this->actingAs($this->manager())->get(route('products.edit', $product->id))
            ->assertOk()
            ->assertSee('data-folder="catalog/tide-pod"', false)
            ->assertSee('id="media-library-config"', false)
            ->assertDontSee('pim_token', false);
    }

    public function test_a_url_import_from_the_catalog_gets_a_library_row(): void
    {
        \App\Services\Media\CatalogImageImporter::resolveUsing(fn () => ['93.184.216.34']);
        \Illuminate\Support\Facades\Http::fake(['https://photos.example.com/*' => \Illuminate\Support\Facades\Http::response(Images::png(6, 6), 200)]);

        try {
            $path = app(\App\Services\Media\CatalogImageImporter::class)->fromUrl('https://photos.example.com/x/Front.png', 'catalog/new-brand');
        } finally {
            \App\Services\Media\CatalogImageImporter::resolveUsing(null);
        }

        $this->assertSame('catalog/new-brand/Front.png', $path);
        Storage::disk('public')->assertExists($path);
        $this->assertTrue(MediaFile::where('path', $path)->exists());
    }
}

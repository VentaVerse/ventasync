<?php

namespace Tests\Feature;

use App\Extensions\ExtensionManager;
use App\Models\Admin\Permission;
use App\Models\Admin\UserGroup;
use App\Models\User;
use Extensions\Magento\MagentoExtension;
use Extensions\Magento\Models\MagentoListing;
use Extensions\Magento\Models\MagentoListingLink;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Support\FakesMagento;
use Tests\TestCase;

class MagentoImportTest extends TestCase
{
    use FakesMagento;
    use RefreshDatabase;

    private int $groupSeq = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $manager = $this->app->make(ExtensionManager::class);
        $manager->install('magento');
        $manager->enable('magento');
        $this->app->register(MagentoExtension::class);
        $this->app['router']->getRoutes()->refreshNameLookups();
        $this->artisan('permissions:sync-catalog');

        $this->fakeMagento();
        $this->magentoAnswers['GET store/storeConfigs'] = [['id' => 1, 'code' => 'default', 'base_media_url' => 'https://shop.magento.test/media/', 'base_currency_code' => 'PHP', 'website_id' => 1]];
    }

    private function manager(): User
    {
        $group = UserGroup::create(['name' => 'Magento import group ' . (++$this->groupSeq)]);
        $group->permissions()->attach(Permission::whereIn('key', ['view_magento/listing', 'manage_magento/listing', 'view_magento/settings'])->pluck('id')->all());

        return User::factory()->create(['user_group_id' => $group->id]);
    }

    private function seedProduct(string $name, string $sku): int
    {
        $id = DB::table('products')->insertGetId([
            'sku' => $sku, 'quantity' => 5, 'price' => 100, 'status' => 1, 'image' => 'catalog/x.png',
            'weight' => 1, 'length' => 1, 'width' => 1, 'height' => 1, 'brand_id' => 0,
            'date_added' => now(), 'date_modified' => now(),
        ]);
        DB::table('product_descriptions')->insert([
            'product_id' => $id, 'language_id' => (int) config('catalog.default_language_id'), 'name' => $name, 'description' => '',
            'meta_title' => '', 'meta_description' => '', 'meta_keyword' => '', 'tag' => '',
        ]);

        return $id;
    }

    private function product(int $id, string $sku, array $extra = []): array
    {
        return array_merge(['id' => $id, 'sku' => $sku, 'name' => 'Item ' . $sku, 'type_id' => 'simple', 'status' => 1, 'price' => 10, 'extension_attributes' => ['stock_item' => ['qty' => 1]]], $extra);
    }

    private function productsAnswer(array $items): array
    {
        return ['items' => $items, 'total_count' => count($items)];
    }

    private function one(int $id, array $item): void
    {
        $this->magentoAnswers['GET products'] = function (array $query) use ($id, $item) {
            $f = $query['searchCriteria']['filter_groups'][0]['filters'][0] ?? [];

            return ($f['field'] ?? '') === 'entity_id' && (int) $f['value'] === $id ? $this->productsAnswer([$item]) : $this->productsAnswer([]);
        };
    }

    public function test_the_import_page_starts_blank_and_a_fetch_shows_only_what_the_catalog_lacks_saving_nothing(): void
    {
        $store = $this->magentoStore();
        $this->seedProduct('Known tee', 'TEE-1');
        $this->magentoAnswers['GET products'] = $this->productsAnswer([
            $this->product(11, 'TEE-1', ['name' => 'Known tee']),
            $this->product(12, 'CAP-9', ['name' => 'Unknown cap', 'type_id' => 'configurable', 'media_gallery_entries' => [['file' => '/c/a/cap.jpg']],
                'extension_attributes' => ['configurable_product_links' => [101, 102]]]),
        ]);

        $manager = $this->manager();
        $this->actingAs($manager)->get(route('ext.magento.products.import', ['store' => $store->id]))
            ->assertOk()->assertSee('Nothing fetched yet')->assertDontSee('Unknown cap');
        $this->assertSame([], $this->magentoCalls('GET', 'products'), 'the blank page reads nothing');

        $page = $this->actingAs($manager)->get(route('ext.magento.products.import', ['store' => $store->id, 'fetch' => 1]))->assertOk();
        $page->assertSee('CAP-9')->assertSee('Unknown cap')->assertSee('2 variations')->assertDontSee('Known tee')->assertSee('Read 2 products')
            ->assertSee('https://shop.magento.test/media/catalog/product/c/a/cap.jpg', false);

        $q = $this->magentoCalls('GET', 'products')[0]['query'];
        $groups = $q['searchCriteria']['filter_groups'];
        $this->assertSame(['type_id', 'simple,configurable', 'in'], [$groups[0]['filters'][0]['field'], $groups[0]['filters'][0]['value'], $groups[0]['filters'][0]['condition_type']]);
        $this->assertSame(['visibility', '1', 'neq'], [$groups[1]['filters'][0]['field'], (string) $groups[1]['filters'][0]['value'], $groups[1]['filters'][0]['condition_type']]);
        $this->assertSame('100', (string) $q['searchCriteria']['pageSize']);
        $this->assertStringContainsString('media_gallery_entries', $q['fields']);
        $this->assertSame(0, MagentoListing::query()->count() + MagentoListingLink::query()->count(), 'a fetch saves nothing');
    }

    public function test_importing_a_configurable_creates_the_catalog_product_with_variations_and_links_every_one(): void
    {
        $store = $this->magentoStore();
        $parent = $this->product(640, 'SHIRT', ['name' => 'Linen &amp; shirt', 'type_id' => 'configurable', 'price' => 0, 'weight' => 0.4,
            'custom_attributes' => [['attribute_code' => 'description', 'value' => '<p>Store words.</p><script>alert(1)</script>'], ['attribute_code' => 'short_description', 'value' => 'Short.']],
            'extension_attributes' => ['configurable_product_links' => [641, 642]], 'media_gallery_entries' => [['file' => '/s/h/shirt.png']]]);
        $this->one(640, $parent);
        $child = fn (int $id, string $sku, int $size, float $price, ?int $qty) => $this->product($id, $sku, [
            'price' => $price,
            'custom_attributes' => [['attribute_code' => 'color', 'value' => '5'], ['attribute_code' => 'size', 'value' => (string) $size]],
            'extension_attributes' => $qty === null ? [] : ['stock_item' => ['qty' => $qty]],
        ]);
        $this->magentoAnswers['GET configurable-products/SHIRT/children'] = [$child(641, 'SHIRT-S', 7, 260, 2), $child(642, 'SHIRT-M', 8, 270, null)];
        $this->magentoAnswers['GET stockItems/SHIRT-M'] = ['item_id' => 9, 'qty' => 3];
        $this->magentoAnswers['GET configurable-products/SHIRT/options/all'] = [['attribute_id' => 93, 'label' => 'Color'], ['attribute_id' => 140, 'label' => 'Size']];
        $this->magentoAnswers['GET products/attributes'] = function (array $query) {
            $id = (int) $query['searchCriteria']['filter_groups'][0]['filters'][0]['value'];

            return ['items' => [$id === 93
                ? ['attribute_id' => 93, 'attribute_code' => 'color', 'options' => [['label' => ' ', 'value' => ''], ['label' => 'Red', 'value' => '5']]]
                : ['attribute_id' => 140, 'attribute_code' => 'size', 'options' => [['label' => 'S', 'value' => '7'], ['label' => 'M', 'value' => '8']]]], 'total_count' => 1];
        };
        Storage::fake('public');
        Http::clearResolvedInstance(Factory::class);
        $this->app->forgetInstance(Factory::class);
        Http::fake(['93.184.216.34/*' => Http::response("\x89PNG\r\n\x1a\n" . str_repeat('x', 20), 200, ['Content-Type' => 'image/png'])]);
        $this->fakeMagento();
        $this->magentoAnswers['GET store/storeConfigs'] = [['code' => 'default', 'base_media_url' => 'https://93.184.216.34/media/']];
        $this->magentoAnswers['GET products'] = fn (array $q) => $this->productsAnswer([$parent]);

        $this->actingAs($this->manager())
            ->post(route('ext.magento.products.import_one', ['store' => $store->id]), ['ref' => 640])
            ->assertRedirect()->assertSessionHas('status');

        $product = DB::table('products')->where('sku', 'SHIRT')->first();
        $this->assertNotNull($product);
        $this->assertSame(5, (int) $product->quantity, 'a configurable carries the sum of its children');
        $this->assertEquals(260.0, (float) $product->price, 'a zero parent price falls back to the cheapest child');
        $desc = DB::table('product_descriptions')->where('product_id', $product->product_id)->first();
        $this->assertSame('Linen & shirt', $desc->name);
        $this->assertStringNotContainsString('<script', $desc->description);
        $this->assertStringContainsString('Store words.', $desc->description);
        $this->assertNotSame('', (string) $product->image, 'the gallery picture was downloaded');
        Storage::disk('public')->assertExists($product->image);
        $this->assertStringNotContainsString('could not be downloaded', (string) session('status'));

        $names = DB::table('product_variation_values as pv')->join('variation_values as vv', 'vv.variation_value_id', '=', 'pv.variation_value_id')
            ->join('variation_value_descriptions as vd', 'vd.variation_value_id', '=', 'vv.variation_value_id')
            ->where('pv.product_id', $product->product_id)->orderBy('pv.sku')->pluck('vd.name', 'pv.sku')->all();
        $this->assertSame(['SHIRT-M' => 'Red / M', 'SHIRT-S' => 'Red / S'], $names);
        $this->assertSame(3, MagentoListingLink::query()->where('store_id', $store->id)->count());
        $this->assertSame(640, (int) MagentoListingLink::query()->whereNull('product_variation_value_id')->value('magento_product_id'));
        $this->assertDatabaseHas('ch_magento_listing_links', ['product_id' => $product->product_id, 'magento_product_id' => 640, 'magento_variation_id' => 641, 'sku' => 'SHIRT-S']);
        $this->assertDatabaseHas('ch_magento_listing_links', ['product_id' => $product->product_id, 'magento_product_id' => 640, 'magento_variation_id' => 642, 'sku' => 'SHIRT-M']);
        $this->assertSame(1, count($this->magentoCalls('GET', 'stockItems/SHIRT-M')), 'a child without a stock item is read from stockItems');
    }

    public function test_an_import_says_how_many_pictures_could_not_be_downloaded(): void
    {
        $store = $this->magentoStore();
        $item = $this->product(650, 'MUG-1', ['media_gallery_entries' => [['file' => '/m/u/mug.png'], ['file' => '/m/u/gone.png']]]);
        Storage::fake('public');
        Http::clearResolvedInstance(Factory::class);
        $this->app->forgetInstance(Factory::class);
        Http::fake([
            '93.184.216.34/media/catalog/product/m/u/mug.png' => Http::response("\x89PNG\r\n\x1a\n" . str_repeat('x', 20), 200, ['Content-Type' => 'image/png']),
            '93.184.216.34/*' => Http::response('', 404),
        ]);
        $this->fakeMagento();
        $this->magentoAnswers['GET store/storeConfigs'] = [['code' => 'default', 'base_media_url' => 'https://93.184.216.34/media/']];
        $this->one(650, $item);

        $this->actingAs($this->manager())
            ->post(route('ext.magento.products.import_one', ['store' => $store->id]), ['ref' => 650])
            ->assertRedirect()->assertSessionHas('status');

        $product = DB::table('products')->where('sku', 'MUG-1')->first();
        $this->assertNotSame('', (string) $product->image);
        $this->assertSame('Imported "Item MUG-1" as Master Catalog product #' . $product->product_id . ', linked to Gear Depot. 1 picture could not be downloaded from Gear Depot; add it to the Master Catalog product.', session('status'));

        $this->one(651, $this->product(651, 'MUG-2', ['media_gallery_entries' => [['file' => '/m/u/gone.png'], ['file' => '/m/u/lost.png']]]));
        $this->actingAs($this->manager())
            ->post(route('ext.magento.products.import_selected', ['store' => $store->id]), ['refs' => [651]])
            ->assertRedirect();
        $this->assertSame('Imported 1 item into your Master Catalog. 2 pictures could not be downloaded from Gear Depot; add them to the Master Catalog products.', session('status'));
    }

    public function test_two_skus_that_read_alike_keep_their_pictures_apart(): void
    {
        $store = $this->magentoStore();
        Storage::fake('public');
        Http::clearResolvedInstance(Factory::class);
        $this->app->forgetInstance(Factory::class);
        Http::fake(['93.184.216.34/*' => Http::response("\x89PNG\r\n\x1a\n" . str_repeat('x', 20), 200, ['Content-Type' => 'image/png'])]);
        $this->fakeMagento();
        $this->magentoAnswers['GET store/storeConfigs'] = [['code' => 'default', 'base_media_url' => 'https://93.184.216.34/media/']];
        $items = [661 => $this->product(661, 'A B', ['media_gallery_entries' => [['file' => '/a/b/one.png']]]), 662 => $this->product(662, 'a-b', ['media_gallery_entries' => [['file' => '/a/b/two.png']]])];
        $this->magentoAnswers['GET products'] = fn (array $q) => $this->productsAnswer([$items[(int) $q['searchCriteria']['filter_groups'][0]['filters'][0]['value']]]);

        $this->actingAs($this->manager())
            ->post(route('ext.magento.products.import_selected', ['store' => $store->id]), ['refs' => [661, 662]])
            ->assertRedirect()->assertSessionHas('status', 'Imported 2 items into your Master Catalog.');

        $first = (string) DB::table('products')->where('sku', 'A B')->value('image');
        $second = (string) DB::table('products')->where('sku', 'a-b')->value('image');
        $this->assertNotSame('', $first);
        $this->assertNotSame($first, $second);
        Storage::disk('public')->assertExists([$first, $second]);
    }

    public function test_a_child_sku_the_catalog_holds_on_a_variation_is_refused(): void
    {
        $store = $this->magentoStore();
        $held = $this->seedProduct('Held', 'HELD-1');
        DB::table('product_variations')->insert(['product_id' => $held, 'sku' => 'SHIRT-S', 'quantity' => 1, 'absolute_price' => 0, 'status' => 1, 'sort_order' => 0]);
        $this->one(640, $this->product(640, 'SHIRT', ['type_id' => 'configurable', 'price' => 0, 'extension_attributes' => ['configurable_product_links' => [641]]]));
        $this->magentoAnswers['GET configurable-products/SHIRT/children'] = [$this->product(641, 'SHIRT-S', ['custom_attributes' => [['attribute_code' => 'size', 'value' => '7']]])];
        $this->magentoAnswers['GET configurable-products/SHIRT/options/all'] = [['attribute_id' => 140, 'label' => 'Size']];
        $this->magentoAnswers['GET products/attributes'] = ['items' => [['attribute_id' => 140, 'attribute_code' => 'size', 'options' => [['label' => 'S', 'value' => '7']]]], 'total_count' => 1];

        $this->actingAs($this->manager())
            ->post(route('ext.magento.products.import_one', ['store' => $store->id]), ['ref' => 640])
            ->assertRedirect()->assertSessionHas('error');

        $this->assertSame('Not imported: the Master Catalog already holds variation SKU SHIRT-S on product #' . $held . '. Give it another SKU on one side first.', session('error'));
        $this->assertDatabaseMissing('products', ['sku' => 'SHIRT']);
    }

    public function test_import_selected_reports_honestly_and_a_sku_the_catalog_holds_is_refused(): void
    {
        $store = $this->magentoStore();
        $held = $this->seedProduct('Held', 'HELD-1');
        $items = [21 => $this->product(21, 'HELD-1'), 22 => $this->product(22, 'NEW-2')];
        $this->magentoAnswers['GET products'] = fn (array $q) => $this->productsAnswer([$items[(int) $q['searchCriteria']['filter_groups'][0]['filters'][0]['value']]]);

        $this->actingAs($this->manager())
            ->post(route('ext.magento.products.import_selected', ['store' => $store->id]), ['refs' => [21, 22]])
            ->assertRedirect()->assertSessionHas('status');
        $this->assertStringContainsString('Imported 1 of 2', session('status'));
        $this->assertStringContainsString('#' . $held, session('status'));
        $this->assertDatabaseHas('products', ['sku' => 'NEW-2']);
        $this->assertSame(1, DB::table('products')->where('sku', 'HELD-1')->count(), 'the held SKU was not duplicated');
    }

    public function test_a_store_product_without_a_sku_is_imported_with_a_minted_one(): void
    {
        $store = $this->magentoStore();
        $this->one(640, $this->product(640, ''));

        $this->actingAs($this->manager())
            ->post(route('ext.magento.products.import_one', ['store' => $store->id]), ['ref' => 640])
            ->assertRedirect()->assertSessionHas('status');
        $this->assertDatabaseHas('products', ['sku' => 'MG-640']);
        $this->assertDatabaseHas('ch_magento_listing_links', ['store_id' => $store->id, 'magento_product_id' => 640, 'sku' => 'MG-640']);
    }

    public function test_a_store_that_does_not_answer_the_import_refuses_and_creates_nothing(): void
    {
        $store = $this->magentoStore();
        $this->magentoAnswers['GET products'] = [401, ['message' => 'The consumer isn\'t authorized to access %resources.', 'parameters' => ['resources' => 'Magento_Catalog::products']]];

        $this->actingAs($this->manager())
            ->post(route('ext.magento.products.import_one', ['store' => $store->id]), ['ref' => 640])
            ->assertRedirect()->assertSessionHas('error');
        $this->assertStringContainsString('did not answer for product 640', session('error'));
        $this->assertSame(0, DB::table('products')->count());
    }

    public function test_link_writes_the_link_and_the_listing_row_from_the_values_the_page_carried(): void
    {
        $store = $this->magentoStore();
        $pid = $this->seedProduct('Strap', 'STRAP-1');
        $this->actingAs($this->manager())
            ->post(route('ext.magento.products.link_item', ['store' => $store->id]), ['ref' => 31, 'sku' => 'STRAP-1', 'product_id' => $pid])
            ->assertRedirect()->assertSessionHas('status');
        $this->assertDatabaseHas('ch_magento_listing_links', ['store_id' => $store->id, 'product_id' => $pid, 'magento_product_id' => 31, 'sku' => 'STRAP-1']);
        $this->assertDatabaseHas('ch_magento_listings', ['store_id' => $store->id, 'product_id' => $pid]);
        $this->assertSame([], $this->magentoCalls('GET', 'products'), 'linking asks the store nothing');
    }

    public function test_a_weight_from_an_lbs_store_is_imported_as_kilograms(): void
    {
        $store = $this->magentoStore();
        $this->magentoAnswers['GET store/storeConfigs'] = [['code' => 'default', 'base_media_url' => 'https://shop.magento.test/media/', 'weight_unit' => 'lbs']];
        $items = [51 => $this->product(51, 'HEAVY-1', ['weight' => 2.20462]), 52 => $this->product(52, 'HEAVY-2', ['weight' => 1])];
        $this->magentoAnswers['GET products'] = fn (array $q) => $this->productsAnswer([$items[(int) $q['searchCriteria']['filter_groups'][0]['filters'][0]['value']]]);

        $this->actingAs($this->manager())
            ->post(route('ext.magento.products.import_selected', ['store' => $store->id]), ['refs' => [51, 52]])
            ->assertRedirect()->assertSessionHas('status');
        $this->assertEquals(1.0, (float) DB::table('products')->where('sku', 'HEAVY-1')->value('weight'));
        $this->assertEquals(0.454, (float) DB::table('products')->where('sku', 'HEAVY-2')->value('weight'));
        $this->assertLessThanOrEqual(2, count($this->magentoCalls('GET', 'store/storeConfigs')), 'the unit and the media base are read once per run, not per product');
    }
}

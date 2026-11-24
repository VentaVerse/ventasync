<?php

namespace Tests\Feature;

use App\Extensions\ExtensionManager;
use App\Models\Admin\Permission;
use App\Models\Admin\UserGroup;
use App\Models\User;
use Extensions\Magento\MagentoExtension;
use Extensions\Magento\Models\MagentoCategory;
use Extensions\Magento\Models\MagentoListing;
use Extensions\Magento\Models\MagentoListingLink;
use Extensions\Magento\Models\MagentoProductGroup;
use Extensions\Magento\Models\MagentoProductGroupProduct;
use Extensions\Magento\Models\MagentoStore;
use Extensions\Magento\Services\Magento\MagentoProductPush;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\FakesMagento;
use Tests\TestCase;

class MagentoCatalogTest extends TestCase
{
    use \Tests\Support\PutsProductsOnStores;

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

        Storage::fake('public');
        $picture = UploadedFile::fake()->image('x.jpg', 12, 12);
        Storage::disk('public')->put('catalog/x.jpg', file_get_contents($picture->getRealPath()));
        Storage::disk('public')->put('catalog/y.webp', 'RIFF' . "\0\0\0\0" . 'WEBP');

        $this->fakeMagento();
        $this->magentoAnswers['GET store/storeConfigs'] = [['id' => 1, 'code' => 'default', 'website_id' => 1, 'base_currency_code' => 'PHP', 'weight_unit' => 'kgs']];
        $this->magentoAnswers['GET products/attribute-sets/sets/list'] = ['items' => [['attribute_set_id' => 4, 'attribute_set_name' => 'Default']], 'total_count' => 1];
    }

    private function userWith(array $keys): User
    {
        $group = UserGroup::create(['name' => 'Magento catalog group ' . (++$this->groupSeq)]);
        $group->permissions()->attach(Permission::whereIn('key', $keys)->pluck('id')->all());

        return User::factory()->create(['user_group_id' => $group->id]);
    }

    private function manager(): User
    {
        return $this->userWith(['view_magento/listing', 'manage_magento/listing', 'view_magento/product_group', 'manage_magento/product_group', 'view_magento/settings']);
    }

    private function seedProduct(string $name, string $sku, int $qty = 10, float $price = 100, string $image = 'catalog/x.jpg'): int
    {
        $langId = (int) config('catalog.default_language_id');
        $id = DB::table('products')->insertGetId([
            'sku' => $sku, 'quantity' => $qty, 'price' => $price, 'status' => 1, 'image' => $image,
            'weight' => 1, 'length' => 1, 'width' => 1, 'height' => 1, 'brand_id' => 0,
            'date_added' => now()->subDay(), 'date_modified' => now()->subDay(),
        ]);
        DB::table('product_descriptions')->insert([
            'product_id' => $id, 'language_id' => $langId, 'name' => $name, 'description' => 'A fine ' . strtolower($name) . '.',
            'meta_title' => '', 'meta_description' => '', 'meta_keyword' => '', 'tag' => '',
        ]);

        return $id;
    }

    private function giveSizes(int $pid): void
    {
        $langId = (int) config('catalog.default_language_id');
        $typeId = DB::table('variation_types')->insertGetId(['type' => 'select', 'sort_order' => 0]);
        DB::table('variation_type_descriptions')->insert(['variation_type_id' => $typeId, 'language_id' => $langId, 'name' => 'Size']);
        foreach (['S', 'M'] as $i => $size) {
            $valueId = DB::table('variation_values')->insertGetId(['variation_type_id' => $typeId, 'image' => '', 'sort_order' => $i]);
            DB::table('variation_value_descriptions')->insert(['variation_value_id' => $valueId, 'language_id' => $langId, 'variation_type_id' => $typeId, 'name' => $size]);
            DB::table('product_variation_values')->insert([
                'product_variation_type_id' => 0, 'product_id' => $pid, 'variation_type_id' => $typeId, 'variation_value_id' => $valueId,
                'quantity' => 4, 'subtract_stock' => 1, 'price' => 0, 'price_prefix' => '+', 'points' => 0, 'points_prefix' => '+', 'weight' => 0, 'weight_prefix' => '+', 'sku' => 'TEE-' . $size,
            ]);
        }
    }

    private function link(MagentoStore $store, int $productId, int $magentoId, string $sku): MagentoListingLink
    {
        return MagentoListingLink::create(['store_id' => $store->id, 'product_id' => $productId, 'product_variation_value_id' => null, 'magento_product_id' => $magentoId, 'magento_variation_id' => null, 'sku' => $sku]);
    }

    private function storeAcceptsCreate(string $path = 'TEE-1', int $newId = 501): void
    {
        $this->magentoAnswers['GET products/' . $path] = [404, ['message' => 'The product that was requested doesn\'t exist. Verify the product and try again.']];
        $this->storeAcceptsSave($path, $newId);
    }

    private function storeAcceptsSave(string $path = 'TEE-1', int $id = 501): void
    {
        $this->magentoAnswers['PUT products/' . $path] = fn (array $q, array $body) => ['id' => $id] + (array) ($body['product'] ?? []);
        $this->magentoAnswers['GET products/' . $path . '/media'] = [];
        $this->magentoAnswers['POST products/' . $path . '/media'] = '21';
    }

    private function sent(string $path = 'TEE-1'): array
    {
        $puts = $this->magentoCalls('PUT', 'products/' . $path);
        $this->assertNotEmpty($puts, 'a PUT products/' . $path . ' was sent');

        return $puts[0]['body']['product'];
    }

    private function attribute(array $product, string $code): mixed
    {
        return collect($product['custom_attributes'] ?? [])->firstWhere('attribute_code', $code)['value'] ?? null;
    }

    private function pushRoute(MagentoStore $store, int $pid)
    {
        return $this->actingAs($this->manager())->post(route('ext.magento.listings.push', ['store' => $store->id, 'productId' => $pid]));
    }

    public function test_a_push_creates_the_product_by_sku_with_the_listings_category_and_price_rule(): void
    {
        $store = $this->magentoStore();
        $pid = $this->seedProduct('Tee', 'TEE-1', 7, 100);
        MagentoCategory::create(['store_id' => $store->id, 'magento_category_id' => 12, 'name' => 'Shirts', 'parent_id' => 0]);
        $group = MagentoProductGroup::create(['store_id' => $store->id, 'name' => 'Shirts']);
        MagentoProductGroupProduct::create(['magento_product_group_id' => $group->id, 'product_id' => $pid]);
        MagentoListing::create(['store_id' => $store->id, 'product_id' => $pid, 'magento_category_id' => 12, 'markup_percent' => 10]);
        $this->storeAcceptsCreate();

        $this->pushRoute($store, $pid)
            ->assertRedirect(route('ext.magento.listings.edit', ['store' => $store->id, 'productId' => $pid]))
            ->assertSessionHas('status', 'Created on Gear Depot.');

        $this->assertCount(1, $this->magentoCalls('PUT', 'products/TEE-1'));
        $put = $this->magentoCalls('PUT', 'products/TEE-1')[0];
        $this->assertSame('all', $put['scope']);
        $p = $put['body']['product'];
        $this->assertSame('TEE-1', $p['sku']);
        $this->assertSame('Tee', $p['name']);
        $this->assertSame(4, $p['attribute_set_id']);
        $this->assertSame(['simple', 4, 1, 110.0, [1]], [$p['type_id'], $p['visibility'], $p['status'], (float) $p['price'], $p['extension_attributes']['website_ids']]);
        $this->assertSame([['position' => 0, 'category_id' => '12']], $p['extension_attributes']['category_links']);
        $this->assertSame(['qty' => 7, 'is_in_stock' => true], $p['extension_attributes']['stock_item']);
        $this->assertSame('tee-tee-1', $this->attribute($p, 'url_key'));
        $this->assertStringContainsString('A fine tee.', (string) $this->attribute($p, 'description'));
        $this->assertSame('Tee', $this->attribute($p, 'meta_title'));
        foreach (['special_price', 'special_from_date', 'special_to_date', 'length', 'width', 'height'] as $never) {
            $this->assertArrayNotHasKey($never, $p);
            $this->assertNull($this->attribute($p, $never));
        }
        $this->assertSame([], array_filter($this->magentoCalls, fn ($c) => str_contains($c['path'], 'special-price')));

        $this->assertSame('default', $this->magentoCalls('GET', 'products/TEE-1')[0]['scope']);
        $this->assertCount(1, $this->magentoCalls('POST', 'products/TEE-1/media'));
        $this->assertSame(501, (int) MagentoListingLink::query()->where('product_id', $pid)->value('magento_product_id'));
        $this->assertDatabaseHas('ch_magento_listing_links', ['store_id' => $store->id, 'product_id' => $pid, 'magento_product_id' => 501, 'magento_variation_id' => null, 'sku' => 'TEE-1']);
        $listing = MagentoListing::query()->where('product_id', $pid)->first();
        $this->assertNotNull($listing->last_pushed_at);
        $this->assertSame('listing', $listing->last_push_source);
        $this->assertSame(MagentoListing::STATUS_PUBLISH, $listing->live_status);
        $this->assertSame(110.0, (float) $listing->last_push_settings['price']);
        $this->assertSame(1, $listing->last_push_settings['images']);
        $this->assertSame('created', $listing->last_push_settings['state']);
        $this->assertDatabaseHas('ch_magento_product_group_products', ['product_id' => $pid, 'sync_status' => 'pending', 'magento_product_id' => null]);
    }

    public function test_a_push_sends_the_listings_own_category_over_the_groups(): void
    {
        $store = $this->magentoStore();
        $pid = $this->seedProduct('Tee', 'TEE-1', 7, 100);
        MagentoCategory::create(['store_id' => $store->id, 'magento_category_id' => 12, 'name' => 'Shirts', 'parent_id' => 0]);
        MagentoCategory::create(['store_id' => $store->id, 'magento_category_id' => 77, 'name' => 'Tees', 'parent_id' => 0]);
        $group = MagentoProductGroup::create(['store_id' => $store->id, 'name' => 'Shirts']);
        MagentoProductGroupProduct::create(['magento_product_group_id' => $group->id, 'product_id' => $pid]);
        MagentoListing::create(['store_id' => $store->id, 'product_id' => $pid, 'magento_category_id' => 77]);
        $this->storeAcceptsCreate();

        $this->pushRoute($store, $pid)->assertRedirect()->assertSessionHas('status');

        $this->assertSame([['position' => 0, 'category_id' => '77']], $this->sent()['extension_attributes']['category_links']);
    }

    public function test_none_means_no_category_whatever_the_group_holds(): void
    {
        $store = $this->magentoStore();
        $pid = $this->seedProduct('Tee', 'TEE-1', 7, 100);
        MagentoCategory::create(['store_id' => $store->id, 'magento_category_id' => 12, 'name' => 'Shirts', 'parent_id' => 0]);
        $group = MagentoProductGroup::create(['store_id' => $store->id, 'name' => 'Shirts']);
        MagentoProductGroupProduct::create(['magento_product_group_id' => $group->id, 'product_id' => $pid]);
        $this->putEveryProductOnTheStores();

        $this->actingAs($this->manager())
            ->put(route('ext.magento.listings.update', ['store' => $store->id, 'productId' => $pid]), ['magento_category_id' => 0])
            ->assertSessionHasNoErrors();
        $this->assertNull(MagentoListing::query()->where('store_id', $store->id)->where('product_id', $pid)->value('magento_category_id'), 'None is no category');

        $this->storeAcceptsCreate();
        $this->pushRoute($store, $pid)->assertRedirect()->assertSessionHas('status');
        $this->assertArrayNotHasKey('category_links', $this->sent()['extension_attributes'], 'no category keeps what Magento holds');

        $this->magentoCalls = [];
        $out = MagentoProductPush::for($store->fresh())->push($pid, [], null, 0);
        $this->assertTrue($out['ok']);
        $this->assertSame([], $this->sent()['extension_attributes']['category_links'], 'category 0 clears');
    }

    public function test_a_second_push_finds_the_product_by_sku_and_updates_it_in_place(): void
    {
        $store = $this->magentoStore();
        $pid = $this->seedProduct('Tee', 'TEE-1');
        $this->magentoAnswers['GET products/TEE-1'] = ['id' => 501, 'sku' => 'TEE-1', 'type_id' => 'simple', 'status' => 1];
        $this->storeAcceptsSave();
        $this->putEveryProductOnTheStores();

        $this->pushRoute($store, $pid)->assertRedirect()->assertSessionHas('status', 'Updated on Gear Depot.');

        $this->assertCount(1, $this->magentoCalls('PUT', 'products/TEE-1'));
        $this->assertNull($this->attribute($this->sent(), 'url_key'), 'a merchant\'s URL key is never changed');
        $this->assertDatabaseHas('ch_magento_listing_links', ['product_id' => $pid, 'magento_product_id' => 501, 'sku' => 'TEE-1']);
        $this->assertSame('updated', MagentoListing::query()->where('product_id', $pid)->value('last_push_settings')['state']);
    }

    public function test_a_push_without_a_sku_is_refused_and_the_refusal_lands_in_the_last_sync_cell(): void
    {
        $store = $this->magentoStore();
        $pid = $this->seedProduct('Nameless', '');
        MagentoListing::create(['store_id' => $store->id, 'product_id' => $pid]);

        $this->pushRoute($store, $pid)->assertRedirect()->assertSessionHas('error');

        $this->assertSame([], array_filter($this->magentoCalls, fn ($c) => str_starts_with($c['path'], 'products/')));
        $listing = MagentoListing::query()->where('product_id', $pid)->first();
        $this->assertStringContainsString('an SKU on the Master Catalog product', $listing->last_push_error);
        $this->actingAs($this->manager())
            ->get(route('ext.magento.listings.index', ['store' => $store->id]))
            ->assertOk()->assertSee('failed:')->assertSee('an SKU on the Master Catalog product');
    }

    public function test_a_push_without_a_known_website_is_refused_in_words(): void
    {
        $store = $this->magentoStore(['website_id' => null]);
        $pid = $this->seedProduct('Tee', 'TEE-1');
        $this->magentoAnswers['GET store/storeConfigs'] = [];
        $this->storeAcceptsCreate();

        $out = MagentoProductPush::for($store)->push($pid);

        $this->assertFalse($out['ok']);
        $this->assertSame('Gear Depot did not say which website its store view belongs to. Press Check connection on the store\'s Settings, then push again.', $out['message']);
        $this->assertSame([], $this->magentoCalls('PUT', 'products/TEE-1'));
        $this->assertNull($store->fresh()->website_id);
    }

    public function test_a_website_read_from_the_store_view_is_kept_and_sent(): void
    {
        $store = $this->magentoStore(['website_id' => null]);
        $pid = $this->seedProduct('Tee', 'TEE-1');
        $this->magentoAnswers['GET store/storeConfigs'] = [['id' => 1, 'code' => 'default', 'website_id' => 3, 'weight_unit' => 'kgs']];
        $this->storeAcceptsCreate();

        $this->assertTrue(MagentoProductPush::for($store)->push($pid)['ok']);

        $this->assertSame([3], $this->sent()['extension_attributes']['website_ids']);
        $this->assertSame(3, $store->fresh()->website_id);
    }

    public function test_the_attribute_set_is_the_one_named_default_else_the_lowest_id(): void
    {
        $store = $this->magentoStore();
        $pid = $this->seedProduct('Tee', 'TEE-1');
        $this->storeAcceptsCreate();
        $this->magentoAnswers['GET products/attribute-sets/sets/list'] = ['items' => [
            ['attribute_set_id' => 3, 'attribute_set_name' => 'Shoes'],
            ['attribute_set_id' => 9, 'attribute_set_name' => 'Default'],
        ], 'total_count' => 2];

        MagentoProductPush::for($store)->push($pid);
        $this->assertSame(9, $this->sent()['attribute_set_id']);

        $this->magentoCalls = [];
        $this->magentoAnswers['GET products/attribute-sets/sets/list'] = ['items' => [
            ['attribute_set_id' => 7, 'attribute_set_name' => 'Bags'],
            ['attribute_set_id' => 5, 'attribute_set_name' => 'Shoes'],
        ], 'total_count' => 2];
        MagentoProductPush::for($store)->push($pid);
        $this->assertSame(5, $this->sent()['attribute_set_id']);
    }

    public function test_an_unreadable_attribute_set_refuses_the_push_in_magentos_words(): void
    {
        $store = $this->magentoStore();
        $pid = $this->seedProduct('Tee', 'TEE-1');
        $this->storeAcceptsCreate();
        $this->magentoAnswers['GET products/attribute-sets/sets/list'] = [401, ['message' => 'The consumer isn\'t authorized to access %resources.', 'parameters' => ['resources' => 'Magento_Catalog::sets']]];

        $out = MagentoProductPush::for($store)->push($pid);

        $this->assertFalse($out['ok']);
        $this->assertStringContainsString('The Integration is not allowed to do this', $out['message']);
        $this->assertStringContainsString('Magento_Catalog::sets', $out['message']);
        $this->assertSame([], $this->magentoCalls('PUT', 'products/TEE-1'));
    }

    public function test_a_group_push_uses_the_listings_own_price_rule_over_the_groups(): void
    {
        $store = $this->magentoStore();
        $pid = $this->seedProduct('Tee', 'TEE-1', 3, 200);
        $group = MagentoProductGroup::create(['store_id' => $store->id, 'name' => 'Shirts']);
        MagentoProductGroupProduct::create(['magento_product_group_id' => $group->id, 'product_id' => $pid]);
        MagentoListing::query()->create(['store_id' => $store->id, 'product_id' => $pid, 'markup_percent' => 20]);
        $this->storeAcceptsCreate();

        $this->actingAs($this->manager())
            ->post(route('ext.magento.listings.bulk_push', ['store' => $store->id]), ['product_ids' => [$pid]])
            ->assertRedirect()->assertSessionHas('status');

        $this->assertSame(240.0, (float) $this->sent()['price'], 'the listing\'s 20% on 200');
    }

    public function test_a_group_push_sends_the_listings_own_words_not_the_catalogs(): void
    {
        $store = $this->magentoStore();
        $pid = $this->seedProduct('Tee', 'TEE-1', 3, 200);
        $group = MagentoProductGroup::create(['store_id' => $store->id, 'name' => 'Shirts']);
        MagentoProductGroupProduct::create(['magento_product_group_id' => $group->id, 'product_id' => $pid]);
        MagentoListing::create([
            'store_id' => $store->id, 'product_id' => $pid,
            'name' => 'Store only name', 'description' => 'Store only description.',
        ]);
        $this->storeAcceptsCreate();

        $this->actingAs($this->manager())
            ->post(route('ext.magento.listings.bulk_push', ['store' => $store->id]), ['product_ids' => [$pid]])
            ->assertRedirect();

        $p = $this->sent();
        $this->assertSame('Store only name', $p['name']);
        $this->assertStringContainsString('Store only description.', (string) $this->attribute($p, 'description'));
        $this->assertStringNotContainsString('A fine tee.', (string) $this->attribute($p, 'description'));
        $this->assertSame('store-only-name-tee-1', $this->attribute($p, 'url_key'));
    }

    public function test_a_listings_own_price_is_the_start_the_rule_is_added_to_on_every_push(): void
    {
        $store = $this->magentoStore();
        $pid = $this->seedProduct('Tee', 'TEE-1', 7, 100);
        $this->storeAcceptsCreate();
        $this->putEveryProductOnTheStores();

        $this->actingAs($this->manager())
            ->put(route('ext.magento.listings.update', ['store' => $store->id, 'productId' => $pid]), ['price' => '500', 'markup_percent' => '10'])
            ->assertRedirect()->assertSessionHas('status');
        $this->assertSame(500.0, MagentoListing::query()->where('product_id', $pid)->value('price') + 0.0);

        $this->actingAs($this->manager())
            ->get(route('ext.magento.listings.edit', ['store' => $store->id, 'productId' => $pid]))
            ->assertOk()->assertSee('name="price"', false)->assertViewHas('pushPrice', 550.0);

        $this->pushRoute($store, $pid)->assertSessionHas('status');
        $this->assertSame(550.0, (float) $this->sent()['price']);

        $this->magentoCalls = [];
        $this->magentoAnswers['GET products/TEE-1'] = ['id' => 501, 'sku' => 'TEE-1', 'type_id' => 'simple'];
        $this->pushRoute($store, $pid)->assertSessionHas('status');
        $this->assertSame(550.0, (float) $this->sent()['price'], 'the rule is added to the listing\'s price again, not to the last pushed one');
    }

    public function test_a_blank_price_starts_from_the_catalog_price(): void
    {
        $store = $this->magentoStore();
        $pid = $this->seedProduct('Tee', 'TEE-1', 7, 100);
        MagentoListing::create(['store_id' => $store->id, 'product_id' => $pid, 'price' => 500, 'markup_percent' => 10]);

        $this->actingAs($this->manager())
            ->put(route('ext.magento.listings.update', ['store' => $store->id, 'productId' => $pid]), ['price' => '', 'markup_percent' => '10'])
            ->assertRedirect()->assertSessionHas('status');
        $this->assertNull(MagentoListing::query()->where('product_id', $pid)->value('price'));

        $this->storeAcceptsCreate();
        $this->pushRoute($store, $pid)->assertSessionHas('status');
        $this->assertSame(110.0, (float) $this->sent()['price']);
    }

    public function test_the_listings_own_weight_goes_up_and_no_dimensions_are_sent(): void
    {
        $store = $this->magentoStore();
        $pid = $this->seedProduct('Tee', 'TEE-1', 7, 100);
        DB::table('products')->where('product_id', $pid)->update(['weight' => 0.8, 'length' => 12, 'width' => 8, 'height' => 4]);
        $this->putEveryProductOnTheStores();

        $this->actingAs($this->manager())
            ->put(route('ext.magento.listings.update', ['store' => $store->id, 'productId' => $pid]), ['weight' => '0.4'])
            ->assertRedirect()->assertSessionHas('status');

        $this->storeAcceptsCreate();
        $this->pushRoute($store, $pid)->assertSessionHas('status');
        $p = $this->sent();
        $this->assertSame(0.4, (float) $p['weight']);
        foreach (['length', 'width', 'height', 'dimensions'] as $key) {
            $this->assertArrayNotHasKey($key, $p);
            $this->assertNull($this->attribute($p, $key));
        }
    }

    public function test_a_blank_listing_weight_follows_the_catalog(): void
    {
        $store = $this->magentoStore();
        $pid = $this->seedProduct('Tee', 'TEE-1', 7, 100);
        DB::table('products')->where('product_id', $pid)->update(['weight' => 0.8]);
        $this->storeAcceptsCreate();
        $this->putEveryProductOnTheStores();

        $this->pushRoute($store, $pid)->assertSessionHas('status');

        $this->assertSame(0.8, (float) $this->sent()['weight']);
    }

    public function test_a_store_weighing_in_pounds_gets_the_weight_converted(): void
    {
        $store = $this->magentoStore();
        $pid = $this->seedProduct('Tee', 'TEE-1', 7, 100);
        MagentoListing::create(['store_id' => $store->id, 'product_id' => $pid, 'weight' => 0.4]);
        $this->magentoAnswers['GET store/storeConfigs'] = [['id' => 1, 'code' => 'default', 'website_id' => 1, 'weight_unit' => 'lbs']];
        $this->storeAcceptsCreate();

        $this->pushRoute($store, $pid)->assertSessionHas('status');

        $this->assertSame(0.8818, (float) $this->sent()['weight']);
        $this->assertCount(1, $this->magentoCalls('GET', 'store/storeConfigs'), 'the unit is read once per push');
    }

    public function test_a_parcel_figure_below_the_floor_is_refused(): void
    {
        $store = $this->magentoStore();
        $pid = $this->seedProduct('Tee', 'TEE-1');
        $this->putEveryProductOnTheStores();
        $before = MagentoListing::query()->where('product_id', $pid)->firstOrFail()->only(['weight', 'package_length', 'price']);

        $this->actingAs($this->manager())
            ->put(route('ext.magento.listings.update', ['store' => $store->id, 'productId' => $pid]), ['weight' => '0', 'price' => '-1'])
            ->assertSessionHasErrors(['weight', 'price']);
        $this->assertSame($before, MagentoListing::query()->where('product_id', $pid)->firstOrFail()->only(['weight', 'package_length', 'price']), 'a refused save changes nothing');
    }

    public function test_a_category_id_the_store_no_longer_lists_is_refused(): void
    {
        $store = $this->magentoStore();
        $pid = $this->seedProduct('Tee', 'TEE-1');
        $user = $this->manager();
        $user->userGroup->permissions()->attach(Permission::whereIn('key', ['view_magento/listing_template', 'manage_magento/listing_template'])->pluck('id')->all());

        $this->actingAs($user)
            ->from(route('ext.magento.listing-templates.create', ['store' => $store->id]))
            ->post(route('ext.magento.listing-templates.store', ['store' => $store->id]), ['name' => 'Shirts', 'magento_category_id' => 999])
            ->assertRedirect(route('ext.magento.listing-templates.create', ['store' => $store->id]))
            ->assertSessionHasErrors('magento_category_id');
        $this->putEveryProductOnTheStores();

        $this->actingAs($user)
            ->put(route('ext.magento.listings.update', ['store' => $store->id, 'productId' => $pid]), ['magento_category_id' => 999])
            ->assertSessionHasErrors('magento_category_id');
        $this->assertNull(MagentoListing::query()->where('product_id', $pid)->value('magento_category_id'));
    }

    public function test_the_pictures_go_up_through_the_gallery_and_a_refusal_is_a_warning(): void
    {
        $store = $this->magentoStore();
        $pid = $this->seedProduct('Tee', 'TEE-1');
        $this->storeAcceptsCreate();
        $this->magentoAnswers['POST products/TEE-1/media'] = [400, ['message' => 'invalid image']];

        $out = MagentoProductPush::for($store)->push($pid);

        $this->assertTrue($out['ok']);
        $this->assertSame('created', $out['state']);
        $this->assertSame('Pictures: invalid image', $out['warning']);
        $this->assertStringStartsWith('Created on Gear Depot.', $out['message']);
        $this->assertStringContainsString('Pictures: invalid image', $out['message']);
        $upload = $this->magentoCalls('POST', 'products/TEE-1/media')[0];
        $this->assertSame('all', $upload['scope']);
        $this->assertSame(['image', 'small_image', 'thumbnail'], $upload['body']['entry']['types']);
        $this->assertSame('Tee', $upload['body']['entry']['label']);
        $this->assertSame('image/jpeg', $upload['body']['entry']['content']['type']);
        $this->assertCount(1, $out['payload']['images']);
        $this->assertStringStartsWith('cache/', $out['payload']['images'][0]);
        $this->putEveryProductOnTheStores();

        $this->pushRoute($store, $pid)->assertSessionHas('warning');

        $webp = $this->seedProduct('Cap', 'CAP-1', 3, 50, 'catalog/y.webp');
        $this->storeAcceptsCreate('CAP-1', 502);
        $out = MagentoProductPush::for($store)->push($webp);
        $this->assertTrue($out['ok']);
        $this->assertNull($out['warning']);
        $this->assertStringContainsString('1 picture was not sent: Magento takes jpg, png and gif.', $out['message']);
        $this->assertSame([], $this->magentoCalls('POST', 'products/CAP-1/media'));
    }

    public function test_an_unchanged_picture_is_not_sent_again(): void
    {
        $store = $this->magentoStore();
        $pid = $this->seedProduct('Tee', 'TEE-1');
        $this->storeAcceptsCreate();
        $first = MagentoProductPush::for($store)->push($pid);
        $token = $this->magentoCalls('POST', 'products/TEE-1/media')[0]['body']['entry']['content']['name'];
        $this->assertTrue($first['ok']);

        $this->magentoCalls = [];
        $this->magentoAnswers['GET products/TEE-1'] = ['id' => 501, 'sku' => 'TEE-1', 'type_id' => 'simple'];
        $this->magentoAnswers['GET products/TEE-1/media'] = [['id' => 11, 'file' => '/v/s/' . $token, 'position' => 1, 'types' => ['image', 'small_image', 'thumbnail'], 'disabled' => false]];

        $again = MagentoProductPush::for($store)->push($pid);

        $this->assertSame('Updated on Gear Depot.', $again['message']);
        $this->assertCount(1, $this->magentoCalls('GET', 'products/TEE-1/media'));
        $this->assertSame([], $this->magentoCalls('POST', 'products/TEE-1/media'));
    }

    public function test_a_simple_product_on_the_store_refuses_a_catalog_product_with_variations(): void
    {
        $store = $this->magentoStore();
        $pid = $this->seedProduct('Tee', 'TEE-1', 8, 100);
        $this->giveSizes($pid);
        $this->magentoAnswers['GET products/TEE-1'] = ['id' => 501, 'sku' => 'TEE-1', 'type_id' => 'simple'];
        $this->storeAcceptsSave();

        $out = MagentoProductPush::for($store)->push($pid);

        $this->assertFalse($out['ok']);
        $this->assertSame('On Gear Depot SKU TEE-1 is a simple product, but the Master Catalog product has variations. Magento cannot change a product\'s type: delete it on Gear Depot, then push again.', $out['message']);
        $this->assertStringContainsString('Magento cannot change a product\'s type', $out['message']);
        $this->assertSame([], $this->magentoCalls('PUT', 'products/TEE-1'));
    }

    public function test_a_configurable_product_on_the_store_refuses_a_catalog_product_without_variations(): void
    {
        $store = $this->magentoStore();
        $pid = $this->seedProduct('Tee', 'TEE-1');
        $this->magentoAnswers['GET products/TEE-1'] = ['id' => 501, 'sku' => 'TEE-1', 'type_id' => 'configurable'];
        $this->storeAcceptsSave();

        $out = MagentoProductPush::for($store)->push($pid);

        $this->assertFalse($out['ok']);
        $this->assertSame('On Gear Depot SKU TEE-1 is a configurable product, but the Master Catalog product has no variations. Magento cannot change a product\'s type: delete it on Gear Depot, then push again.', $out['message']);
        $this->assertSame([], $this->magentoCalls('PUT', 'products/TEE-1'));
    }

    public function test_a_store_that_cannot_say_whether_the_product_exists_changes_nothing(): void
    {
        $store = $this->magentoStore();
        $pid = $this->seedProduct('Tee', 'TEE-1');
        $this->magentoAnswers['GET products/TEE-1'] = [403, ['message' => 'Forbidden here']];
        $this->storeAcceptsSave();

        $out = MagentoProductPush::for($store)->push($pid);

        $this->assertFalse($out['ok']);
        $this->assertSame('unreachable', $out['state']);
        $this->assertSame('Gear Depot answered 403 instead of saying whether the product exists: Forbidden here', $out['message']);
        $this->assertSame([], $this->magentoCalls('PUT', 'products/TEE-1'));
    }

    public function test_a_store_product_another_catalog_product_holds_is_blocked(): void
    {
        $store = $this->magentoStore();
        $other = $this->seedProduct('Old tee', 'OLD-1');
        $pid = $this->seedProduct('Tee', 'TEE-1');
        $this->link($store, $other, 501, 'OLD-1');
        $this->magentoAnswers['GET products/TEE-1'] = ['id' => 501, 'sku' => 'TEE-1', 'type_id' => 'simple'];
        $this->storeAcceptsSave();

        $verdict = MagentoProductPush::for($store)->reconcileLink($pid);
        $this->assertSame('blocked', $verdict['state']);
        $this->assertSame('simple', $verdict['type']);
        $this->assertStringContainsString('already linked to Master Catalog product #' . $other, $verdict['message']);

        $this->assertFalse(MagentoProductPush::for($store)->push($pid)['ok']);
        $this->assertSame([], $this->magentoCalls('PUT', 'products/TEE-1'));
    }

    public function test_the_verdict_names_each_state_and_the_store_type(): void
    {
        $store = $this->magentoStore();
        $pid = $this->seedProduct('Tee', 'TEE-1');
        $push = MagentoProductPush::for($store);
        $this->magentoAnswers['GET products/TEE-1'] = [404, ['message' => 'missing']];

        $this->assertSame(['state' => 'new', 'magento_id' => null, 'sku' => null, 'type' => null, 'message' => null], $push->reconcileLink($pid));

        $this->link($store, $pid, 501, 'TEE-1');
        $this->assertSame('lost', $push->reconcileLink($pid)['state']);
        $this->assertNull(MagentoListingLink::query()->where('product_id', $pid)->first());

        $this->magentoAnswers['GET products/TEE-1'] = ['id' => 501, 'sku' => 'TEE-1', 'type_id' => 'simple'];
        $this->assertSame(['state' => 'adopted', 'magento_id' => 501, 'sku' => 'TEE-1', 'type' => 'simple', 'message' => null], $push->reconcileLink($pid));
        $this->assertSame('confirmed', $push->reconcileLink($pid)['state']);

        $this->magentoAnswers['GET products/TEE-1'] = ['id' => 777, 'sku' => 'TEE-1', 'type_id' => 'configurable'];
        $this->assertSame(['state' => 'repointed', 'magento_id' => 777, 'sku' => 'TEE-1', 'type' => 'configurable', 'message' => null], $push->reconcileLink($pid));
        $this->assertSame(777, (int) MagentoListingLink::query()->where('product_id', $pid)->value('magento_product_id'));
    }

    public function test_nothing_in_stock_goes_up_as_out_of_stock(): void
    {
        $store = $this->magentoStore();
        $pid = $this->seedProduct('Tee', 'TEE-1', -3, 100);
        $this->storeAcceptsCreate();

        MagentoProductPush::for($store)->push($pid);

        $this->assertSame(['qty' => 0, 'is_in_stock' => false], $this->sent()['extension_attributes']['stock_item']);
    }

    public function test_a_store_refusal_of_the_save_is_said_in_magentos_words_and_links_nothing(): void
    {
        $store = $this->magentoStore();
        $pid = $this->seedProduct('Tee', 'TEE-1');
        $this->storeAcceptsCreate();
        $this->magentoAnswers['PUT products/TEE-1'] = [400, ['message' => 'URL key for specified store already exists.']];

        $out = MagentoProductPush::for($store)->push($pid);

        $this->assertFalse($out['ok']);
        $this->assertSame('Magento already has another product at this web address (URL key). Change this listing\'s name, or the other product\'s URL key in Magento, then push again.', $out['message']);
        $this->assertNull(MagentoListingLink::query()->where('product_id', $pid)->first());
        $this->assertSame([], $this->magentoCalls('GET', 'products/TEE-1/media'));
    }

    public function test_a_sku_with_a_slash_and_a_space_is_encoded_in_every_path(): void
    {
        $store = $this->magentoStore();
        $pid = $this->seedProduct('Tee', 'TEE/RED 1');
        $this->storeAcceptsCreate('TEE%2FRED%201');

        $out = MagentoProductPush::for($store)->push($pid);

        $this->assertTrue($out['ok'], (string) $out['message']);
        $this->assertCount(1, $this->magentoCalls('GET', 'products/TEE%2FRED%201'));
        $this->assertCount(1, $this->magentoCalls('PUT', 'products/TEE%2FRED%201'));
        $this->assertCount(1, $this->magentoCalls('GET', 'products/TEE%2FRED%201/media'));
        $this->assertCount(1, $this->magentoCalls('POST', 'products/TEE%2FRED%201/media'));
        $this->assertSame('TEE/RED 1', $this->sent('TEE%2FRED%201')['sku']);
        $this->assertSame('tee-teered-1', $this->attribute($this->sent('TEE%2FRED%201'), 'url_key'));
    }

    public function test_the_listing_page_reads_the_store_live_and_saves_the_record_without_touching_the_catalog(): void
    {
        $store = $this->magentoStore();
        $pid = $this->seedProduct('Tee', 'TEE-1');
        $this->link($store, $pid, 501, 'TEE-1');
        $this->magentoAnswers['GET products/TEE-1'] = [
            'id' => 501, 'sku' => 'TEE-1', 'type_id' => 'simple', 'status' => 1, 'name' => 'Tee', 'price' => 110,
            'extension_attributes' => ['stock_item' => ['qty' => 7, 'is_in_stock' => true]],
            'media_gallery_entries' => [['id' => 1, 'file' => '/a.jpg'], ['id' => 2, 'file' => '/b.jpg']],
        ];
        $this->putEveryProductOnTheStores();

        $this->actingAs($this->manager())
            ->get(route('ext.magento.listings.edit', ['store' => $store->id, 'productId' => $pid]))
            ->assertOk()
            ->assertSee('Set to draft on Gear Depot')
            ->assertDontSee('On Gear Depot right now')
            ->assertViewHas('live', fn (array $live) => $live['state'] === 'found' && $live['status'] === MagentoListing::STATUS_PUBLISH
                && $live['magento_id'] === 501 && $live['price'] === 110.0 && $live['quantity'] === 7 && $live['images'] === 2
                && $live['variations'] === [] && $live['variations_read'] === true);
        $this->assertSame(MagentoListing::STATUS_PUBLISH, MagentoListing::query()->where('product_id', $pid)->value('live_status'));
        $this->assertSame('default', $this->magentoCalls('GET', 'products/TEE-1')[0]['scope']);

        $this->actingAs($this->manager())
            ->put(route('ext.magento.listings.update', ['store' => $store->id, 'productId' => $pid]), ['name' => 'Tee for the store', 'markup_percent' => 12.5])
            ->assertRedirect()->assertSessionHas('status');

        $listing = MagentoListing::query()->where('product_id', $pid)->first();
        $this->assertSame('Tee for the store', $listing->name);
        $this->assertSame(12.5, (float) $listing->markup_percent);
        $this->assertSame('Tee', DB::table('product_descriptions')->where('product_id', $pid)->value('name'));
        $this->assertSame([], $this->magentoCalls('PUT', 'products/TEE-1'));
    }

    public function test_a_disabled_store_product_reads_as_draft_and_a_missing_one_as_missing(): void
    {
        $store = $this->magentoStore();
        $pid = $this->seedProduct('Tee', 'TEE-1');
        $push = MagentoProductPush::for($store);
        $this->magentoAnswers['GET products/TEE-1'] = ['id' => 501, 'sku' => 'TEE-1', 'type_id' => 'simple', 'status' => 2, 'name' => 'Tee', 'price' => 110];

        $live = $push->read($pid);
        $this->assertSame(MagentoListing::STATUS_DRAFT, $live['status']);
        $this->assertNull($live['quantity']);
        $this->assertSame(0, $live['images']);

        $this->magentoAnswers['GET products/TEE-1'] = [404, ['message' => 'missing']];
        $this->assertSame(['missing', MagentoListing::STATUS_MISSING], [$push->read($pid)['state'], $push->read($pid)['status']]);

        $this->magentoAnswers['GET products/TEE-1'] = [403, ['message' => 'Forbidden here']];
        $this->assertSame(['unreachable', 'Forbidden here', null], [$push->read($pid)['state'], $push->read($pid)['message'], $push->read($pid)['status']]);
    }

    public function test_a_configurable_store_product_reads_its_children(): void
    {
        $store = $this->magentoStore();
        $pid = $this->seedProduct('Tee', 'TEE-1');
        $this->magentoAnswers['GET products/TEE-1'] = ['id' => 501, 'sku' => 'TEE-1', 'type_id' => 'configurable', 'status' => 1, 'name' => 'Tee', 'price' => 0,
            'extension_attributes' => ['stock_item' => ['qty' => 0, 'is_in_stock' => true]], 'media_gallery_entries' => []];
        $this->magentoAnswers['GET configurable-products/TEE-1/children'] = [
            ['id' => 601, 'sku' => 'TEE-S', 'name' => 'Tee S', 'price' => 120, 'status' => 1, 'extension_attributes' => ['stock_item' => ['qty' => 4]]],
            ['id' => 602, 'sku' => 'TEE-M', 'name' => 'Tee M', 'price' => 125, 'status' => 2],
        ];

        $live = MagentoProductPush::for($store)->read($pid);

        $this->assertSame('found', $live['state']);
        $this->assertNull($live['price']);
        $this->assertNull($live['quantity']);
        $this->assertTrue($live['variations_read']);
        $this->assertSame([
            ['sku' => 'TEE-S', 'name' => 'S', 'price' => 120.0, 'quantity' => 4, 'status' => 'publish'],
            ['sku' => 'TEE-M', 'name' => 'M', 'price' => 125.0, 'quantity' => null, 'status' => 'draft'],
        ], $live['variations']);

        $this->magentoAnswers['GET configurable-products/TEE-1/children'] = [403, ['message' => 'no']];
        $this->assertFalse(MagentoProductPush::for($store)->read($pid)['variations_read']);
    }

    public function test_bulk_draft_touches_only_the_published_and_says_what_it_skipped(): void
    {
        $store = $this->magentoStore();
        $live = $this->seedProduct('Live tee', 'TEE-1');
        $drafted = $this->seedProduct('Draft tee', 'TEE-2');
        $this->link($store, $live, 501, 'TEE-1');
        $this->link($store, $drafted, 502, 'TEE-2');
        MagentoListing::create(['store_id' => $store->id, 'product_id' => $live, 'live_status' => 'publish', 'live_checked_at' => now()]);
        MagentoListing::create(['store_id' => $store->id, 'product_id' => $drafted, 'live_status' => 'draft', 'live_checked_at' => now()]);
        $this->magentoAnswers['PUT products/TEE-1'] = ['id' => 501, 'sku' => 'TEE-1', 'status' => 2];

        $this->actingAs($this->manager())
            ->post(route('ext.magento.listings.bulk_toggle', ['store' => $store->id]), ['action' => 'draft', 'product_ids' => [$live, $drafted]])
            ->assertRedirect()->assertSessionHas('status', 'Set to draft 1 item on Gear Depot. 1 already in draft, left as is.');

        $this->assertCount(1, $this->magentoCalls('PUT', 'products/TEE-1'));
        $put = $this->magentoCalls('PUT', 'products/TEE-1')[0];
        $this->assertSame('all', $put['scope']);
        $this->assertSame(['product' => ['sku' => 'TEE-1', 'status' => 2]], $put['body']);
        $this->assertCount(0, $this->magentoCalls('PUT', 'products/TEE-2'));
        $this->assertSame('draft', MagentoListing::query()->where('product_id', $live)->value('live_status'));
    }

    public function test_publish_sends_status_one_and_a_refusal_is_recorded(): void
    {
        $store = $this->magentoStore();
        $pid = $this->seedProduct('Tee', 'TEE-1');
        $this->link($store, $pid, 501, 'TEE-1');
        $this->magentoAnswers['PUT products/TEE-1'] = ['id' => 501, 'sku' => 'TEE-1', 'status' => 1];

        $this->actingAs($this->manager())
            ->post(route('ext.magento.listings.toggle', ['store' => $store->id, 'productId' => $pid]), ['action' => 'publish'])
            ->assertRedirect()->assertSessionHas('status', 'Published on Gear Depot. Customers see it again.');
        $this->assertSame(['product' => ['sku' => 'TEE-1', 'status' => 1]], $this->magentoCalls('PUT', 'products/TEE-1')[0]['body']);
        $this->assertSame('publish', MagentoListing::query()->where('product_id', $pid)->value('live_status'));

        $this->magentoAnswers['PUT products/TEE-1'] = [400, ['message' => 'No such entity with %fieldName = %fieldValue', 'parameters' => ['fieldName' => 'sku', 'fieldValue' => 'TEE-1']]];
        $out = MagentoProductPush::for($store)->setStatus($pid, 'draft');
        $this->assertSame(['ok' => false, 'message' => 'No such entity with sku = TEE-1'], $out);

        $unlinked = $this->seedProduct('Cap', 'CAP-1');
        $this->assertSame(['ok' => false, 'message' => 'This product is not on Gear Depot.'], MagentoProductPush::for($store)->setStatus($unlinked, 'draft'));
    }

    public function test_a_product_deleted_on_the_store_is_said_plainly_and_marked_missing(): void
    {
        $store = $this->magentoStore();
        $pid = $this->seedProduct('Tee', 'TEE-1');
        $this->link($store, $pid, 501, 'TEE-1');
        MagentoListing::create(['store_id' => $store->id, 'product_id' => $pid, 'live_status' => 'publish', 'live_checked_at' => now()]);
        $this->magentoAnswers['PUT products/TEE-1'] = [400, ['message' => 'Invalid product data: %1']];
        $this->magentoAnswers['GET products/TEE-1'] = [404, ['message' => 'The product that was requested doesn\'t exist. Verify the product and try again.']];

        $this->actingAs($this->manager())
            ->post(route('ext.magento.listings.toggle', ['store' => $store->id, 'productId' => $pid]), ['action' => 'draft'])
            ->assertRedirect()->assertSessionHas('error', 'Draft failed: This product is no longer on Gear Depot. Push it to put it back.');

        $this->assertCount(1, $this->magentoCalls('PUT', 'products/TEE-1'));
        $this->assertCount(1, $this->magentoCalls('GET', 'products/TEE-1'));
        $this->assertNull(MagentoListingLink::query()->where('product_id', $pid)->first());
        $this->assertSame(MagentoListing::STATUS_MISSING, MagentoListing::query()->where('product_id', $pid)->value('live_status'));

        $this->magentoCalls = [];
        $this->assertSame(['ok' => false, 'message' => 'This product is not on Gear Depot.'], MagentoProductPush::for($store)->setStatus($pid, 'publish'));
        $this->assertSame([], $this->magentoCalls('PUT', 'products/TEE-1'), 'the dead link is not tried again');
    }

    public function test_a_refused_status_change_on_a_product_still_on_the_store_keeps_the_link(): void
    {
        $store = $this->magentoStore();
        $pid = $this->seedProduct('Tee', 'TEE-1');
        $this->link($store, $pid, 501, 'TEE-1');
        $this->magentoAnswers['PUT products/TEE-1'] = [400, ['message' => 'Invalid product data: %1']];
        $this->magentoAnswers['GET products/TEE-1'] = ['id' => 501, 'sku' => 'TEE-1', 'type_id' => 'simple', 'status' => 1];

        $this->assertSame(['ok' => false, 'message' => 'Invalid product data.'], MagentoProductPush::for($store)->setStatus($pid, 'draft'));
        $this->assertNotNull(MagentoListingLink::query()->where('product_id', $pid)->first());
    }

    public function test_failure_text_is_magentos_words(): void
    {
        $result = ['ok' => false, 'status' => 400, 'body' => ['message' => 'The "%1" attribute value is empty.', 'parameters' => ['name']]];

        $this->assertSame('The "name" attribute value is empty.', MagentoProductPush::failureText($result));
    }

    public function test_the_images_card_says_magento_receives_the_pictures(): void
    {
        $store = $this->magentoStore();
        $pid = $this->seedProduct('Tee', 'TEE-1');
        $this->magentoAnswers['GET products/TEE-1'] = [404, ['message' => 'missing']];
        $this->putEveryProductOnTheStores();

        $this->actingAs($this->manager())
            ->get(route('ext.magento.listings.edit', ['store' => $store->id, 'productId' => $pid]))
            ->assertOk()
            ->assertDontSee('fetches them from VentaSync');
    }
}

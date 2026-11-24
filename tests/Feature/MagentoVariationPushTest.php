<?php

namespace Tests\Feature;

use App\Extensions\ExtensionManager;
use App\Models\Admin\Permission;
use App\Models\Admin\UserGroup;
use App\Models\User;
use Extensions\Magento\MagentoExtension;
use Extensions\Magento\Models\MagentoListing;
use Extensions\Magento\Models\MagentoListingLink;
use Extensions\Magento\Models\MagentoProductGroup;
use Extensions\Magento\Models\MagentoProductGroupProduct;
use Extensions\Magento\Models\MagentoStore;
use Extensions\Magento\Services\Magento\MagentoListingStates;
use Extensions\Magento\Services\Magento\MagentoProductPush;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\FakesMagento;
use Tests\TestCase;

class MagentoVariationPushTest extends TestCase
{
    use \Tests\Support\PutsProductsOnStores;

    use FakesMagento;
    use RefreshDatabase;

    private const CHILD_IDS = ['TEE-1-RED-S' => 601, 'TEE-1-RED-M' => 602, 'TEE-1-RED-L' => 603];

    private const TEE = ['TEE-1-RED-S' => ['Color' => 'Red', 'Size' => 'S'], 'TEE-1-RED-M' => ['Color' => 'Red', 'Size' => 'M']];

    private int $groupSeq = 0;

    private array $types = [];

    private array $values = [];

    private array $povs = [];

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
        $other = UploadedFile::fake()->image('v.jpg', 20, 20);
        Storage::disk('public')->put('catalog/v.jpg', file_get_contents($other->getRealPath()));

        $this->fakeMagento();
        $this->magentoAnswers['GET store/storeConfigs'] = [['id' => 1, 'code' => 'default', 'website_id' => 1, 'base_currency_code' => 'PHP', 'weight_unit' => 'kgs']];
        $this->magentoAnswers['GET products/attribute-sets/sets/list'] = ['items' => [['attribute_set_id' => 4, 'attribute_set_name' => 'Default']], 'total_count' => 1];
        $this->magentoAnswers['GET products/attribute-sets/4/attributes'] = [['attribute_code' => 'name'], ['attribute_code' => 'color'], ['attribute_code' => 'size']];
        $this->magentoAnswers['GET products/attributes/color'] = $this->dropdown('color', 93, 'Color');
        $this->magentoAnswers['GET products/attributes/size'] = $this->dropdown('size', 140, 'Size');
        $this->magentoAnswers['GET products/attributes/color/options'] = [['label' => ' ', 'value' => ''], ['label' => 'Red', 'value' => '5']];
        $this->magentoAnswers['GET products/attributes/size/options'] = [['label' => 'S', 'value' => '7'], ['label' => 'M', 'value' => '8']];
    }

    private function userWith(array $keys): User
    {
        $group = UserGroup::create(['name' => 'Magento variation group ' . (++$this->groupSeq)]);
        $group->permissions()->attach(Permission::whereIn('key', $keys)->pluck('id')->all());

        return User::factory()->create(['user_group_id' => $group->id]);
    }

    private function manager(): User
    {
        return $this->userWith(['view_magento/listing', 'manage_magento/listing', 'view_magento/product_group', 'manage_magento/product_group', 'view_magento/settings']);
    }

    private function dropdown(string $code, int $id, string $label): array
    {
        return ['attribute_id' => $id, 'attribute_code' => $code, 'frontend_input' => 'select', 'scope' => 'global',
            'is_user_defined' => true, 'default_frontend_label' => $label, 'apply_to' => ['simple', 'virtual', 'configurable']];
    }

    private function seedProduct(string $name, string $sku, int $qty = 10, float $price = 100): int
    {
        $langId = (int) config('catalog.default_language_id');
        $id = DB::table('products')->insertGetId([
            'sku' => $sku, 'quantity' => $qty, 'price' => $price, 'status' => 1, 'image' => 'catalog/x.jpg',
            'weight' => 0.4, 'length' => 1, 'width' => 1, 'height' => 1, 'brand_id' => 0,
            'date_added' => now()->subDay(), 'date_modified' => now()->subDay(),
        ]);
        DB::table('product_descriptions')->insert([
            'product_id' => $id, 'language_id' => $langId, 'name' => $name, 'description' => 'A fine ' . strtolower($name) . '.',
            'meta_title' => '', 'meta_description' => '', 'meta_keyword' => '', 'tag' => '',
        ]);

        return $id;
    }

    private function pov(int $pid, string $type, string $label, string $sku = ''): int
    {
        $langId = (int) config('catalog.default_language_id');
        if (! isset($this->types[$type])) {
            $this->types[$type] = DB::table('variation_types')->insertGetId(['type' => 'select', 'sort_order' => count($this->types)]);
            DB::table('variation_type_descriptions')->insert(['variation_type_id' => $this->types[$type], 'language_id' => $langId, 'name' => $type]);
        }
        $typeId = $this->types[$type];
        if (! isset($this->values[$type][$label])) {
            $this->values[$type][$label] = DB::table('variation_values')->insertGetId(['variation_type_id' => $typeId, 'image' => '', 'sort_order' => 0]);
            DB::table('variation_value_descriptions')->insert(['variation_value_id' => $this->values[$type][$label], 'language_id' => $langId, 'variation_type_id' => $typeId, 'name' => $label]);
        }
        if (! isset($this->povs[$pid][$type][$label])) {
            $this->povs[$pid][$type][$label] = DB::table('product_variation_values')->insertGetId([
                'product_variation_type_id' => 0, 'product_id' => $pid, 'variation_type_id' => $typeId, 'variation_value_id' => $this->values[$type][$label],
                'quantity' => 4, 'subtract_stock' => 1, 'price' => 0, 'price_prefix' => '+', 'points' => 0, 'points_prefix' => '+', 'weight' => 0, 'weight_prefix' => '+', 'sku' => $sku,
            ]);
        }

        return $this->povs[$pid][$type][$label];
    }

    private function seedTee(array $combos = self::TEE, array $images = []): int
    {
        $pid = $this->seedProduct('Tee', 'TEE-1');
        $i = 0;
        foreach ($combos as $sku => $values) {
            $comboId = DB::table('product_variations')->insertGetId([
                'product_id' => $pid, 'sku' => $sku, 'quantity' => 3 + $i, 'absolute_price' => 130 + $i, 'status' => 1, 'sort_order' => $i,
                'image' => $images[$sku] ?? null,
            ]);
            foreach ($values as $type => $label) {
                DB::table('product_variation_parts')->insert(['product_variation_id' => $comboId, 'product_variation_value_id' => $this->pov($pid, $type, $label)]);
            }
            $i++;
        }

        return $pid;
    }

    private function storeTakesChildren(array $skus): void
    {
        foreach ($skus as $sku) {
            $id = self::CHILD_IDS[$sku] ?? 699;
            $this->magentoAnswers['GET products/' . $sku] ??= [404, ['message' => 'The product that was requested doesn\'t exist. Verify the product and try again.']];
            $this->magentoAnswers['PUT products/' . $sku] ??= fn (array $q, array $body) => ['id' => $id] + (array) ($body['product'] ?? []);
        }
        $this->magentoAnswers['PUT products/TEE-1'] ??= fn (array $q, array $body) => ['id' => 501] + (array) ($body['product'] ?? []);
        $this->magentoAnswers['GET products/TEE-1/media'] ??= [];
        $this->magentoAnswers['POST products/TEE-1/media'] ??= '21';
        $this->magentoAnswers['POST configurable-products/TEE-1/options'] ??= '1';
        $this->magentoAnswers['POST configurable-products/TEE-1/child'] ??= 'true';
    }

    private function storeTakesNewTee(): void
    {
        $this->magentoAnswers['GET products/TEE-1'] = [404, ['message' => 'The product that was requested doesn\'t exist. Verify the product and try again.']];
        $this->magentoAnswers['GET configurable-products/TEE-1/children'] = [];
        $this->magentoAnswers['GET configurable-products/TEE-1/options/all'] = [];
        $this->storeTakesChildren(array_keys(self::CHILD_IDS));
    }

    private function storeHoldsTee(MagentoStore $store, int $pid, array $children, array $optionIds = [93 => 'Color', 140 => 'Size']): void
    {
        $this->magentoAnswers['GET products/TEE-1'] = ['id' => 501, 'sku' => 'TEE-1', 'type_id' => 'configurable', 'status' => 1, 'name' => 'Tee'];
        MagentoListingLink::create(['store_id' => $store->id, 'product_id' => $pid, 'product_variation_value_id' => null, 'magento_product_id' => 501, 'magento_variation_id' => null, 'sku' => 'TEE-1']);
        $rows = [];
        foreach ($children as $sku => $status) {
            [, , $color, $size] = explode('-', $sku);
            $rows[] = ['id' => self::CHILD_IDS[$sku], 'sku' => $sku, 'name' => 'Tee ' . ucfirst(strtolower($color)) . ' / ' . $size, 'status' => $status, 'type_id' => 'simple'];
        }
        $this->magentoAnswers['GET configurable-products/TEE-1/children'] = $rows;
        $options = [];
        foreach ($optionIds as $id => $label) {
            $options[] = ['id' => $id + 1000, 'attribute_id' => (string) $id, 'label' => $label, 'position' => count($options), 'values' => []];
        }
        $this->magentoAnswers['GET configurable-products/TEE-1/options/all'] = $options;
        $this->storeTakesChildren(array_keys(self::CHILD_IDS));
    }

    private function switchOff(MagentoStore $store, int $pid, string $sku): void
    {
        DB::table('ch_listing_variation_offs')->insert([
            'channel' => 'magento', 'store_id' => $store->id, 'product_id' => $pid, 'sku' => strtolower($sku),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function child(string $sku): array
    {
        $puts = $this->magentoCalls('PUT', 'products/' . $sku);
        $this->assertNotEmpty($puts, 'a PUT products/' . $sku . ' was sent');

        return $puts[0]['body']['product'];
    }

    private function attribute(array $product, string $code): mixed
    {
        return collect($product['custom_attributes'] ?? [])->firstWhere('attribute_code', $code)['value'] ?? null;
    }

    private function writes(): array
    {
        return array_values(array_filter($this->magentoCalls, fn ($c) => $c['method'] !== 'GET'));
    }

    private function callIndex(string $method, string $path): int
    {
        foreach ($this->magentoCalls as $i => $c) {
            if ($c['method'] === $method && $c['path'] === $path) {
                return $i;
            }
        }
        $this->fail($method . ' ' . $path . ' was not sent');
    }

    private function pushRoute(MagentoStore $store, int $pid)
    {
        $this->putEveryProductOnTheStores();

        return $this->actingAs($this->manager())->post(route('ext.magento.listings.push', ['store' => $store->id, 'productId' => $pid]));
    }

    public function test_a_product_with_variations_goes_up_as_a_configurable_with_one_hidden_simple_child_each(): void
    {
        $store = $this->magentoStore();
        $pid = $this->seedTee();
        $this->storeTakesNewTee();

        $out = MagentoProductPush::for($store)->push($pid);

        $this->assertTrue($out['ok'], $out['message']);
        $this->assertSame(['created', 501, 2, null], [$out['state'], $out['magento_id'], $out['variations'], $out['switched']]);
        $child = $this->magentoCalls('PUT', 'products/TEE-1-RED-S')[0]['body']['product'];
        $this->assertSame(['simple', 1, 'Tee Red / S'], [$child['type_id'], $child['visibility'], $child['name']]);
        $this->assertEqualsCanonicalizing([['attribute_code' => 'color', 'value' => '5'], ['attribute_code' => 'size', 'value' => '7']],
            collect($child['custom_attributes'])->whereIn('attribute_code', ['color', 'size'])->values()->all());
        $this->assertSame(['TEE-1-RED-S', 4, 1, 130.0, 0.4, [1]], [$child['sku'], $child['attribute_set_id'], $child['status'], (float) $child['price'], (float) $child['weight'], $child['extension_attributes']['website_ids']]);
        $this->assertSame(['qty' => 3, 'is_in_stock' => true], $child['extension_attributes']['stock_item']);
        $this->assertSame('tee-red-s-tee-1-red-s', $this->attribute($child, 'url_key'));
        $this->assertSame('all', $this->magentoCalls('PUT', 'products/TEE-1-RED-S')[0]['scope']);
        $this->assertSame('8', $this->attribute($this->child('TEE-1-RED-M'), 'size'));
        $this->assertSame(131.0, (float) $this->child('TEE-1-RED-M')['price']);

        $parent = $this->magentoCalls('PUT', 'products/TEE-1')[0]['body']['product'];
        $this->assertSame('configurable', $parent['type_id']);
        $this->assertArrayNotHasKey('price', $parent);
        $this->assertArrayNotHasKey('weight', $parent);
        $this->assertSame(['is_in_stock' => true], $parent['extension_attributes']['stock_item']);
        $this->assertSame('tee-tee-1', $this->attribute($parent, 'url_key'));

        $options = $this->magentoCalls('POST', 'configurable-products/TEE-1/options');
        $this->assertSame(['93', '140'], array_map(fn ($c) => (string) $c['body']['option']['attribute_id'], $options));
        $this->assertSame(['attribute_id' => '93', 'label' => 'Color', 'position' => 0, 'is_use_default' => true, 'values' => [['value_index' => 5]]], $options[0]['body']['option']);
        $this->assertSame([['value_index' => 7], ['value_index' => 8]], $options[1]['body']['option']['values']);
        $this->assertSame(['TEE-1-RED-S', 'TEE-1-RED-M'], array_map(fn ($c) => $c['body']['childSku'], $this->magentoCalls('POST', 'configurable-products/TEE-1/child')));

        $this->assertLessThan($this->callIndex('PUT', 'products/TEE-1'), $this->callIndex('PUT', 'products/TEE-1-RED-M'), 'children are saved before the parent');
        $this->assertLessThan($this->callIndex('POST', 'configurable-products/TEE-1/options'), $this->callIndex('PUT', 'products/TEE-1'));
        $this->assertLessThan($this->callIndex('POST', 'configurable-products/TEE-1/child'), $this->callIndex('POST', 'configurable-products/TEE-1/options'));
        $this->assertSame([], $this->magentoCalls('GET', 'configurable-products/TEE-1/children'), 'a new parent holds nothing to read');
        $this->assertSame([], array_values(array_filter($this->magentoCalls, fn ($c) => str_contains($c['path'], 'special-price'))));

        $this->assertSame(2, MagentoListingLink::query()->whereNotNull('product_variation_value_id')->whereNotNull('magento_variation_id')->count());
        $this->assertDatabaseHas('ch_magento_listing_links', ['product_id' => $pid, 'product_variation_value_id' => null, 'magento_product_id' => 501, 'sku' => 'TEE-1']);
        $this->assertDatabaseHas('ch_magento_listing_links', ['product_id' => $pid, 'magento_product_id' => 501, 'magento_variation_id' => 602, 'sku' => 'TEE-1-RED-M']);
        $this->assertSame('Created on Gear Depot. 2 variations sent.', $out['message']);
        $this->assertStringContainsString('2 variations sent.', $out['message']);
    }

    public function test_a_combination_without_its_own_price_goes_up_at_the_products_price(): void
    {
        $store = $this->magentoStore();
        $pid = $this->seedTee();
        DB::table('product_variations')->where('product_id', $pid)->where('sku', 'TEE-1-RED-M')->update(['absolute_price' => 0]);
        $this->storeTakesNewTee();

        $out = MagentoProductPush::for($store)->push($pid);

        $this->assertTrue($out['ok'], $out['message']);
        $this->assertSame(100.0, (float) $this->child('TEE-1-RED-M')['price']);
        $this->assertSame(130.0, (float) $this->child('TEE-1-RED-S')['price']);
    }

    public function test_an_update_adds_only_the_missing_options_and_children(): void
    {
        $store = $this->magentoStore();
        $pid = $this->seedTee();
        $this->storeHoldsTee($store, $pid, ['TEE-1-RED-S' => 1]);

        $out = MagentoProductPush::for($store)->push($pid);

        $this->assertTrue($out['ok'], $out['message']);
        $this->assertSame('Updated on Gear Depot. 2 variations sent.', $out['message']);
        $this->assertSame([], $this->magentoCalls('POST', 'configurable-products/TEE-1/options'));
        $this->assertSame(['TEE-1-RED-M'], array_map(fn ($c) => $c['body']['childSku'], $this->magentoCalls('POST', 'configurable-products/TEE-1/child')));
        $this->assertSame([], $this->magentoCalls('GET', 'products/TEE-1-RED-S'), 'a held child is known from the children list');
        $this->assertCount(1, $this->magentoCalls('GET', 'products/TEE-1-RED-M'));
        $this->assertNull($this->attribute($this->child('TEE-1-RED-S'), 'url_key'));
        $this->assertSame('tee-red-m-tee-1-red-m', $this->attribute($this->child('TEE-1-RED-M'), 'url_key'));
        $this->assertNull($this->attribute($this->child('TEE-1'), 'url_key'), 'the parent\'s URL key stays the merchant\'s');
        $this->assertSame(2, MagentoListingLink::query()->where('product_id', $pid)->whereNotNull('product_variation_value_id')->count());
        $this->assertDatabaseHas('ch_magento_listing_links', ['product_id' => $pid, 'magento_variation_id' => 601, 'sku' => 'TEE-1-RED-S']);
    }

    public function test_a_renamed_value_saves_the_child_with_the_new_option_and_keeps_its_link(): void
    {
        $store = $this->magentoStore();
        $pid = $this->seedTee(['TEE-1-RED-S' => ['Color' => 'Red', 'Size' => 'Small'], 'TEE-1-RED-M' => ['Color' => 'Red', 'Size' => 'M']]);
        $this->storeHoldsTee($store, $pid, ['TEE-1-RED-S' => 1, 'TEE-1-RED-M' => 1]);
        $link = MagentoListingLink::create(['store_id' => $store->id, 'product_id' => $pid, 'product_variation_value_id' => $this->povs[$pid]['Color']['Red'], 'magento_product_id' => 501, 'magento_variation_id' => 601, 'sku' => 'TEE-1-RED-S']);
        $made = false;
        $this->magentoAnswers['GET products/attributes/size/options'] = function () use (&$made) {
            $rows = [['label' => 'S', 'value' => '7'], ['label' => 'M', 'value' => '8']];

            return $made ? array_merge($rows, [['label' => 'Small', 'value' => '9']]) : $rows;
        };
        $this->magentoAnswers['POST products/attributes/size/options'] = function () use (&$made) {
            $made = true;

            return 'id_9';
        };

        $out = MagentoProductPush::for($store)->push($pid);

        $this->assertTrue($out['ok'], $out['message']);
        $this->assertSame(['Small'], array_map(fn ($c) => $c['body']['option']['label'], $this->magentoCalls('POST', 'products/attributes/size/options')));
        $this->assertSame('9', $this->attribute($this->child('TEE-1-RED-S'), 'size'));
        $this->assertSame('Tee Red / Small', $this->child('TEE-1-RED-S')['name']);
        $this->assertSame([], $this->magentoCalls('POST', 'configurable-products/TEE-1/child'), 'the same child, never attached again');
        $kept = MagentoListingLink::query()->find($link->id);
        $this->assertNotNull($kept, 'the link row is kept');
        $this->assertSame([601, 'TEE-1-RED-S'], [(int) $kept->magento_variation_id, $kept->sku]);
        $this->assertSame(1, MagentoListingLink::query()->where('product_id', $pid)->where('magento_variation_id', 601)->count());
    }

    public function test_a_changed_set_of_types_refuses_and_sends_nothing_to_the_product(): void
    {
        $store = $this->magentoStore();
        $pid = $this->seedTee();
        $this->storeHoldsTee($store, $pid, ['TEE-1-RED-S' => 1], [93 => 'Color']);

        $out = MagentoProductPush::for($store)->push($pid);

        $this->assertFalse($out['ok']);
        $this->assertSame('On Gear Depot this product\'s variations are by Color, but the Master Catalog now has Color and Size. Magento cannot change them on a live product: delete it on Gear Depot, then push again.', $out['message']);
        $this->assertStringContainsString('Magento cannot change them on a live product', $out['message']);
        $this->assertSame([], collect($this->magentoCalls)->where('method', 'PUT')->all());
        $this->assertSame([], $this->writes(), 'not even an attribute is touched');

        $this->magentoCalls = [];
        $this->magentoAnswers['GET configurable-products/TEE-1/options/all'] = [
            ['id' => 1, 'attribute_id' => '93', 'label' => 'Color'], ['id' => 2, 'attribute_id' => '150', 'label' => 'Fit'],
        ];

        $out = MagentoProductPush::for($store)->push($pid);

        $this->assertFalse($out['ok']);
        $this->assertSame('On Gear Depot this product\'s variations are by Color and Fit, but the Master Catalog now has Color and Size. Magento cannot change them on a live product: delete it on Gear Depot, then push again.', $out['message']);
        $this->assertSame([], $this->writes());
    }

    public function test_a_renamed_type_refuses_before_any_attribute_is_made(): void
    {
        $store = $this->magentoStore();
        $pid = $this->seedTee(['TEE-1-RED-S' => ['Color' => 'Red', 'Fit' => 'S'], 'TEE-1-RED-M' => ['Color' => 'Red', 'Fit' => 'M']]);
        $this->storeHoldsTee($store, $pid, ['TEE-1-RED-S' => 1, 'TEE-1-RED-M' => 1]);
        $this->magentoAnswers['GET products/attributes/fit'] = [404, ['message' => 'The attribute with a "%1" attributeCode doesn\'t exist.', 'parameters' => ['fit']]];
        $this->magentoAnswers['GET products/attributes'] = ['items' => [], 'total_count' => 0];
        $this->magentoAnswers['POST products/attributes'] = fn (array $q, array $body) => ['attribute_id' => 160] + $body['attribute'];
        $this->magentoAnswers['GET products/attribute-sets/groups/list'] = ['items' => [['attribute_group_id' => 7, 'attribute_group_name' => 'Product Details']]];
        $this->magentoAnswers['POST products/attribute-sets/attributes'] = '99';
        $this->magentoAnswers['GET products/attributes/fit/options'] = [];
        $this->magentoAnswers['POST products/attributes/fit/options'] = 'id';

        $out = MagentoProductPush::for($store)->push($pid);

        $this->assertFalse($out['ok']);
        $this->assertSame('On Gear Depot this product\'s variations are by Color and Size, but the Master Catalog now has Color and Fit. Magento cannot change them on a live product: delete it on Gear Depot, then push again.', $out['message']);
        $this->assertSame([], $this->writes(), 'no attribute, set membership or value is made on the merchant\'s store');
    }

    public function test_variations_of_two_types_that_are_not_combined_are_refused(): void
    {
        $store = $this->magentoStore();
        $pid = $this->seedProduct('Tee', 'TEE-1');
        $this->pov($pid, 'Color', 'Red', 'TEE-1-RED');
        $this->pov($pid, 'Size', 'S', 'TEE-1-S');
        $this->storeTakesNewTee();

        $this->pushRoute($store, $pid)->assertRedirect()->assertSessionHas('error');

        $message = 'Magento needs every variation to name a value for each type. This product has Color and Size variations that are not combined; combine them in the Master Catalog.';
        $this->assertSame('Push failed: ' . $message, session('error'));
        $this->assertSame($message, MagentoListing::query()->where('product_id', $pid)->value('last_push_error'));
        $this->assertSame([], $this->writes());
        $this->assertSame([], MagentoListingLink::query()->where('product_id', $pid)->get()->all());
    }

    public function test_two_variations_with_the_same_values_are_refused(): void
    {
        $store = $this->magentoStore();
        $pid = $this->seedTee(['TEE-1-A' => ['Color' => 'Red', 'Size' => 'S'], 'TEE-1-B' => ['Color' => 'Red', 'Size' => 'S']]);
        $this->storeTakesNewTee();

        $out = MagentoProductPush::for($store)->push($pid);

        $this->assertFalse($out['ok']);
        $this->assertSame('Two variations, TEE-1-A and TEE-1-B, have the same values (Red / S); Magento cannot tell them apart.', $out['message']);
        $this->assertSame([], $this->writes());
    }

    public function test_a_variation_without_a_value_for_one_of_the_types_is_refused(): void
    {
        $store = $this->magentoStore();
        $pid = $this->seedTee(['TEE-1-RED-S' => ['Color' => 'Red', 'Size' => 'S'], 'TEE-1-RED' => ['Color' => 'Red']]);
        $this->storeTakesNewTee();

        $out = MagentoProductPush::for($store)->push($pid);

        $this->assertFalse($out['ok']);
        $this->assertSame('Variation TEE-1-RED has no Size value. Magento needs every variation to name a value for each type; give it one in the Master Catalog.', $out['message']);
        $this->assertSame([], $this->writes());
    }

    public function test_a_combination_without_its_own_sku_is_refused_before_anything_is_sent(): void
    {
        $store = $this->magentoStore();
        $pid = $this->seedTee(['TEE-1-RED-S' => ['Color' => 'Red', 'Size' => 'S'], '' => ['Color' => 'Red', 'Size' => 'M']]);
        $this->storeTakesNewTee();

        $out = MagentoProductPush::for($store)->push($pid);

        $this->assertFalse($out['ok']);
        $this->assertSame('Variation Red / M has no SKU. Give it one in the Master Catalog, then push again.', $out['message']);
        $this->assertSame([], $this->writes());
        $this->assertSame([], array_values(array_filter($this->magentoCalls, fn ($c) => str_contains($c['path'], 'TEE-1-'))));
        $this->assertSame([], MagentoListingLink::query()->where('product_id', $pid)->get()->all());
    }

    public function test_a_variation_of_one_type_without_its_own_sku_is_refused(): void
    {
        $store = $this->magentoStore();
        $pid = $this->seedProduct('Tee', 'TEE-1');
        $this->pov($pid, 'Size', 'S', 'TEE-1-S');
        $this->pov($pid, 'Size', 'M');
        $this->storeTakesNewTee();

        $this->pushRoute($store, $pid)->assertRedirect()->assertSessionHas('error');

        $message = 'Variation M has no SKU. Give it one in the Master Catalog, then push again.';
        $this->assertSame('Push failed: ' . $message, session('error'));
        $this->assertSame($message, MagentoListing::query()->where('product_id', $pid)->value('last_push_error'));
        $this->assertSame([], $this->writes());
    }

    public function test_a_created_attribute_is_named_in_the_outcome(): void
    {
        $store = $this->magentoStore();
        $pid = $this->seedTee();
        $this->storeTakesNewTee();
        $this->magentoAnswers['GET products/attribute-sets/4/attributes'] = [['attribute_code' => 'color']];
        $this->magentoAnswers['GET products/attribute-sets/groups/list'] = ['items' => [['attribute_group_id' => 7, 'attribute_group_name' => 'Product Details']]];
        $this->magentoAnswers['POST products/attribute-sets/attributes'] = '99';
        $this->magentoAnswers['GET products/attributes/size'] = [404, ['message' => 'The attribute with a "%1" attributeCode doesn\'t exist.', 'parameters' => ['size']]];
        $this->magentoAnswers['GET products/attributes'] = ['items' => [], 'total_count' => 0];
        $this->magentoAnswers['POST products/attributes'] = fn (array $q, array $body) => ['attribute_id' => 140] + $body['attribute'];
        $values = [];
        $this->magentoAnswers['GET products/attributes/size/options'] = function () use (&$values) {
            return $values;
        };
        $this->magentoAnswers['POST products/attributes/size/options'] = function (array $q, array $body) use (&$values) {
            $values[] = ['label' => $body['option']['label'], 'value' => (string) (7 + count($values))];

            return 'id';
        };

        $out = MagentoProductPush::for($store)->push($pid);

        $this->assertTrue($out['ok'], $out['message']);
        $this->assertStringContainsString('Created the Size attribute on Gear Depot.', $out['message']);
        $this->assertSame('Created on Gear Depot. 2 variations sent. Created the Size attribute on Gear Depot.', $out['message']);
        $this->assertSame('size', $this->magentoCalls('POST', 'products/attributes')[0]['body']['attribute']['attribute_code']);
        $this->assertSame([['value_index' => 7], ['value_index' => 8]], $this->magentoCalls('POST', 'configurable-products/TEE-1/options')[1]['body']['option']['values']);
        $this->assertSame('7', $this->attribute($this->child('TEE-1-RED-S'), 'size'));
    }

    public function test_a_variation_switched_off_for_the_store_is_disabled_there_and_the_others_are_untouched(): void
    {
        $store = $this->magentoStore();
        $pid = $this->seedTee();
        $this->storeHoldsTee($store, $pid, ['TEE-1-RED-S' => 1, 'TEE-1-RED-M' => 1]);
        $this->switchOff($store, $pid, 'TEE-1-RED-M');

        $this->pushRoute($store, $pid)->assertRedirect()->assertSessionHas('status');

        $puts = $this->magentoCalls('PUT', 'products/TEE-1-RED-M');
        $this->assertCount(1, $puts);
        $this->assertSame(['product' => ['sku' => 'TEE-1-RED-M', 'status' => 2]], $puts[0]['body'], 'disabled there, nothing else about it sent');
        $this->assertSame('all', $puts[0]['scope']);
        $this->assertSame(1, $this->child('TEE-1-RED-S')['status']);
        $this->assertSame([], $this->magentoCalls('POST', 'configurable-products/TEE-1/child'));
        $this->assertSame([], array_values(array_filter($this->magentoCalls, fn ($c) => $c['method'] === 'DELETE')), 'nothing is deleted');
        $status = (string) session('status');
        $this->assertSame('Updated on Gear Depot. 1 variation sent. Switched off on Gear Depot: Red / M (TEE-1-RED-M).', $status);
        $this->assertStringContainsString('Switched off on Gear Depot:', $status);
        $this->assertStringNotContainsString('Switched back on', $status);
        $this->assertNull(MagentoListing::query()->where('store_id', $store->id)->where('product_id', $pid)->value('last_push_error'));
    }

    public function test_switching_a_variation_back_on_enables_the_same_one_again(): void
    {
        $store = $this->magentoStore();
        $pid = $this->seedTee();
        $this->storeHoldsTee($store, $pid, ['TEE-1-RED-S' => 1, 'TEE-1-RED-M' => 2]);

        $this->pushRoute($store, $pid)->assertRedirect()->assertSessionHas('status');

        $child = $this->child('TEE-1-RED-M');
        $this->assertSame([1, 'TEE-1-RED-M', 'simple'], [$child['status'], $child['sku'], $child['type_id']], 'the same child, sent with the rest');
        $this->assertCount(1, $this->magentoCalls('PUT', 'products/TEE-1-RED-M'));
        $this->assertSame([], $this->magentoCalls('POST', 'configurable-products/TEE-1/child'), 'never attached again');
        $this->assertSame([], $this->magentoCalls('GET', 'products/TEE-1-RED-M'));
        $status = (string) session('status');
        $this->assertStringContainsString('2 variations sent.', $status);
        $this->assertStringContainsString('Switched back on at Gear Depot: Red / M (TEE-1-RED-M).', $status);
        $this->assertStringNotContainsString('Switched off', $status);
    }

    public function test_a_variation_already_disabled_on_the_store_is_not_sent_again(): void
    {
        $store = $this->magentoStore();
        $pid = $this->seedTee();
        $this->storeHoldsTee($store, $pid, ['TEE-1-RED-S' => 1, 'TEE-1-RED-M' => 2]);
        $this->switchOff($store, $pid, 'TEE-1-RED-M');

        $this->pushRoute($store, $pid)->assertRedirect()->assertSessionHas('status');

        $this->assertSame([], $this->magentoCalls('PUT', 'products/TEE-1-RED-M'));
        $this->assertCount(1, $this->magentoCalls('PUT', 'products/TEE-1-RED-S'));
        $this->assertSame('Updated on Gear Depot. 1 variation sent.', (string) session('status'));
        $this->assertStringNotContainsString('Switched', (string) session('status'));
    }

    public function test_a_switch_off_the_store_refuses_is_recorded_as_the_listings_error(): void
    {
        $store = $this->magentoStore();
        $pid = $this->seedTee();
        $this->storeHoldsTee($store, $pid, ['TEE-1-RED-S' => 1, 'TEE-1-RED-M' => 1]);
        $this->switchOff($store, $pid, 'TEE-1-RED-M');
        $this->magentoAnswers['PUT products/TEE-1-RED-M'] = [400, ['message' => 'The "%1" product could not be saved.', 'parameters' => ['TEE-1-RED-M']]];

        $this->pushRoute($store, $pid)->assertRedirect()->assertSessionHas('error');

        $error = (string) MagentoListing::query()->where('store_id', $store->id)->where('product_id', $pid)->value('last_push_error');
        $this->assertSame('Updated on Gear Depot, but the variations were refused: Red / M (TEE-1-RED-M) could not be switched off: The "TEE-1-RED-M" product could not be saved.', $error);
        $line = (string) MagentoListingStates::for((int) $store->id)->errors([$pid])[$pid];
        $this->assertStringContainsString('could not be switched off', $line);
    }

    public function test_a_variation_the_store_sells_but_its_item_lacks_is_named_until_it_is_switched_off(): void
    {
        $store = $this->magentoStore();
        $pid = $this->seedProduct('Tee', 'TEE');
        foreach (['TEE-S', 'TEE-M', 'TEE-L'] as $i => $sku) {
            DB::table('product_variations')->insert([
                'product_id' => $pid, 'sku' => $sku, 'quantity' => 3, 'absolute_price' => 100, 'status' => 1, 'sort_order' => $i,
            ]);
        }
        MagentoListingLink::create(['store_id' => $store->id, 'product_id' => $pid, 'product_variation_value_id' => null, 'magento_product_id' => 9100, 'magento_variation_id' => null, 'sku' => 'TEE']);
        MagentoProductPush::for($store)->rememberHeld($pid, ['TEE-S', 'TEE-M', 'TEE']);

        $line = (string) MagentoListingStates::for((int) $store->id)->errors([$pid])[$pid];
        $this->assertStringContainsString('Not on Gear Depot:', $line);
        $this->assertStringContainsString('TEE-L', $line);
        $this->assertStringNotContainsString('TEE-M', $line);

        $this->switchOff($store, $pid, 'TEE-L');

        $this->assertNull(MagentoListingStates::for((int) $store->id)->errors([$pid])[$pid]);
    }

    public function test_a_child_already_on_the_store_as_a_standalone_product_is_adopted_as_a_child(): void
    {
        $store = $this->magentoStore();
        $pid = $this->seedTee();
        $this->magentoAnswers['GET products/TEE-1-RED-S'] = ['id' => 77, 'sku' => 'TEE-1-RED-S', 'type_id' => 'simple', 'visibility' => 4, 'status' => 1];
        $this->magentoAnswers['PUT products/TEE-1-RED-S'] = fn (array $q, array $body) => ['id' => 77] + (array) ($body['product'] ?? []);
        $this->storeTakesNewTee();

        $out = MagentoProductPush::for($store)->push($pid);

        $this->assertTrue($out['ok'], $out['message']);
        $child = $this->child('TEE-1-RED-S');
        $this->assertSame(1, $child['visibility']);
        $this->assertNull($this->attribute($child, 'url_key'), 'an adopted product keeps its own URL key');
        $this->assertSame('tee-red-m-tee-1-red-m', $this->attribute($this->child('TEE-1-RED-M'), 'url_key'));
        $this->assertContains('TEE-1-RED-S', array_map(fn ($c) => $c['body']['childSku'], $this->magentoCalls('POST', 'configurable-products/TEE-1/child')));
        $this->assertDatabaseHas('ch_magento_listing_links', ['product_id' => $pid, 'magento_product_id' => 501, 'magento_variation_id' => 77, 'sku' => 'TEE-1-RED-S']);
        $this->assertSame('Created on Gear Depot. 2 variations sent.', $out['message']);
    }

    public function test_a_child_sku_held_by_another_type_on_the_store_refuses_before_anything_is_written(): void
    {
        $store = $this->magentoStore();
        $pid = $this->seedTee();
        $this->magentoAnswers['GET products/TEE-1-RED-M'] = ['id' => 78, 'sku' => 'TEE-1-RED-M', 'type_id' => 'configurable'];
        $this->storeTakesNewTee();

        $out = MagentoProductPush::for($store)->push($pid);

        $this->assertFalse($out['ok']);
        $this->assertSame('On Gear Depot SKU TEE-1-RED-M is a configurable product, so it cannot be a variation of TEE-1. Magento cannot change a product\'s type: delete it on Gear Depot, then push again.', $out['message']);
        $this->assertSame([], $this->writes());
    }

    public function test_a_refused_child_link_says_the_parent_was_saved_and_counts_what_went(): void
    {
        $store = $this->magentoStore();
        $pid = $this->seedTee();
        $this->storeTakesNewTee();
        $this->magentoAnswers['POST configurable-products/TEE-1/child'] = fn (array $q, array $body) => $body['childSku'] === 'TEE-1-RED-S'
            ? [400, ['message' => 'The product is already attached.']]
            : 'true';

        $out = MagentoProductPush::for($store)->push($pid);

        $this->assertFalse($out['ok']);
        $this->assertStringStartsWith('Created on Gear Depot, but the variations were refused:', $out['message']);
        $this->assertSame('Created on Gear Depot, but the variations were refused: TEE-1-RED-S could not be attached: The product is already attached.', $out['message']);
        $this->assertSame([1, 501], [$out['variations'], $out['magento_id']]);
        $this->assertCount(2, $this->magentoCalls('POST', 'configurable-products/TEE-1/child'), 'the others are still attached');
        $this->assertDatabaseHas('ch_magento_listing_links', ['product_id' => $pid, 'product_variation_value_id' => null, 'magento_product_id' => 501]);
        $this->assertSame(['TEE-1-RED-M'], MagentoListingLink::query()->where('product_id', $pid)->whereNotNull('product_variation_value_id')->pluck('sku')->all());
    }

    public function test_a_refused_child_save_stops_before_the_parent(): void
    {
        $store = $this->magentoStore();
        $pid = $this->seedTee();
        $this->magentoAnswers['PUT products/TEE-1-RED-M'] = [400, ['message' => 'Invalid product data: %1', 'parameters' => ['price']]];
        $this->storeTakesNewTee();

        $out = MagentoProductPush::for($store)->push($pid);

        $this->assertFalse($out['ok']);
        $this->assertSame('Gear Depot refused the variation TEE-1-RED-M, so the product itself was not saved: Invalid product data: price', $out['message']);
        $this->assertSame(1, $out['variations']);
        $this->assertSame([], $this->magentoCalls('PUT', 'products/TEE-1'));
        $this->assertSame([], $this->magentoCalls('POST', 'configurable-products/TEE-1/child'));
        $this->assertSame([], MagentoListingLink::query()->where('product_id', $pid)->get()->all());
    }

    public function test_a_variations_own_picture_goes_up_on_its_child_with_every_role(): void
    {
        $store = $this->magentoStore();
        $pid = $this->seedTee(self::TEE, ['TEE-1-RED-S' => 'catalog/v.jpg']);
        $this->storeTakesNewTee();
        $this->magentoAnswers['GET products/TEE-1-RED-S/media'] = [];
        $this->magentoAnswers['POST products/TEE-1-RED-S/media'] = '31';

        $out = MagentoProductPush::for($store)->push($pid);

        $this->assertTrue($out['ok'], $out['message']);
        $media = $this->magentoCalls('POST', 'products/TEE-1-RED-S/media');
        $this->assertCount(1, $media);
        $entry = $media[0]['body']['entry'];
        $this->assertSame([['image', 'small_image', 'thumbnail'], 1, 'Tee Red / S', 'image/jpeg'], [$entry['types'], $entry['position'], $entry['label'], $entry['content']['type']]);
        $sent = base64_decode($entry['content']['base64_encoded_data']);
        $cached = \App\Services\Media\ImageCache::pushPaths(['catalog/v.jpg'])[0];
        $this->assertSame(Storage::disk('public')->get($cached), $sent, 'the push-size copy, never the original');
        $this->assertSame([], $this->magentoCalls('GET', 'products/TEE-1-RED-M/media'), 'a child without its own picture is left alone');
        $this->assertCount(1, $this->magentoCalls('POST', 'products/TEE-1/media'));
    }

    public function test_a_store_product_of_another_type_refuses_and_names_it(): void
    {
        $store = $this->magentoStore();
        $pid = $this->seedTee();
        $this->storeTakesNewTee();
        $this->magentoAnswers['GET products/TEE-1'] = ['id' => 501, 'sku' => 'TEE-1', 'type_id' => 'bundle'];

        $out = MagentoProductPush::for($store)->push($pid);

        $this->assertFalse($out['ok']);
        $this->assertSame('On Gear Depot SKU TEE-1 is a bundle product, but the Master Catalog product has variations. Magento cannot change a product\'s type: delete it on Gear Depot, then push again.', $out['message']);
        $this->assertSame([], $this->writes());
    }

    public function test_a_pushed_configurable_reads_back_with_its_variation_names(): void
    {
        $store = $this->magentoStore();
        $pid = $this->seedTee();
        $this->magentoAnswers['GET products/TEE-1'] = ['id' => 501, 'sku' => 'TEE-1', 'type_id' => 'configurable', 'status' => 1, 'name' => 'Tee', 'price' => 0, 'media_gallery_entries' => [['id' => 1, 'file' => '/v/s/vs1.jpg']]];
        $this->magentoAnswers['GET configurable-products/TEE-1/children'] = [
            ['id' => 601, 'sku' => 'TEE-1-RED-S', 'name' => 'Tee Red / S', 'price' => 130, 'status' => 1, 'extension_attributes' => ['stock_item' => ['qty' => 3]]],
            ['id' => 602, 'sku' => 'TEE-1-RED-M', 'name' => 'Tee Red / M', 'price' => '131.0000', 'status' => '2'],
        ];

        $live = MagentoProductPush::for($store)->read($pid);

        $this->assertSame(['found', 501, 'publish', null, null, 1, true], [$live['state'], $live['magento_id'], $live['status'], $live['price'], $live['quantity'], $live['images'], $live['variations_read']]);
        $this->assertSame([
            ['sku' => 'TEE-1-RED-S', 'name' => 'Red / S', 'price' => 130.0, 'quantity' => 3, 'status' => 'publish'],
            ['sku' => 'TEE-1-RED-M', 'name' => 'Red / M', 'price' => 131.0, 'quantity' => null, 'status' => 'draft'],
        ], $live['variations']);
    }

    public function test_the_bulk_and_group_pushes_name_the_switched_variations(): void
    {
        $store = $this->magentoStore();
        $pid = $this->seedTee();
        $this->storeHoldsTee($store, $pid, ['TEE-1-RED-S' => 1, 'TEE-1-RED-M' => 1]);
        $this->switchOff($store, $pid, 'TEE-1-RED-M');
        $this->putEveryProductOnTheStores();

        $this->actingAs($this->manager())
            ->post(route('ext.magento.listings.bulk_push', ['store' => $store->id]), ['product_ids' => [$pid]])
            ->assertRedirect()->assertSessionHas('status');
        $this->assertStringContainsString('Tee: Switched off on Gear Depot: Red / M (TEE-1-RED-M).', (string) session('status'));

        $this->magentoCalls = [];
        $this->magentoAnswers['GET configurable-products/TEE-1/children'][1]['status'] = 2;
        DB::table('ch_listing_variation_offs')->where('product_id', $pid)->delete();
        $group = MagentoProductGroup::create(['store_id' => $store->id, 'name' => 'Tees']);
        MagentoProductGroupProduct::create(['magento_product_group_id' => $group->id, 'product_id' => $pid]);

        $this->actingAs($this->manager())
            ->post(route('ext.magento.listings.bulk_push', ['store' => $store->id]), ['product_ids' => [$pid]])
            ->assertRedirect()->assertSessionHas('status');
        $this->assertStringContainsString('Tee: Switched back on at Gear Depot: Red / M (TEE-1-RED-M).', (string) session('status'));
        $this->assertSame(1, $this->child('TEE-1-RED-M')['status']);
        $this->assertDatabaseHas('ch_magento_listing_links', ['product_id' => $pid, 'magento_product_id' => 501, 'magento_variation_id' => null]);
        $this->assertDatabaseHas('ch_magento_product_group_products', ['product_id' => $pid, 'sync_status' => 'pending', 'magento_product_id' => null]);
    }
}

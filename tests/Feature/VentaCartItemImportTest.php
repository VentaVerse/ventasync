<?php

namespace Tests\Feature;

use App\Extensions\ExtensionManager;
use App\Models\Admin\Permission;
use App\Models\Admin\UserGroup;
use App\Models\User;
use Extensions\VentaCart\Models\VentaCartListingLink;
use Extensions\VentaCart\Models\VentaCartStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class VentaCartItemImportTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = 'https://one.ventacart.test';

    protected function setUp(): void
    {
        parent::setUp();

        $manager = $this->app->make(ExtensionManager::class);
        $manager->install('ventacart');
        $manager->enable('ventacart');
        $this->app->register(\Extensions\VentaCart\VentaCartExtension::class);
        $this->app['router']->getRoutes()->refreshNameLookups();
        $this->artisan('permissions:sync-catalog');
    }

    private function store(): VentaCartStore
    {
        return VentaCartStore::query()->create([
            'store_name' => 'One', 'enabled' => true,
            'base_url' => self::BASE, 'api_token' => 't',
        ]);
    }

    private function manager(): User
    {
        $group = UserGroup::create(['name' => 'VentaCart import managers']);
        $group->permissions()->attach(
            Permission::whereIn('key', ['view_channel/ventacart', 'manage_channel/ventacart'])->pluck('id')->all()
        );

        return User::factory()->create(['user_group_id' => $group->id]);
    }

    private function seedProduct(string $sku): int
    {
        $langId = (int) config('catalog.default_language_id');
        $pid = DB::table('products')->insertGetId([
            'sku' => $sku, 'quantity' => 5, 'price' => 100,
            'status' => 1, 'image' => '', 'weight' => 0.5, 'length' => 10, 'width' => 10, 'height' => 5,
            'brand_id' => 0,
            'date_added' => now(), 'date_modified' => now(),
        ]);
        DB::table('product_descriptions')->insert([
            'product_id' => $pid, 'language_id' => $langId,
            'name' => 'Existing ' . $sku, 'description' => '',
            'meta_title' => '', 'meta_description' => '', 'meta_keyword' => '', 'tag' => '',
        ]);

        return $pid;
    }

    public function test_the_page_starts_blank_and_reads_nothing(): void
    {
        $setting = $this->store();
        Http::fake();

        $html = $this->actingAs($this->manager())
            ->get(route('ext.ventacart.products.import', $setting->id))
            ->assertOk()->getContent();

        $this->assertStringContainsString('Nothing fetched yet', $html);
        $this->assertStringContainsString('Fetch from One', $html);
        Http::assertNothingSent();
    }

    public function test_fetch_renders_the_live_diff_and_saves_none_of_it(): void
    {
        $setting = $this->store();
        $this->seedProduct('KNOWN-1');

        Http::fake([
            self::BASE . '/api/v1/products?*' => Http::response(['data' => [
                ['id' => 11, 'sku' => 'KNOWN-1', 'name' => 'Known product', 'price' => 100, 'quantity' => 5],
                ['id' => 12, 'sku' => 'NEW-1', 'name' => 'Store-only product', 'price' => 250, 'quantity' => 3, 'variants' => [['sku' => 'NEW-1-A']]],
            ]]),
        ]);

        $html = $this->actingAs($this->manager())
            ->get(route('ext.ventacart.products.import', ['store' => $setting->id, 'fetch' => 1]))
            ->assertOk()->getContent();

        $this->assertStringContainsString('Store-only product', $html);
        $this->assertStringNotContainsString('Known product', $html, 'a SKU the catalog knows is never listed');
        $this->assertStringContainsString('name="refs[]" value="NEW-1"', $html);
        $this->assertStringContainsString('Read 2 items on the store just now', $html);
    }

    public function test_import_creates_the_product_with_variations_and_the_link(): void
    {
        $setting = $this->store();

        Http::fake([
            self::BASE . '/api/v1/products/IMP-1/variants' => Http::response($this->held(77, 'IMP-1', ['Color' => [1 => 'Red', 2 => 'Blue']], [
                ['sku' => 'IMP-1-RED', 'price' => 260, 'quantity' => 4, 'values' => [1]],
                ['sku' => 'IMP-1-BLUE', 'price' => 270, 'quantity' => 2, 'values' => [2]],
            ])),
            self::BASE . '/api/v1/products/IMP-1' => Http::response(['data' => [
                'id' => 77, 'sku' => 'IMP-1', 'name' => 'Importable thing',
                'description' => '<p>Store words.</p>', 'price' => 250, 'quantity' => 6, 'weight' => 0.4,
                'images' => [],
            ]]),
        ]);

        $this->actingAs($this->manager())
            ->post(route('ext.ventacart.products.import_one', $setting->id), ['ref' => 'IMP-1'])
            ->assertRedirect();
        $product = DB::table('products')->where('sku', 'IMP-1')->first();
        $this->assertNotNull($product, 'the import must create the catalog product');
        $this->assertSame(1, (int) $product->status, 'already selling on the store: it arrives enabled');

        $variantSkus = DB::table('product_variation_values')
            ->where('product_id', $product->product_id)->pluck('sku')->all();
        $this->assertEqualsCanonicalizing(['IMP-1-RED', 'IMP-1-BLUE'], $variantSkus,
            'variants become a single Variation axis with their own SKUs');

        $this->assertEqualsCanonicalizing([4, 2], DB::table('product_variation_values')
            ->where('product_id', $product->product_id)->pluck('quantity')->map(fn ($q) => (int) $q)->all(),
            'each variation keeps the stock the store holds for it');
        $this->assertEqualsCanonicalizing(['Red', 'Blue'], \App\Support\VariationRows::forProducts([(int) $product->product_id])
            ->get((int) $product->product_id)->pluck('variation_value_name')->all());

        $link = VentaCartListingLink::query()->where('product_id', $product->product_id)->first();
        $this->assertNotNull($link);
        $this->assertSame(77, (int) $link->ventacart_product_id);
    }

    public function test_a_product_the_store_sells_without_variations_arrives_without_any(): void
    {
        $setting = $this->store();

        Http::fake([
            self::BASE . '/api/v1/products/DEMO-008/variants' => Http::response($this->held(8, 'DEMO-008', [], [])),
            self::BASE . '/api/v1/products/DEMO-008' => Http::response([
                'id' => 8, 'sku' => 'DEMO-008', 'name' => 'Plain thing', 'price' => 90, 'quantity' => 12, 'images' => [],
            ]),
        ]);

        $this->actingAs($this->manager())
            ->post(route('ext.ventacart.products.import_one', $setting->id), ['ref' => 'DEMO-008'])
            ->assertRedirect();

        $product = DB::table('products')->where('sku', 'DEMO-008')->first();
        $this->assertNotNull($product);
        $this->assertSame(12, (int) $product->quantity);
        $this->assertSame(0, DB::table('product_variation_values')->where('product_id', $product->product_id)->count());
        $this->assertSame(0, DB::table('product_variations')->where('product_id', $product->product_id)->count());
        $this->assertStringNotContainsString('variations', (string) session('status'));
    }

    public function test_two_variation_types_on_the_store_arrive_as_two_types(): void
    {
        $setting = $this->store();

        Http::fake([
            self::BASE . '/api/v1/products/TWO-1/variants' => Http::response($this->held(9, 'TWO-1',
                ['Color' => [1 => 'Red', 2 => 'Blue'], 'Size' => [3 => 'S', 4 => 'L']], [
                    ['sku' => 'TWO-1-RS', 'price' => 100, 'quantity' => 3, 'values' => [1, 3]],
                    ['sku' => 'TWO-1-RL', 'price' => 110, 'quantity' => 0, 'values' => [4, 1]],
                    ['sku' => 'TWO-1-BS', 'price' => 100, 'quantity' => 5, 'values' => [2, 3]],
                ])),
            self::BASE . '/api/v1/products/TWO-1' => Http::response([
                'id' => 9, 'sku' => 'TWO-1', 'name' => 'Two type thing', 'price' => 100, 'quantity' => 8, 'images' => [],
            ]),
        ]);

        $this->actingAs($this->manager())
            ->post(route('ext.ventacart.products.import_one', $setting->id), ['ref' => 'TWO-1'])
            ->assertRedirect();

        $product = DB::table('products')->where('sku', 'TWO-1')->first();
        $this->assertNotNull($product);
        $held = DB::table('product_variations')->where('product_id', $product->product_id)->pluck('quantity', 'sku')
            ->map(fn ($q) => (int) $q)->all();
        ksort($held);
        $this->assertSame(['TWO-1-BS' => 5, 'TWO-1-RL' => 0, 'TWO-1-RS' => 3], $held);
        $this->assertSame(2, DB::table('product_variation_types')->where('product_id', $product->product_id)->count());
    }

    private function held(int $id, string $sku, array $types, array $variants): array
    {
        $names = [];
        $variantTypes = [];
        foreach (array_keys($types) as $t => $name) {
            $names += $types[$name];
            $variantTypes[] = ['id' => $t + 1, 'name' => $name,
                'values' => array_map(fn ($vid, $value) => ['id' => $vid, 'value' => $value], array_keys($types[$name]), $types[$name])];
        }

        return [
            'product_id' => $id,
            'product_sku' => $sku,
            'variant_types' => $variantTypes,
            'variants' => array_map(fn ($v, $i) => [
                'id' => $i + 1, 'sku' => $v['sku'], 'price' => $v['price'], 'cost' => null,
                'quantity' => $v['quantity'], 'weight' => null, 'is_active' => true,
                'option_values' => array_map(fn ($vid) => ['id' => $vid, 'value' => $names[$vid]], $v['values']),
                'updated_at' => null,
            ], $variants, array_keys($variants)),
        ];
    }

    public function test_a_sku_the_catalog_holds_rolls_the_import_back(): void
    {
        $setting = $this->store();
        $this->seedProduct('CLASH-V');

        Http::fake([
            self::BASE . '/api/v1/products/IMP-2/variants' => Http::response($this->held(78, 'IMP-2', ['Color' => [1 => 'Red']], [
                ['sku' => 'CLASH-V', 'price' => 260, 'quantity' => 4, 'values' => [1]],
            ])),
            self::BASE . '/api/v1/products/IMP-2' => Http::response(['data' => [
                'id' => 78, 'sku' => 'IMP-2', 'name' => 'Clashing thing', 'price' => 250, 'quantity' => 6, 'images' => [],
            ]]),
        ]);

        $r = $this->actingAs($this->manager())
            ->post(route('ext.ventacart.products.import_one', $setting->id), ['ref' => 'IMP-2']);

        $r->assertSessionHas('error');
        $this->assertStringContainsString('Not imported', session('error'));
        $this->assertNull(DB::table('products')->where('sku', 'IMP-2')->first(),
            'a refused import must leave nothing half-created');
    }

    public function test_import_selected_runs_each_ref_and_reports_honestly(): void
    {
        $setting = $this->store();
        $this->seedProduct('CLASH-V');

        Http::fake([
            self::BASE . '/api/v1/products/SEL-1/variants' => Http::response($this->held(81, 'SEL-1', [], [])),
            self::BASE . '/api/v1/products/SEL-1' => Http::response(['data' => [
                'id' => 81, 'sku' => 'SEL-1', 'name' => 'Good one', 'price' => 100, 'quantity' => 2, 'images' => [],
            ]]),
            self::BASE . '/api/v1/products/SEL-2/variants' => Http::response($this->held(82, 'SEL-2', ['Color' => [1 => 'Red']], [
                ['sku' => 'CLASH-V', 'price' => 110, 'quantity' => 1, 'values' => [1]],
            ])),
            self::BASE . '/api/v1/products/SEL-2' => Http::response(['data' => [
                'id' => 82, 'sku' => 'SEL-2', 'name' => 'Clashing one', 'price' => 100, 'quantity' => 1, 'images' => [],
            ]]),
        ]);

        $this->actingAs($this->manager())
            ->post(route('ext.ventacart.products.import_selected', $setting->id), [
                'refs' => ['SEL-1', 'SEL-2'],
            ])
            ->assertRedirect();

        $this->assertStringContainsString('Imported 1 of 2 selected items', session('status'),
            'a mixed run reports what landed and what did not');
        $this->assertNotNull(DB::table('products')->where('sku', 'SEL-1')->first());
        $this->assertNull(DB::table('products')->where('sku', 'SEL-2')->first(),
            'the refused import rolled back alone - it did not take the good one with it');
    }

    public function test_link_writes_the_real_link_from_the_values_the_page_carried(): void
    {
        $setting = $this->store();
        $pid = $this->seedProduct('MINE-1');

        $this->actingAs($this->manager())
            ->post(route('ext.ventacart.products.link_item', $setting->id), [
                'ref' => 'STORE-SKU-9', 'channel_id' => 99, 'product_id' => $pid,
            ])
            ->assertRedirect();

        $link = VentaCartListingLink::query()->where('product_id', $pid)->first();
        $this->assertNotNull($link, 'linking writes real data - the one thing this page does persist');
        $this->assertSame('STORE-SKU-9', $link->sku);
        $this->assertSame(99, (int) $link->ventacart_product_id);
    }
}

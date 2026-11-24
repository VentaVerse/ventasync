<?php

namespace Tests\Feature\OpenCart;

use App\Channels\GroupMove\GroupMoveRegistry;
use App\Extensions\ExtensionManager;
use Extensions\OpenCart\Models\OpenCartListing;
use Extensions\OpenCart\Models\OpenCartStore;
use Extensions\OpenCart\Services\OpenCart\OpenCartProductRemover;
use Extensions\OpenCart\Services\OpenCart\OpenCartStoreDeleter;
use Extensions\Shopee\Models\ShopeeListing;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class OpenCartListingsTableTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $manager = $this->app->make(ExtensionManager::class);
        foreach (['opencart' => \Extensions\OpenCart\OpenCartExtension::class, 'shopee' => \Extensions\Shopee\ShopeeExtension::class] as $id => $class) {
            $manager->install($id);
            $manager->enable($id);
            $this->app->register($class);
        }
    }

    private function store(string $name = 'One'): int
    {
        return (int) OpenCartStore::query()->create([
            'store_name' => $name, 'enabled' => true, 'base_url' => 'https://oc-' . strtolower($name) . '.test', 'api_key' => 'k',
        ])->id;
    }

    private function product(string $name): int
    {
        $id = (int) DB::table('products')->insertGetId([
            'sku' => 'SKU-' . $name, 'quantity' => 5, 'price' => 100, 'status' => 1, 'image' => '',
            'weight' => 1, 'length' => 1, 'width' => 1, 'height' => 1, 'brand_id' => 0,
            'date_added' => now(), 'date_modified' => now(),
        ]);
        DB::table('product_descriptions')->insert([
            'product_id' => $id, 'language_id' => (int) config('catalog.default_language_id'), 'name' => $name,
            'description' => '<p>About ' . $name . '</p>', 'meta_title' => '', 'meta_description' => '', 'meta_keyword' => '', 'tag' => '',
        ]);

        return $id;
    }

    private function group(int $storeId, string $name): int
    {
        return (int) DB::table('ch_opencart_product_groups')->insertGetId([
            'store_id' => $storeId, 'name' => $name, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function member(int $groupId, int $productId): void
    {
        DB::table('ch_opencart_product_group_products')->insert(['opencart_product_group_id' => $groupId, 'product_id' => $productId]);
    }

    private function link(int $storeId, int $productId, int $itemId): void
    {
        DB::table('ch_opencart_listing_links')->insert([
            'store_id' => $storeId, 'opencart_product_id' => $itemId, 'product_id' => $productId, 'sku' => 'L-' . $itemId,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function move(bool $dryRun = false): array
    {
        return app(GroupMoveRegistry::class)->channel('opencart')->move($dryRun);
    }

    public function test_migration_creates_the_table_with_a_unique_store_product(): void
    {
        $this->assertTrue(Schema::hasTable('ch_opencart_listings'));
        $this->assertSame([
            'id', 'store_id', 'product_id', 'markup_percent', 'markup_fixed', 'price',
            'weight', 'package_length', 'package_width', 'package_height',
            'name', 'description', 'image_order', 'image_off',
            'description_prefix_id', 'description_suffix_id', 'watermark_template_id', 'watermark_all_images',
            'live_status', 'live_checked_at', 'last_pushed_at', 'last_push_source', 'last_push_settings',
            'last_push_error', 'last_push_failed_at', 'catalog_seen_at', 'filled_from', 'created_at', 'updated_at',
        ], Schema::getColumnListing('ch_opencart_listings'));
        foreach (['opencart_category_id', 'magento_category_id', 'sale_percent', 'sale_starts_at', 'sale_ends_at', 'video_path', 'video_off', 'item_name'] as $column) {
            $this->assertFalse(Schema::hasColumn('ch_opencart_listings', $column), $column);
        }

        $store = $this->store();
        $p = $this->product('Belt');
        DB::table('ch_opencart_listings')->insert(['store_id' => $store, 'product_id' => $p]);
        DB::table('ch_opencart_listings')->insert(['store_id' => $this->store('Two'), 'product_id' => $p]);

        $this->expectException(QueryException::class);
        DB::table('ch_opencart_listings')->insert(['store_id' => $store, 'product_id' => $p]);
    }

    public function test_the_migration_is_rerun_safe(): void
    {
        $path = base_path('extensions/opencart/migrations/2026_11_24_000001_opencart_listings.php');
        $this->assertFileExists($path);
        $store = $this->store();
        DB::table('ch_opencart_listings')->insert(['store_id' => $store, 'product_id' => $this->product('Kept')]);

        (require $path)->up();

        $this->assertSame(1, DB::table('ch_opencart_listings')->count(), 'a second up leaves the table and its rows');
    }

    public function test_move_creates_a_listing_for_every_member_and_link(): void
    {
        $one = $this->store('One');
        $two = $this->store('Two');
        $belt = $this->product('Belt');
        $cap = $this->product('Cap');
        $mug = $this->product('Mug');
        $hat = $this->product('Hat');

        $g = $this->group($one, 'Belts');
        $this->member($g, $belt);
        $this->member($g, $cap);
        $this->link($one, $belt, 501);
        $this->link($two, $mug, 502);
        $this->link($one, $hat, 503);
        DB::table('ch_opencart_listings')->insert([
            'store_id' => $one, 'product_id' => $hat, 'name' => 'Mine', 'markup_percent' => 7, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $report = app(GroupMoveRegistry::class)->channel('opencart')->report();
        $this->assertSame(
            [[$one, $belt, 'member'], [$one, $cap, 'member'], [$one, $belt, 'link'], [$two, $mug, 'link']],
            array_map(fn ($r) => [$r['store_id'], $r['product_id'], $r['source']], $report['missing_listing']),
            'a pair that already has a listing is not missing'
        );

        $dry = $this->move(true);
        $this->assertArrayNotHasKey('no_listing_table', $dry);
        $this->assertSame(3, $dry['listings_created'], 'a member and a link on one pair make one listing');
        $this->assertSame(1, DB::table('ch_opencart_listings')->count(), 'a dry run writes nothing');

        $run = $this->move();
        $this->assertSame($dry, $run);
        $this->assertSame(4, DB::table('ch_opencart_listings')->count());

        $listing = OpenCartListing::query()->where('store_id', $one)->where('product_id', $belt)->firstOrFail();
        $this->assertSame('Belt', $listing->name);
        $this->assertSame('<p>About Belt</p>', $listing->description);
        $this->assertNotNull($listing->catalog_seen_at);
        $this->assertNull($listing->markup_percent);
        $this->assertNull($listing->filled_from);
        $this->assertTrue(OpenCartListing::query()->where('store_id', $two)->where('product_id', $mug)->exists());

        $own = OpenCartListing::query()->where('store_id', $one)->where('product_id', $hat)->firstOrFail();
        $this->assertSame('Mine', $own->name, 'an existing listing is never overwritten');
        $this->assertSame(7.0, $own->markup_percent);

        $again = $this->move();
        $this->assertSame(0, $again['listings_created'], 'a second run creates nothing');
        $this->assertSame([], app(GroupMoveRegistry::class)->channel('opencart')->report()['missing_listing']);
    }

    public function test_a_link_to_a_deleted_product_or_store_is_skipped(): void
    {
        $one = $this->store();
        Schema::disableForeignKeyConstraints();
        try {
            $this->link($one, 999999, 601);
            $this->link(888888, $this->product('Lost'), 602);
        } finally {
            Schema::enableForeignKeyConstraints();
        }

        $run = $this->move();
        $this->assertSame(0, $run['listings_created']);
        $this->assertSame(2, $run['conflicts_skipped']);
        $this->assertSame(0, DB::table('ch_opencart_listings')->count());
    }

    public function test_item_price_matches_shopee_formula(): void
    {
        $attributes = ['markup_percent' => 12.5, 'markup_fixed' => 3, 'price' => 80];
        $opencart = new OpenCartListing($attributes);
        $shopee = new ShopeeListing($attributes);

        foreach ([[100.0, false], [100.0, true], [59.99, false], [0.0, false]] as [$core, $variations]) {
            $this->assertSame($shopee->priceFor($core), $opencart->priceFor($core));
            $this->assertSame($shopee->startingPrice($core, $variations), $opencart->startingPrice($core, $variations));
            $this->assertSame($shopee->itemPriceFor($core, $variations), $opencart->itemPriceFor($core, $variations));
        }
        $this->assertSame(93.0, $opencart->itemPriceFor(100.0, false), 'own price 80 + 12.5% + 3');
        $this->assertSame(115.5, $opencart->itemPriceFor(100.0, true), 'with variations the Master Catalog price is the start');

        $blank = new OpenCartListing(['price' => null]);
        $this->assertSame(100.0, $blank->itemPriceFor(100.0, false), 'a blank price follows the Master Catalog price');
        $zero = new OpenCartListing(['price' => 0]);
        $this->assertSame(100.0, $zero->itemPriceFor(100.0, false));
    }

    public function test_store_delete_and_product_remove_take_the_listings_with_them(): void
    {
        $one = $this->store('One');
        $two = $this->store('Two');
        $belt = $this->product('Belt');
        $cap = $this->product('Cap');
        OpenCartListing::query()->create(['store_id' => $one, 'product_id' => $belt]);
        OpenCartListing::query()->create(['store_id' => $two, 'product_id' => $belt]);
        OpenCartListing::query()->create(['store_id' => $two, 'product_id' => $cap]);

        $removed = app(OpenCartStoreDeleter::class)->delete(OpenCartStore::query()->findOrFail($one));
        $this->assertSame(1, $removed['ch_opencart_listings']);

        app(OpenCartProductRemover::class)->remove($cap);
        $this->assertSame([[$two, $belt]], DB::table('ch_opencart_listings')->orderBy('id')->get()
            ->map(fn ($r) => [(int) $r->store_id, (int) $r->product_id])->all());

        DB::table('products')->where('product_id', $belt)->delete();
        $this->assertSame([$belt], app(OpenCartProductRemover::class)->stranded());
    }

    public function test_a_created_listing_keeps_its_own_copy(): void
    {
        $listing = OpenCartListing::query()->create(['store_id' => $this->store(), 'product_id' => $this->product('Cup')]);

        $this->assertSame('Cup', $listing->name);
        $this->assertSame('<p>About Cup</p>', $listing->description);
        $this->assertNotNull($listing->catalog_seen_at);
    }
}

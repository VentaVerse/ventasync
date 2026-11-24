<?php

namespace Tests\Feature\TikTok;

use App\Extensions\ExtensionManager;
use Extensions\TikTok\Models\TikTokListing;
use Extensions\TikTok\Models\TikTokProductGroup;
use Extensions\TikTok\Models\TikTokProductGroupProduct;
use Extensions\TikTok\Models\TikTokStore;
use Extensions\TikTok\Services\TikTok\TikTokClient;
use Extensions\TikTok\Services\TikTok\TikTokCreateGuard;
use Extensions\TikTok\Services\TikTok\TikTokLinkedRows;
use Extensions\TikTok\Services\TikTok\TikTokListingReadiness;
use Extensions\TikTok\TikTokExtension;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TikTokReadsListingsTest extends TestCase
{
    use RefreshDatabase;

    private array $sentCalls = [];

    public array $callResponses = [];

    private TikTokStore $store;

    protected function setUp(): void
    {
        parent::setUp();

        $manager = $this->app->make(ExtensionManager::class);
        $manager->install('tiktok');
        $manager->enable('tiktok');
        $this->app->register(TikTokExtension::class);
        $this->app['router']->getRoutes()->refreshNameLookups();

        $this->store = TikTokStore::create([
            'mode' => 'production', 'app_key' => 'k', 'app_secret' => 's',
            'access_token' => 't', 'refresh_token' => 'r', 'shop_cipher' => 'c',
            'expires_at' => now()->addDays(3),
        ]);

        $test = $this;
        $this->app->instance(TikTokClient::class, new class($test) extends TikTokClient {
            public function __construct(private $test) {}
            public function get(string $appKey, string $appSecret, string $accessToken, string $path, array $extraParams = [], ?string $shopCipher = null): array
            {
                return $this->test->answer('GET', $path, $extraParams);
            }
            public function post(string $appKey, string $appSecret, string $accessToken, string $path, array $queryParams = [], array $body = [], ?string $shopCipher = null): array
            {
                return $this->test->answer('POST', $path, $body);
            }
            public function put(string $appKey, string $appSecret, string $accessToken, string $path, array $queryParams = [], array $body = [], ?string $shopCipher = null): array
            {
                return $this->test->answer('PUT', $path, $body);
            }
        });
    }

    public function answer(string $method, string $path, array $body): array
    {
        $this->sentCalls[] = ['method' => $method, 'path' => $path, 'body' => $body];

        return $this->callResponses[$method . ' ' . $path]
            ?? ['ok' => true, 'status' => 200, 'body' => ['code' => 0, 'message' => 'Success', 'data' => []]];
    }

    private function callsFor(string $method, string $path): array
    {
        return array_values(array_filter($this->sentCalls, fn ($c) => $c['method'] === $method && $c['path'] === $path));
    }

    private function product(string $sku): int
    {
        return (int) DB::table('products')->insertGetId([
            'sku' => $sku, 'quantity' => 7, 'price' => 300, 'status' => 1, 'image' => '',
            'weight' => 1, 'length' => 10, 'width' => 10, 'height' => 10, 'brand_id' => 0,
            'date_added' => now(), 'date_modified' => now(),
        ]);
    }

    private function memberLink(int $productId, string $ttId, ?string $skuMap = null): void
    {
        $group = TikTokProductGroup::create(['store_id' => $this->store->id, 'name' => 'Group ' . $ttId]);
        TikTokProductGroupProduct::create([
            'tiktok_product_group_id' => $group->id, 'product_id' => $productId,
            'tiktok_product_id' => $ttId, 'tiktok_sku_id' => $skuMap, 'sync_status' => 'pushed', 'last_pushed_at' => now(),
        ]);
    }

    private function listingLink(int $productId, string $ttId, ?string $skuMap = null, array $more = []): void
    {
        TikTokListing::query()->create([
            'store_id' => $this->store->id, 'product_id' => $productId,
            'tiktok_product_id' => $ttId, 'tiktok_sku_id' => $skuMap,
        ] + $more);
    }

    public function test_sku_change_reaches_an_ungrouped_listing(): void
    {
        \Extensions\TikTok\Models\TikTokCategory::create(['id' => '900009', 'name' => 'Guitar Accessories', 'parent_id' => null, 'is_leaf' => true]);
        \Extensions\TikTok\Models\TikTokCategoryTemplate::create(['category_id' => '900009', 'attributes' => [], 'fetched_at' => now()]);
        $listed = $this->product('NEW-1');
        $this->listingLink($listed, 'tt-listed', json_encode(['old-1' => 'sku-listed', 'STALE-1' => 'sku-stale']), ['tiktok_category_id' => '900009', 'title' => 'Ungrouped listing with a long enough title']);
        $memberOnly = $this->product('NEW-2');
        $this->memberLink($memberOnly, 'tt-member', 'sku-member');

        $line = (new TikTokExtension($this->app))->pushSkuChanges($listed, ['product_sku' => ['old' => 'OLD-1', 'new' => 'NEW-1'], 'variation_skus' => []]);

        $puts = $this->callsFor('PUT', '/product/202309/products/tt-listed');
        $this->assertCount(1, $puts, 'a listing outside any group gets the new SKU');
        $body = $puts[0]['body'];
        $this->assertSame('Ungrouped listing with a long enough title', $body['title'], 'the full listing goes up, never a SKU-only body that would blank the rest');
        $this->assertSame('900009', $body['category_id']);
        $this->assertArrayHasKey('description', $body);
        $this->assertCount(1, $body['skus']);
        $this->assertSame('sku-listed', $body['skus'][0]['id'], 'the old SKU is found in the map whatever its case');
        $this->assertSame('NEW-1', $body['skus'][0]['seller_sku']);
        $this->assertArrayHasKey('price', $body['skus'][0]);
        $this->assertArrayHasKey('inventory', $body['skus'][0]);
        $this->assertSame('TikTok: Product tt-listed: OK', $line);

        $this->assertNull((new TikTokExtension($this->app))->pushSkuChanges($memberOnly, ['product_sku' => ['old' => 'OLD-2', 'new' => 'NEW-2'], 'variation_skus' => []]));
        $this->assertSame([], $this->callsFor('PUT', '/product/202309/products/tt-member'), 'a link kept only on a group member row is not read');
    }

    public function test_a_sku_change_pushes_and_records_only_the_default_stores_listing(): void
    {
        \Extensions\TikTok\Models\TikTokCategory::create(['id' => '900009', 'name' => 'Guitar Accessories', 'parent_id' => null, 'is_leaf' => true]);
        \Extensions\TikTok\Models\TikTokCategoryTemplate::create(['category_id' => '900009', 'attributes' => [], 'fetched_at' => now()]);
        $outlet = TikTokStore::create([
            'mode' => 'production', 'store_name' => 'Outlet', 'app_key' => 'k2', 'app_secret' => 's2',
            'access_token' => 't2', 'refresh_token' => 'r2', 'shop_cipher' => 'c2', 'expires_at' => now()->addDays(3),
        ]);
        $pid = $this->product('BOTH-NEW');
        TikTokListing::query()->create([
            'store_id' => $outlet->id, 'product_id' => $pid, 'tiktok_product_id' => 'tt-outlet',
            'tiktok_sku_id' => json_encode(['BOTH-OLD' => 'sku-outlet']), 'tiktok_category_id' => '900009', 'title' => 'Outlet store title that is long enough',
        ]);
        $this->listingLink($pid, 'tt-main', json_encode(['BOTH-OLD' => 'sku-main', 'X' => 'y']), ['tiktok_category_id' => '900009', 'title' => 'Main store title that is long enough']);

        $line = (new TikTokExtension($this->app))->pushSkuChanges($pid, ['product_sku' => ['old' => 'BOTH-OLD', 'new' => 'BOTH-NEW'], 'variation_skus' => []]);

        $this->assertSame('TikTok: Product tt-main: OK', $line);
        $puts = $this->callsFor('PUT', '/product/202309/products/tt-main');
        $this->assertCount(1, $puts);
        $this->assertSame('Main store title that is long enough', $puts[0]['body']['title']);
        $this->assertSame('sku-main', $puts[0]['body']['skus'][0]['id']);
        $this->assertSame([], $this->callsFor('PUT', '/product/202309/products/tt-outlet'));

        $rows = TikTokListing::query()->withoutGlobalScope('tiktokStore')->where('product_id', $pid)->get()->keyBy('store_id');
        $this->assertNotNull($rows[$this->store->id]->last_pushed_at);
        $this->assertSame('sku-main', \Extensions\TikTok\Services\TikTok\TikTokVariationPush::existingIds($rows[$this->store->id]->tiktok_sku_id)['__single__'] ?? null);
        $this->assertNull($rows[$outlet->id]->last_pushed_at, 'the other store\'s listing is untouched');
        $this->assertSame('tt-outlet', $rows[$outlet->id]->tiktok_product_id);
        $this->assertSame(json_encode(['BOTH-OLD' => 'sku-outlet']), $rows[$outlet->id]->tiktok_sku_id);
        $this->assertFalse($this->app->bound('tiktok.route-store'), 'the store binding is put back');
    }

    public function test_a_failed_sku_change_push_leaves_the_sku_map_as_it_was(): void
    {
        $listed = $this->product('NEW-4');
        $map = json_encode(['OLD-4' => 'sku-4', 'X' => 'y']);
        $this->listingLink($listed, 'tt-unready-4', $map);

        (new TikTokExtension($this->app))->pushSkuChanges($listed, ['product_sku' => ['old' => 'OLD-4', 'new' => 'NEW-4'], 'variation_skus' => []]);

        $this->assertSame($map, TikTokListing::query()->where('product_id', $listed)->value('tiktok_sku_id'));
    }

    public function test_a_sku_change_on_an_unready_listing_sends_nothing_and_says_why(): void
    {
        $listed = $this->product('NEW-3');
        $this->listingLink($listed, 'tt-unready', json_encode(['OLD-3' => 'sku-3']));

        $line = (new TikTokExtension($this->app))->pushSkuChanges($listed, ['product_sku' => ['old' => 'OLD-3', 'new' => 'NEW-3'], 'variation_skus' => []]);

        $this->assertSame([], $this->callsFor('PUT', '/product/202309/products/tt-unready'));
        $this->assertStringStartsWith('TikTok: Product tt-unready: Failed (Update failed: this listing still needs', (string) $line);
    }

    public function test_stock_and_price_crons_pick_listings_with_a_product_id(): void
    {
        $listed = $this->product('LST');
        $this->listingLink($listed, 'tt-a', json_encode(['__single__' => 'sa']));
        $blank = $this->product('BLK');
        $this->listingLink($blank, '');
        $memberOnly = $this->product('MEM');
        $this->memberLink($memberOnly, 'tt-b', json_encode(['__single__' => 'sb']));

        $this->assertSame([$listed], TikTokLinkedRows::get()->pluck('product_id')->map(fn ($v) => (int) $v)->all());

        $this->artisan('tiktok:push-stock')->assertExitCode(0);
        $this->artisan('tiktok:push-price')->assertExitCode(0);

        $this->assertCount(1, $this->callsFor('POST', '/product/202309/products/tt-a/inventory/update'));
        $this->assertCount(1, $this->callsFor('POST', '/product/202309/products/tt-a/prices/update'));
        $this->assertSame([], $this->callsFor('POST', '/product/202309/products/tt-b/inventory/update'));
        $this->assertSame([], $this->callsFor('POST', '/product/202309/products/tt-b/prices/update'));
    }

    public function test_create_guard_sees_the_listing_link(): void
    {
        $holder = $this->product('HOLD');
        $this->listingLink($holder, 'tt-held');
        $memberHolder = $this->product('MEMHOLD');
        $this->memberLink($memberHolder, 'tt-member-held');
        $pushing = $this->product('SHARED');

        $c = TikTokStore::credentials() + ['setting' => $this->store];
        $guard = $this->app->make(TikTokCreateGuard::class);

        $this->callResponses['POST /product/202309/products/search'] = ['ok' => true, 'status' => 200, 'body' => ['code' => 0, 'data' => ['products' => [
            ['id' => 'tt-held', 'status' => 'ACTIVATE', 'skus' => [['seller_sku' => 'SHARED']]],
        ]]]];
        $verdict = $guard->check($c, $pushing, (int) $this->store->id);
        $this->assertSame('refuse', $verdict['verdict']);
        $this->assertStringContainsString('#' . $holder, (string) $verdict['message']);

        $this->callResponses['POST /product/202309/products/search'] = ['ok' => true, 'status' => 200, 'body' => ['code' => 0, 'data' => ['products' => [
            ['id' => 'tt-member-held', 'status' => 'ACTIVATE', 'skus' => [['seller_sku' => 'SHARED']]],
        ]]]];
        $verdict = $guard->check($c, $pushing, (int) $this->store->id);
        $this->assertSame('existing', $verdict['verdict'], 'a link kept only on a group member row holds nothing');
    }

    public function test_readiness_linked_means_listing_has_product_id(): void
    {
        $listed = $this->product('R-LST');
        $this->listingLink($listed, 'tt-r');
        $memberOnly = $this->product('R-MEM');
        $this->listingLink($memberOnly, '');
        $this->memberLink($memberOnly, 'tt-r-member');

        $this->app->instance('tiktok.route-store', $this->store);
        $readiness = $this->app->make(TikTokListingReadiness::class)->forProducts([$listed, $memberOnly]);

        $this->assertTrue($readiness[$listed]['linked']);
        $this->assertFalse($readiness[$memberOnly]['linked']);
    }
}

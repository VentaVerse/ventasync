<?php

namespace Tests\Feature;

use App\Channels\Listings\ListingState;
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
use Extensions\Magento\Services\Magento\MagentoListingMirror;
use Extensions\Magento\Services\Magento\MagentoListingStates;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\FakesMagento;
use Tests\TestCase;

class MagentoListingsPageTest extends TestCase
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
    }

    private function userWith(array $keys): User
    {
        $group = UserGroup::create(['name' => 'Magento listings page group ' . (++$this->groupSeq)]);
        $group->permissions()->attach(Permission::whereIn('key', $keys)->pluck('id')->all());

        return User::factory()->create(['user_group_id' => $group->id]);
    }

    private function manager(): User
    {
        return $this->userWith(['view_magento/listing', 'manage_magento/listing', 'view_magento/product_group', 'manage_magento/product_group', 'view_magento/settings']);
    }

    private function seedProduct(string $name, string $sku, int $qty = 10, float $price = 100): int
    {
        $id = DB::table('products')->insertGetId([
            'sku' => $sku, 'quantity' => $qty, 'price' => $price, 'status' => 1, 'image' => 'catalog/x.png',
            'weight' => 1, 'length' => 1, 'width' => 1, 'height' => 1, 'brand_id' => 0,
            'date_added' => now()->subDay(), 'date_modified' => now()->subDay(),
        ]);
        DB::table('product_descriptions')->insert([
            'product_id' => $id, 'language_id' => (int) config('catalog.default_language_id'), 'name' => $name, 'description' => 'A fine ' . strtolower($name) . '.',
            'meta_title' => '', 'meta_description' => '', 'meta_keyword' => '', 'tag' => '',
        ]);

        return $id;
    }

    private function link(MagentoStore $store, int $productId, int $magentoId, string $sku): MagentoListingLink
    {
        return MagentoListingLink::create(['store_id' => $store->id, 'product_id' => $productId, 'product_variation_value_id' => null, 'magento_product_id' => $magentoId, 'magento_variation_id' => null, 'sku' => $sku]);
    }

    private function item(int $id, string $sku, int $status): array
    {
        return ['id' => $id, 'sku' => $sku, 'status' => $status, 'type_id' => 'simple'];
    }

    public function test_the_status_refresh_mirrors_the_store_and_the_tabs_count_it(): void
    {
        $store = $this->magentoStore();
        $live = $this->seedProduct('Live strap', 'STRAP-1');
        $drafted = $this->seedProduct('Draft strap', 'STRAP-2');
        $gone = $this->seedProduct('Gone strap', 'STRAP-3');
        $this->link($store, $live, 1, 'STRAP-1');
        $this->link($store, $drafted, 2, 'STRAP-2');
        $this->link($store, $gone, 3, 'STRAP-3');
        $this->magentoAnswers['GET products'] = ['items' => [$this->item(1, 'STRAP-1', 1), $this->item(2, 'STRAP-2', 2)], 'total_count' => 2];

        $result = MagentoListingMirror::for($store)->refresh();

        $this->assertNull($result['error']);
        $this->assertSame(3, $result['links']);
        $this->assertSame([MagentoListing::STATUS_PUBLISH => 1, MagentoListing::STATUS_DRAFT => 1, MagentoListing::STATUS_MISSING => 1], $result['counts']);
        $calls = $this->magentoCalls('GET', 'products');
        $this->assertCount(1, $calls);
        $this->assertSame('300', (string) $calls[0]['query']['searchCriteria']['pageSize']);
        $this->assertSame('items[id,sku,status,type_id],total_count', $calls[0]['query']['fields']);
        $this->assertSame(MagentoListing::STATUS_PUBLISH, MagentoListing::query()->where('product_id', $live)->value('live_status'));
        $this->assertSame(MagentoListing::STATUS_DRAFT, MagentoListing::query()->where('product_id', $drafted)->value('live_status'));
        $this->assertSame(MagentoListing::STATUS_MISSING, MagentoListing::query()->where('product_id', $gone)->value('live_status'));
        $this->assertSame(['all', 'publish', 'draft', 'missing'], array_keys(MagentoListingMirror::TABS));

        $page = $this->actingAs($this->manager())
            ->get(route('ext.magento.listings.index', ['store' => $store->id, 'store_tab' => 'draft']))
            ->assertOk();
        $html = $page->getContent();
        foreach (['Published', 'Draft', 'Missing'] as $label) {
            $this->assertMatchesRegularExpression('#<span>' . $label . '</span>\s*<span class="x-segment__count">1</span>#', $html);
        }
        $page->assertDontSee('Pending review')->assertDontSee('Private')
            ->assertSee('Draft strap')->assertDontSee('Live strap');

        $states = (new MagentoExtension($this->app))->listingStates([$live, $drafted, $gone]);
        $this->assertSame(ListingState::LIVE, $states[$live]->state);
        $this->assertSame(ListingState::INACTIVE, $states[$drafted]->state);
        $this->assertSame(ListingState::ATTENTION, $states[$gone]->state);

        foreach (['STRAP-1' => 1, 'STRAP-2' => 2] as $sku => $id) {
            $this->magentoAnswers['GET products/' . $sku] = ['id' => $id, 'sku' => $sku, 'type_id' => 'simple', 'status' => 1];
        }
        $this->magentoAnswers['GET products/STRAP-3'] = [404, ['message' => 'The product that was requested doesn\'t exist.']];

        $this->actingAs($this->manager())
            ->post(route('ext.magento.listings.refresh_status', ['store' => $store->id]))
            ->assertRedirect()->assertSessionHas('status');

        $this->assertStringContainsString('no longer on', (string) session('status'));
        $this->assertNull(MagentoListingLink::query()->where('store_id', $store->id)->where('product_id', $gone)->first());
        $this->assertSame(1, MagentoListingMirror::for($store)->counts()['publish']);
        $this->assertSame(1, MagentoListingMirror::for($store)->counts()['draft']);
    }

    public function test_the_refresh_pages_until_the_total_count_is_read(): void
    {
        $store = $this->magentoStore();
        $this->magentoAnswers['GET products'] = fn (array $q) => [
            'items' => [$this->item((int) $q['searchCriteria']['currentPage'], 'P-' . $q['searchCriteria']['currentPage'], 1)],
            'total_count' => 301,
        ];
        $pid = $this->seedProduct('Second page strap', 'P-2');
        $this->link($store, $pid, 2, 'P-2');

        $result = MagentoListingMirror::for($store)->refresh();

        $this->assertNull($result['error']);
        $calls = $this->magentoCalls('GET', 'products');
        $this->assertCount(2, $calls);
        $this->assertSame(['1', '2'], array_map(fn ($c) => (string) $c['query']['searchCriteria']['currentPage'], $calls));
        $this->assertSame(MagentoListing::STATUS_PUBLISH, MagentoListing::query()->where('product_id', $pid)->value('live_status'));
    }

    public function test_a_refused_refresh_says_so_and_changes_nothing(): void
    {
        $store = $this->magentoStore();
        $pid = $this->seedProduct('Strap', 'STRAP-1');
        $this->link($store, $pid, 1, 'STRAP-1');
        MagentoListing::create(['store_id' => $store->id, 'product_id' => $pid, 'live_status' => 'publish', 'live_checked_at' => now()]);
        $this->magentoAnswers['GET products'] = [500, ['message' => 'Server fault']];

        $result = MagentoListingMirror::for($store)->refresh();

        $this->assertNotNull($result['error']);
        $this->assertSame('publish', MagentoListing::query()->where('product_id', $pid)->value('live_status'));
    }

    public function test_the_refresh_command_serves_every_enabled_store(): void
    {
        $store = $this->magentoStore();
        $off = $this->magentoStore(['store_name' => 'Off', 'enabled' => false]);
        $pid = $this->seedProduct('Strap', 'STRAP-1');
        $this->link($store, $pid, 1, 'STRAP-1');
        $this->link($off, $pid, 1, 'STRAP-1');
        $this->magentoAnswers['GET products'] = ['items' => [$this->item(1, 'STRAP-1', 1)], 'total_count' => 1];
        $this->magentoAnswers['GET products/STRAP-1'] = ['id' => 1, 'sku' => 'STRAP-1', 'type_id' => 'simple', 'status' => 1];

        $this->artisan('magento:refresh-listing-status')->assertExitCode(0);

        $this->assertDatabaseHas('ch_magento_listings', ['store_id' => $store->id, 'product_id' => $pid, 'live_status' => 'publish']);
        $this->assertDatabaseMissing('ch_magento_listings', ['store_id' => $off->id, 'product_id' => $pid]);
        $this->assertCount(1, $this->magentoCalls('GET', 'products'));
    }

    public function test_the_check_drops_a_link_the_store_no_longer_honours_and_adopts_one_it_finds(): void
    {
        $store = $this->magentoStore();
        $lost = $this->seedProduct('Lost strap', 'TEE-1');
        $found = $this->seedProduct('Found strap', 'CAP-1');
        $this->link($store, $lost, 1, 'TEE-1');
        MagentoListing::create(['store_id' => $store->id, 'product_id' => $found]);
        $this->magentoAnswers['GET products/TEE-1'] = [404, ['message' => 'The product that was requested doesn\'t exist.']];
        $this->magentoAnswers['GET products/CAP-1'] = ['id' => 640, 'sku' => 'CAP-1', 'type_id' => 'simple'];

        $this->actingAs($this->manager())
            ->post(route('ext.magento.listings.check', ['store' => $store->id]), ['product_ids' => [$lost, $found]])
            ->assertRedirect();

        $this->assertDatabaseMissing('ch_magento_listing_links', ['product_id' => $lost]);
        $this->assertDatabaseHas('ch_magento_listing_links', ['product_id' => $found, 'magento_product_id' => 640, 'sku' => 'CAP-1']);
    }

    public function test_the_listings_page_shows_only_what_this_store_holds_and_add_products_brings_one_in(): void
    {
        $store = $this->magentoStore();
        $other = $this->magentoStore(['store_name' => 'Second store']);
        $mine = $this->seedProduct('Guitar strap', 'STRAP-1');
        $theirs = $this->seedProduct('Capo', 'CAPO-1');
        $nowhere = $this->seedProduct('Pick tin', 'PICK-1');
        $this->link($store, $mine, 501, 'STRAP-1');
        $this->link($other, $theirs, 777, 'CAPO-1');

        $this->actingAs($this->manager())
            ->get(route('ext.magento.listings.index', ['sync_status' => 'all', 'store' => $store->id]))
            ->assertOk()
            ->assertSee('Guitar strap')
            ->assertDontSee('Capo')
            ->assertDontSee('Pick tin');

        $search = $this->actingAs($this->manager())
            ->getJson(route('ext.magento.products.catalog_search', ['store' => $store->id, 'q' => 'Pick']))
            ->assertOk()->json();
        $this->assertNotEmpty($search['items'] ?? $search);

        $this->actingAs($this->manager())
            ->post(route('ext.magento.products.add_to_store', ['store' => $store->id]), ['product_ids' => [$nowhere]])
            ->assertRedirect();
        $this->assertDatabaseHas('ch_magento_listings', ['store_id' => $store->id, 'product_id' => $nowhere]);
        $this->actingAs($this->manager())
            ->get(route('ext.magento.listings.index', ['sync_status' => 'all', 'store' => $store->id]))
            ->assertOk()->assertSee('Pick tin');
    }

    public function test_the_store_menu_carries_listings_and_no_product_groups(): void
    {
        $store = $this->magentoStore();
        $menu = collect((new MagentoExtension($this->app))->channelCards()[0]->stores[0]->menu)->pluck('label')->all();
        $this->assertContains('Products', $menu);
        $this->assertNotContains('Product Groups', $menu);
        $this->assertNotContains('Listing Templates', $menu);
        $this->actingAs($this->userWith(['view_magento/order']))
            ->get(route('ext.magento.listings.index', ['store' => $store->id]))
            ->assertForbidden();
    }

    public function test_the_dashboard_carries_each_stores_last_order_sync(): void
    {
        $store = $this->magentoStore(['last_order_sync_at' => now()->subMinutes(5)]);

        $statuses = $this->app->getProvider(MagentoExtension::class)->dashboardData()['channelSyncStatuses'];
        $entry = collect($statuses)->first(fn ($v, $k) => str_ends_with((string) $k, ':' . $store->id));

        $this->assertNotNull($entry, 'the store has a dashboard entry');
        $this->assertNotNull($entry->last_order_sync_at, 'without it the dashboard reads "never synced"');
        $this->assertTrue($store->fresh()->last_order_sync_at->equalTo($entry->last_order_sync_at));
    }

    public function test_remove_from_a_group_returns_to_the_group_page_and_ignores_any_return_path(): void
    {
        $this->markTestSkipped('Product groups and listing templates left the menus in Task 15; Task 17 deletes this test.');
        $store = $this->magentoStore();
        $pid = $this->seedProduct('Strap', 'STRAP-1');
        $group = MagentoProductGroup::create(['store_id' => $store->id, 'name' => 'Straps']);
        MagentoProductGroupProduct::create(['magento_product_group_id' => $group->id, 'product_id' => $pid]);
        $user = $this->manager();

        $this->actingAs($user)
            ->post(route('ext.magento.product-groups.remove', ['store' => $store->id, 'group' => $group->id]), ['ids' => [$pid], '_return' => '//evil.example/x'])
            ->assertRedirect(route('ext.magento.product-groups.edit', ['store' => $store->id, 'group' => $group->id]));

        $this->assertFalse(MagentoProductGroupProduct::query()->where('product_id', $pid)->exists());
    }

    public function test_the_error_filter_lists_exactly_the_rows_with_an_error_line(): void
    {
        $store = $this->magentoStore();
        $tee = $this->seedProduct('Missing tee', 'TEE');
        foreach (['TEE-S', 'TEE-L'] as $i => $sku) {
            DB::table('product_variations')->insert([
                'product_id' => $tee, 'sku' => $sku, 'quantity' => 3, 'absolute_price' => 100, 'status' => 1, 'sort_order' => $i,
            ]);
        }
        $this->link($store, $tee, 9100, 'TEE');
        \App\Channels\Listings\ListingVariations::remember('magento', (int) $store->id, $tee, ['TEE-S']);
        $refused = $this->seedProduct('Refused strap', 'STRAP-1');
        $this->link($store, $refused, 1, 'STRAP-1');
        $quiet = $this->seedProduct('Quiet cap', 'CAP-1');
        $this->link($store, $quiet, 2, 'CAP-1');
        foreach ([$tee, $refused, $quiet] as $pid) {
            MagentoListing::create(['store_id' => $store->id, 'product_id' => $pid, 'live_status' => 'publish', 'live_checked_at' => now()]);
        }
        $group = MagentoProductGroup::create(['store_id' => $store->id, 'name' => 'Everything']);
        foreach ([$tee, $refused, $quiet] as $pid) {
            MagentoProductGroupProduct::create(['magento_product_group_id' => $group->id, 'product_id' => $pid]);
        }
        $states = MagentoListingStates::for((int) $store->id);
        $states->recordOutcome($refused, 'Price refused');

        $this->assertSame([$tee, $refused], $states->erroredProductIds());
        $listings = route('ext.magento.listings.index', ['store' => $store->id, 'sync_status' => 'error']);
        $groupPage = route('ext.magento.listings.index', ['store' => $store->id, 'group' => $group->id, 'sync_status' => 'error']);
        foreach ([$listings, $groupPage] as $url) {
            $this->actingAs($this->manager())->get($url)->assertOk()
                ->assertSee('Missing tee')->assertSee('Refused strap')->assertDontSee('Quiet cap');
        }
        $this->actingAs($this->manager())->get($listings)->assertSee('products match: Send failed', false);

        $states->recordOutcome($refused, null);

        $this->assertSame([$tee], $states->erroredProductIds());
        foreach ([$listings, $groupPage] as $url) {
            $this->actingAs($this->manager())->get($url)->assertOk()
                ->assertSee('Missing tee')->assertDontSee('Refused strap');
        }
    }

    public function test_the_listings_page_shows_the_status_menu_and_push_failed_narrows_listed(): void
    {
        $store = $this->magentoStore();
        $fine = $this->seedProduct('Alpha strap', 'ALPHA-1');
        $failed = $this->seedProduct('Bravo strap', 'BRAVO-1');
        $unlisted = $this->seedProduct('Charlie strap', 'CHARLIE-1');
        $this->link($store, $fine, 9001, 'ALPHA-1');
        $this->link($store, $failed, 9002, 'BRAVO-1');
        foreach ([$fine, $failed] as $pid) {
            MagentoListing::create(['store_id' => $store->id, 'product_id' => $pid, 'live_status' => 'publish', 'live_checked_at' => now()]);
        }
        MagentoListing::create(['store_id' => $store->id, 'product_id' => $unlisted]);
        MagentoListingStates::for((int) $store->id)->recordOutcome($failed, 'Price refused');
        $user = $this->manager();
        $index = fn (array $params = []) => route('ext.magento.listings.index', array_merge(['store' => $store->id], $params));

        $this->actingAs($user)->get($index())->assertOk()
            ->assertSee('Filters')->assertSee('data-lsm', false)->assertDontSee('lsm-grp', false)
            ->assertSee('Refresh from Gear Depot')->assertSee('Magento ID')->assertSee('>9001<', false)
            ->assertDontSee('<select name="sync_status"', false)->assertDontSee('Store ID');

        $this->actingAs($user)->get($index(['sync_status' => 'uploaded']))->assertOk()
            ->assertSee('Alpha strap')->assertSee('Bravo strap')->assertSee('Charlie strap');

        $this->actingAs($user)->get($index(['failed' => 1]))->assertOk()
            ->assertSee('Bravo strap')->assertDontSee('Alpha strap')->assertDontSee('Charlie strap')
            ->assertSee('matches: Send failed');

        $this->actingAs($user)->get($index(['sync_status' => 'ready']))->assertOk()
            ->assertSee('Charlie strap')->assertDontSee('Alpha strap')->assertDontSee('Bravo strap');

        $this->actingAs($user)->get($index(['sync_status' => 'not_listed']))->assertOk()
            ->assertSee('Charlie strap')->assertDontSee('Alpha strap');
    }

    public function test_a_retired_eligibility_link_lands_on_its_half(): void
    {
        $store = $this->magentoStore();
        $gap = $this->seedProduct('Delta strap', 'DELTA-1');
        $fine = $this->seedProduct('Echo strap', 'ECHO-1');
        $unlisted = $this->seedProduct('Foxtrot strap', 'FOXTROT-1');
        $this->link($store, $gap, 9101, 'DELTA-1');
        $this->link($store, $fine, 9102, 'ECHO-1');
        foreach ([$gap, $fine] as $pid) {
            MagentoListing::create(['store_id' => $store->id, 'product_id' => $pid, 'live_status' => 'publish', 'live_checked_at' => now()]);
        }
        MagentoListing::create(['store_id' => $store->id, 'product_id' => $unlisted]);
        DB::table('products')->whereIn('product_id', [$gap, $unlisted])->update(['sku' => '']);
        $user = $this->manager();
        $index = fn (array $params = []) => route('ext.magento.listings.index', array_merge(['store' => $store->id], $params));

        foreach (['listed_not_ready', 'listed_ready'] as $retired) {
            $this->actingAs($user)->get($index(['sync_status' => $retired]))->assertOk()
                ->assertSee('Delta strap')->assertSee('Echo strap')->assertSee('Foxtrot strap');
        }

        $this->actingAs($user)->get($index(['sync_status' => 'uploaded']))->assertOk()
            ->assertSee('Needs details')->assertSee('class="x-segment-bar"', false);

        $this->actingAs($user)->get($index(['sync_status' => 'uploaded', 'store_tab' => 'draft']))->assertOk()
            ->assertDontSee('Delta strap')->assertSee('class="x-segment-bar"', false);
    }

    public function test_a_row_shows_the_stores_own_title_and_the_search_finds_it(): void
    {
        $store = $this->magentoStore();
        $other = $this->magentoStore(['store_name' => 'Second store']);
        $titled = $this->seedProduct('Catalog strap name', 'STRAP-1');
        $plain = $this->seedProduct('Plain catalog capo', 'CAPO-1');
        MagentoListing::create(['store_id' => $store->id, 'product_id' => $titled, 'name' => 'Qable IC50 Pro']);
        MagentoListing::create(['store_id' => $store->id, 'product_id' => $plain]);
        MagentoListing::create(['store_id' => $other->id, 'product_id' => $plain, 'name' => 'Qable elsewhere']);
        $group = MagentoProductGroup::create(['store_id' => $store->id, 'name' => 'Titled']);
        MagentoProductGroupProduct::create(['magento_product_group_id' => $group->id, 'product_id' => $titled]);
        MagentoProductGroupProduct::create(['magento_product_group_id' => $group->id, 'product_id' => $plain]);

        foreach ([
            route('ext.magento.listings.index', ['sync_status' => 'all', 'store' => $store->id]),
            route('ext.magento.listings.index', ['sync_status' => 'all', 'store' => $store->id, 'group' => $group->id]),
        ] as $url) {
            $this->actingAs($this->manager())->get($url)->assertOk()
                ->assertSee('Qable IC50 Pro')
                ->assertSee('Plain catalog capo')
                ->assertDontSee('Catalog strap name')
                ->assertDontSee('Qable elsewhere');
        }

        foreach ([
            route('ext.magento.listings.index', ['sync_status' => 'all', 'store' => $store->id, 'q' => 'Qable']),
            route('ext.magento.listings.index', ['sync_status' => 'all', 'store' => $store->id, 'group' => $group->id, 'q' => 'Qable']),
        ] as $url) {
            $this->actingAs($this->manager())->get($url)->assertOk()
                ->assertSee('Qable IC50 Pro')
                ->assertDontSee('Plain catalog capo');
        }
    }
}

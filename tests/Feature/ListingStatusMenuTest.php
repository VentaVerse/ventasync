<?php

namespace Tests\Feature;

use App\Extensions\ExtensionManager;
use App\Channels\Listings\StatusMenu;
use App\Models\Admin\Permission;
use App\Models\Admin\UserGroup;
use App\Models\User;
use Extensions\Lazada\Models\LazadaListing;
use Extensions\Lazada\Models\LazadaStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ListingStatusMenuTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $manager = $this->app->make(ExtensionManager::class);
        $manager->install('lazada');
        $manager->enable('lazada');
        $this->app->register(\Extensions\Lazada\LazadaExtension::class);
        $this->app['router']->getRoutes()->refreshNameLookups();
        $this->artisan('permissions:sync-catalog');

        LazadaStore::query()->create([
            'mode' => 'live', 'region' => 'ph',
            'app_key' => 'k', 'app_secret' => 's',
            'access_token' => 't', 'refresh_token' => 'r',
        ]);
    }

    private function manager(): User
    {
        $group = UserGroup::create(['name' => 'Menu desk']);
        $group->permissions()->attach(Permission::whereIn('key', ['manage_lazada/product', 'view_lazada/product'])->pluck('id')->all());

        return User::factory()->create(['user_group_id' => $group->id]);
    }

    private function product(string $name, string $sku): int
    {
        $id = DB::table('products')->insertGetId([
            'sku' => $sku, 'quantity' => 5, 'price' => 100, 'status' => 1, 'image' => '',
            'weight' => 0.5, 'length' => 10, 'width' => 10, 'height' => 5, 'brand_id' => 0,
            'date_added' => now(), 'date_modified' => now()->subMinute(),
        ]);
        DB::table('product_descriptions')->insert([
            'product_id' => $id, 'language_id' => (int) config('catalog.default_language_id'),
            'name' => $name, 'description' => '', 'meta_title' => '', 'meta_description' => '', 'meta_keyword' => '', 'tag' => '',
        ]);

        return $id;
    }

    private function store(): array
    {
        $listedOk = $this->product('Listed and fine', 'MN-1');
        LazadaListing::query()->create(['product_id' => $listedOk, 'lazada_item_id' => '9001', 'live_status' => 'active', 'live_checked_at' => now()]);

        $listedFailed = $this->product('Listed but failed', 'MN-2');
        LazadaListing::query()->create(['product_id' => $listedFailed, 'lazada_item_id' => '9002', 'live_status' => 'active', 'live_checked_at' => now(),
            'last_push_error' => 'Lazada refused the update', 'last_push_failed_at' => now()]);

        $notListed = $this->product('Waiting for Lazada', 'MN-3');
        LazadaListing::query()->create(['product_id' => $notListed]);

        return compact('listedOk', 'listedFailed', 'notListed');
    }

    public function test_the_menu_counts_each_place_and_the_list_follows_the_choice(): void
    {
        $ids = $this->store();
        $user = $this->manager();

        $page = $this->actingAs($user)->get(route('ext.lazada.products.index'))->assertOk();
        $page->assertSee('Filters')->assertSee('data-lsm', false)->assertDontSee('lsm-grp', false);
        $page->assertSee('All products')->assertDontSee('Ungrouped');
        $page->assertSee('class="lss"', false);
        $page->assertDontSee('<select name="sync_status"', false);
        $page->assertSee('Listed and fine')->assertSee('Listed but failed')->assertDontSee('Waiting for Lazada');

        $this->actingAs($user)->get(route('ext.lazada.products.index', ['sync_status' => 'all']))
            ->assertOk()->assertSee('Listed and fine')->assertSee('Waiting for Lazada');

        $this->actingAs($user)->get(route('ext.lazada.products.index', ['sync_status' => 'uploaded']))
            ->assertOk()->assertSee('Listed and fine')->assertSee('Listed but failed')->assertDontSee('Waiting for Lazada');

        $this->actingAs($user)->get(route('ext.lazada.products.index', ['sync_status' => 'uploaded', 'failed' => 1]))
            ->assertOk()->assertSee('Listed but failed')->assertDontSee('Listed and fine')->assertDontSee('Waiting for Lazada')
            ->assertSee('Live on Lazada · Send failed');
    }

    public function test_an_old_error_link_reads_as_push_failed_switched_on(): void
    {
        $this->store();

        $this->actingAs($this->manager())->get(route('ext.lazada.products.index', ['sync_status' => 'error']))
            ->assertOk()->assertSee('Listed but failed')->assertDontSee('Listed and fine')->assertSee('matches: Send failed', false);
    }

    public function test_catalog_change_narrows_to_the_listings_showing_the_button(): void
    {
        $ids = $this->store();
        DB::table('product_descriptions')->where('product_id', $ids['listedOk'])->update(['name' => 'Listed and fine, renamed']);
        DB::table('products')->where('product_id', $ids['listedOk'])->update(['date_modified' => now()->addMinute()]);

        $this->actingAs($this->manager())->get(route('ext.lazada.products.index', ['change' => 1]))
            ->assertOk()->assertSee('compare=1', false)->assertDontSee('Listed but failed')->assertDontSee('Waiting for Lazada');
    }

    public function test_the_rail_keeps_every_other_filter_and_toggles_its_own(): void
    {
        $source = new \Extensions\Lazada\Services\LazadaProductsSource(1);
        $query = ['q' => 'cable', 'page' => 3, 'sync_status' => 'error', 'lazada_tab' => 'active', 'group' => '4'];
        $menu = StatusMenu::build([
            'url' => fn (array $p) => '/listings?' . http_build_query($p),
            'query' => $query,
            'filters' => \App\Channels\Listings\ProductsFilters::from($query, $source),
            'store' => 'Lazada',
            'counts' => ['store' => 10, 'all' => 10, 'not_uploaded' => 4, 'uploaded' => 6,
                'flags' => ['failed' => 2, 'catalog_change' => 1],
                'markup' => ['20:10' => 6, '17:0' => 3, 'none' => 1],
                'categories' => [['id' => 3, 'name' => 'Plugs', 'count' => 2], ['id' => 5, 'name' => 'Cables', 'count' => 8]],
                'brands' => [['id' => 9, 'name' => 'Mosky', 'count' => 4]]],
        ]);

        $this->assertSame('Send failed', $menu['label']);
        $failed = collect($menu['flags'])->firstWhere('key', 'failed');
        $this->assertTrue($failed['on'], 'an old error link switches Send failed on');
        $this->assertSame(['not_ready', 'recent', 'catalog_change', 'failed', 'not_on_store'], array_column($menu['flags'], 'key'));
        $this->assertSame('Not on Lazada yet', $menu['flags'][4]['label']);

        $this->assertSame(StatusMenu::EVERYTHING, $menu['everything']['label']);
        $this->assertSame(10, $menu['everything']['count']);
        $this->assertFalse($menu['everything']['active'], 'a switch is on, so the whole store is not what shows');

        $this->assertSame(['markup', 'catalog_category', 'brand'], array_column($menu['picks'], 'key'));
        $this->assertSame(['20% + ₱10', '17%', 'Not set'], array_column($menu['picks'][0]['items'], 'label'));
        $this->assertSame(['Cables', 'Plugs'], array_column($menu['picks'][1]['items'], 'label'), 'the biggest category leads');

        $cables = $menu['picks'][1]['items'][0];
        $this->assertStringContainsString('q=cable', $cables['url'], 'the search stays');
        $this->assertStringContainsString('lazada_tab=active', $cables['url'], 'the store tab stays chosen');
        $this->assertStringNotContainsString('page=', $cables['url'], 'a new choice starts at the first page');
        $this->assertStringNotContainsString('group=', $cables['url'], 'a retired group link is dropped');
        $this->assertStringContainsString('failed=1', $cables['url'], 'the switch stays on when the rail moves');
        $this->assertStringContainsString('catalog_category=5', $cables['url']);

        $this->assertSame(['All', 'Live on Lazada', 'Not live on Lazada'], array_column($menu['stand'], 'label'));
        $this->assertSame([10, 6, 4], array_column($menu['stand'], 'count'));
        $this->assertSame([true, false, false], array_column($menu['stand'], 'on'), 'an old error link shows everything');
        $this->assertStringContainsString('sync_status=all', $menu['stand'][0]['url']);
        $this->assertStringNotContainsString('sync_status', $menu['stand'][1]['url'], 'Live is the default');
        $this->assertStringContainsString('sync_status=not_uploaded', $menu['stand'][2]['url']);
        $this->assertStringNotContainsString('failed=1', $failed['url'], 'pressing an on switch turns it off');

        $picked = ['markup' => '20:10', 'catalog_category' => '5'];
        $on = StatusMenu::build([
            'url' => fn (array $p) => '/listings?' . http_build_query($p),
            'query' => $picked,
            'filters' => \App\Channels\Listings\ProductsFilters::from($picked, $source),
            'store' => 'Lazada',
            'counts' => ['markup' => ['20:10' => 6], 'categories' => [['id' => 5, 'name' => 'Cables', 'count' => 8]]],
        ]);
        $this->assertTrue($on['picks'][0]['items'][0]['on']);
        $this->assertStringNotContainsString('markup=', $on['picks'][0]['items'][0]['url'], 'pressing the chosen markup clears it');
        $this->assertStringContainsString('catalog_category=5', $on['picks'][0]['items'][0]['url']);
        $this->assertStringNotContainsString('markup=', $on['everything']['url'], 'All products clears the rail');
        $this->assertStringNotContainsString('catalog_category=', $on['everything']['url']);
        $this->assertSame('Live on Lazada · 20% + ₱10 · Cables', $on['label']);
    }

    public function test_a_retired_eligibility_link_folds_onto_its_half(): void
    {
        $this->assertSame('uploaded', StatusMenu::stand('listed_ready'));
        $this->assertSame('uploaded', StatusMenu::stand('listed_not_ready'));
        $this->assertSame('not_uploaded', StatusMenu::stand('ready'));
        $this->assertSame('not_uploaded', StatusMenu::stand('not_ready'));
        $this->assertSame('uploaded', StatusMenu::stand('something else'));
        $this->assertSame('uploaded', StatusMenu::stand(null));
        $this->assertSame('all', StatusMenu::stand('all'));

        $this->store();
        $this->actingAs($this->manager())->get(route('ext.lazada.products.index', ['sync_status' => 'listed_not_ready']))
            ->assertOk()->assertSee('Listed and fine')->assertDontSee('Waiting for Lazada');
    }

    public function test_an_old_group_link_is_accepted_and_the_rail_has_no_groups(): void
    {
        $ids = $this->store();
        $group = \Extensions\Lazada\Models\LazadaProductGroup::create(['name' => 'Cables']);
        \Extensions\Lazada\Models\LazadaProductGroupProduct::create([
            'lazada_product_group_id' => $group->id,
            'product_id' => $ids['listedOk'],
            'lazada_listing_id' => LazadaListing::query()->where('product_id', $ids['listedOk'])->value('id'),
            'sync_status' => 'pending',
        ]);
        $user = $this->manager();

        $all = $this->actingAs($user)->get(route('ext.lazada.products.index', ['sync_status' => 'uploaded']))->assertOk();
        $all->assertSee('Product group: Cables');
        $all->assertDontSee('lsm-grp', false)->assertDontSee('Ungrouped');
        $this->assertStringNotContainsString(e(route('ext.lazada.products.index', ['group' => $group->id])), $all->getContent(), 'the rail no longer filters by group');

        $this->actingAs($user)->get(route('ext.lazada.products.index', ['group' => $group->id, 'sync_status' => 'all']))->assertOk()
            ->assertSee('Listed and fine')->assertSee('Waiting for Lazada');
        $this->actingAs($user)->get(route('ext.lazada.products.index', ['group' => 'none', 'sync_status' => 'all']))->assertOk()
            ->assertSee('Listed and fine')->assertSee('Waiting for Lazada');
        $this->actingAs($user)->get(route('ext.lazada.products.index', ['group' => $group->id, 'lazada_tab' => 'inactive']))
            ->assertOk()->assertSee('class="x-segment-bar"', false);
    }
}

<?php

namespace Tests\Feature;

use App\Extensions\ExtensionManager;
use App\Models\Admin\Permission;
use App\Models\Admin\UserGroup;
use App\Models\User;
use Extensions\Shopee\Models\ShopeeListing;
use Extensions\Shopee\Models\ShopeeListingLink;
use Extensions\Shopee\Models\ShopeeStore;
use Extensions\Shopee\Services\Shopee\ShopeeListingStates;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ShopeeListingStatusMenuTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $manager = $this->app->make(ExtensionManager::class);
        $manager->install('shopee');
        $manager->enable('shopee');
        $this->app->register(\Extensions\Shopee\ShopeeExtension::class);
        $this->app['router']->getRoutes()->refreshNameLookups();
        $this->artisan('permissions:sync-catalog');

        ShopeeStore::query()->create([
            'partner_id' => 1001, 'partner_key' => 'k', 'shop_id' => 2002,
            'access_token' => 't', 'refresh_token' => 'r', 'mode' => 'production',
        ]);
    }

    private function manager(): User
    {
        $group = UserGroup::create(['name' => 'Menu desk']);
        $group->permissions()->attach(Permission::whereIn('key', ['manage_shopee/product', 'view_shopee/product'])->pluck('id')->all());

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
        ShopeeListing::query()->create(['product_id' => $id]);

        return $id;
    }

    private function store(): void
    {
        $listedOk = $this->product('Listed and fine', 'SMN-1');
        ShopeeListingLink::query()->create(['product_id' => $listedOk, 'shopee_item_id' => 9001, 'sku' => 'SMN-1', 'live_status' => 'NORMAL', 'live_checked_at' => now()]);

        $listedFailed = $this->product('Listed but failed', 'SMN-2');
        ShopeeListingLink::query()->create(['product_id' => $listedFailed, 'shopee_item_id' => 9002, 'sku' => 'SMN-2', 'live_status' => 'NORMAL', 'live_checked_at' => now()]);
        app(ShopeeListingStates::class)->recordOutcome($listedFailed, 'Push failed: Category is invalid.');

        $this->product('Waiting for Shopee', 'SMN-3');
    }

    public function test_the_menu_sits_beside_the_tab_row_and_push_failed_combines_with_listed(): void
    {
        $this->store();
        $user = $this->manager();

        $page = $this->actingAs($user)->get(route('ext.shopee.products.index'))->assertOk();
        $page->assertSee('Filters')->assertSee('data-lsm', false)->assertDontSee('lsm-grp', false);
        $page->assertSee('All products')->assertSee('class="lss"', false);
        $page->assertDontSee('<select name="sync_status"', false);
        $page->assertSee('class="x-segment-bar"', false);
        $page->assertSee('x-segment__item', false);
        $page->assertSee('>Shopee ID<', false);
        $page->assertDontSee('cc-head-refresh', false);
        $page->assertSee('x-segment-group__refresh', false);
        $this->assertMatchesRegularExpression('/<td class="cc-col-chanid" data-label="Shopee ID">.*?>9001</s', $page->getContent(), 'the item id has its own column');
        $page->assertSee('shopee_tab=live', false);
        $page->assertSee('lsm-n lsm-n--bad">1<', false);

        $this->actingAs($user)->get(route('ext.shopee.products.index', ['sync_status' => 'uploaded']))
            ->assertOk()->assertSee('Listed and fine')->assertSee('Listed but failed')->assertDontSee('Waiting for Shopee');

        $this->actingAs($user)->get(route('ext.shopee.products.index', ['sync_status' => 'uploaded', 'failed' => 1]))
            ->assertOk()->assertSee('Listed but failed')->assertDontSee('Listed and fine')->assertDontSee('Waiting for Shopee')
            ->assertSee('Live on Shopee · Send failed');
    }

    public function test_the_pages_older_links_still_land_where_they_did(): void
    {
        $this->store();
        $user = $this->manager();

        $this->actingAs($user)->get(route('ext.shopee.products.index', ['sync_status' => 'listed']))
            ->assertOk()->assertSee('Listed and fine')->assertDontSee('Waiting for Shopee');

        $this->actingAs($user)->get(route('ext.shopee.products.index', ['sync_status' => 'not_listed']))
            ->assertOk()->assertSee('Waiting for Shopee')->assertDontSee('Listed and fine');

        $this->actingAs($user)->get(route('ext.shopee.products.index', ['sync_status' => 'error']))
            ->assertOk()->assertSee('Listed but failed')->assertDontSee('Listed and fine')->assertSee('matches: Send failed', false);

        $this->actingAs($user)->get(route('ext.shopee.products.index', ['sync_status' => 'listed_not_ready']))
            ->assertOk()->assertSee('Listed and fine')->assertDontSee('Waiting for Shopee');

        $this->actingAs($user)->get(route('ext.shopee.products.index', ['sync_status' => 'not_ready']))
            ->assertOk()->assertSee('Waiting for Shopee')->assertDontSee('Listed and fine');
    }
}

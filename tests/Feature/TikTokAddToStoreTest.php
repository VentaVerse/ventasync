<?php

namespace Tests\Feature;

use App\Extensions\ExtensionManager;
use App\Models\Admin\Permission;
use App\Models\Admin\UserGroup;
use App\Models\User;
use Extensions\TikTok\Models\TikTokListing;
use Extensions\TikTok\Models\TikTokProductGroup;
use Extensions\TikTok\Models\TikTokProductGroupProduct;
use Extensions\TikTok\Services\TikTokStoreProducts;
use Extensions\TikTok\Models\TikTokStore;
use Extensions\TikTok\TikTokExtension;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TikTokAddToStoreTest extends TestCase
{
    use RefreshDatabase;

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
            'mode' => 'production', 'store_name' => 'Gearshipper', 'app_key' => 'k', 'app_secret' => 's',
            'access_token' => 't', 'refresh_token' => 'r', 'shop_cipher' => 'c', 'expires_at' => now()->addDays(3),
        ]);
        $this->artisan('permissions:sync-catalog');
    }

    private function manager(): User
    {
        $group = UserGroup::create(['name' => 'TT add manager ' . uniqid()]);
        $group->permissions()->attach(
            Permission::whereIn('key', [
                'view_tiktok/dashboard', 'view_tiktok/product', 'manage_tiktok/product',
                'view_tiktok/product_group', 'manage_tiktok/product_group',
            ])->pluck('id')->all()
        );

        return User::factory()->create(['user_group_id' => $group->id]);
    }

    private function seedProduct(string $name, string $sku, int $status = 1): int
    {
        $pid = DB::table('products')->insertGetId([
            'sku' => $sku, 'quantity' => 5, 'price' => 100, 'status' => $status,
            'image' => '', 'weight' => 1, 'length' => 1, 'width' => 1, 'height' => 1, 'brand_id' => 0,
            'date_added' => now(), 'date_modified' => now(),
        ]);
        DB::table('product_descriptions')->insert([
            'product_id' => $pid, 'language_id' => (int) config('catalog.default_language_id'),
            'name' => $name, 'description' => '', 'meta_title' => '', 'meta_description' => '', 'meta_keyword' => '', 'tag' => '',
        ]);

        return $pid;
    }

    private function onStore(int $productId, ?int $storeId = null, array $extra = []): TikTokListing
    {
        return TikTokListing::create(array_merge(['store_id' => $storeId ?? $this->store->id, 'product_id' => $productId], $extra));
    }

    private function base(): string
    {
        return '/channels/tiktok/' . $this->store->id . '/products';
    }

    private function group(string $name = 'Helmets'): TikTokProductGroup
    {
        return TikTokProductGroup::create(['store_id' => $this->store->id, 'name' => $name]);
    }

    private function groupBase(int $groupId): string
    {
        return '/channels/tiktok/' . $this->store->id . '/product-groups/' . $groupId;
    }

    public function test_this_store_shows_only_products_this_store_carries(): void
    {
        $onStore = $this->seedProduct('On store widget', 'ON-1');
        $legacy = $this->seedProduct('Legacy pivot widget', 'LEG-1');
        $this->seedProduct('Catalog only widget', 'OFF-1');
        $this->onStore($onStore);
        TikTokProductGroupProduct::create(['tiktok_product_group_id' => $this->group()->id, 'product_id' => $legacy, 'tiktok_product_id' => 'tt-legacy', 'sync_status' => 'synced']);

        $html = $this->actingAs($this->manager())->get($this->base() . '?sync_status=all')->assertOk()->getContent();

        $this->assertStringContainsString('On store widget', $html);
        $this->assertStringNotContainsString('Legacy pivot widget', $html, 'a group member row alone does not put a product on this store');
        $this->assertStringNotContainsString('Catalog only widget', $html, 'a catalog product not on this store must not appear on This store');
    }

    public function test_a_new_store_lists_nothing_and_offers_the_add_panel(): void
    {
        $this->seedProduct('Catalog only widget', 'OFF-1');

        $html = $this->actingAs($this->manager())->get($this->base())->assertOk()->getContent();

        $this->assertStringContainsString('No products on this store yet', $html);
        $this->assertStringContainsString('data-add-panel-open', $html);
        $this->assertStringContainsString('id="tiktok-add-panel"', $html);
        $this->assertStringNotContainsString('<span>All products</span>', $html, 'the catalog framing is gone');
    }

    public function test_the_panel_is_not_rendered_for_a_read_only_operator(): void
    {
        $group = UserGroup::create(['name' => 'TT viewer ' . uniqid()]);
        $group->permissions()->attach(Permission::whereIn('key', ['view_tiktok/dashboard', 'view_tiktok/product'])->pluck('id')->all());
        $viewer = User::factory()->create(['user_group_id' => $group->id]);

        $html = $this->actingAs($viewer)->get($this->base())->assertOk()->getContent();

        $this->assertStringNotContainsString('data-add-panel-open', $html);
        $this->assertStringNotContainsString('id="tiktok-add-panel"', $html);
    }

    public function test_catalog_search_defaults_to_products_not_yet_on_this_store(): void
    {
        $onStore = $this->seedProduct('On store widget', 'ON-1');
        $this->seedProduct('Catalog only widget', 'OFF-1');
        $this->onStore($onStore);

        $r = $this->actingAs($this->manager())->getJson($this->base() . '/catalog-search')->assertOk();

        $names = collect($r->json('items'))->pluck('name')->all();
        $this->assertContains('Catalog only widget', $names);
        $this->assertNotContains('On store widget', $names);
        $this->assertSame(1, $r->json('total'));
    }

    public function test_catalog_search_can_show_everything_flagged(): void
    {
        $onStore = $this->seedProduct('On store widget', 'ON-1');
        $this->seedProduct('Catalog only widget', 'OFF-1');
        $this->onStore($onStore);

        $r = $this->actingAs($this->manager())->getJson($this->base() . '/catalog-search?all=1')->assertOk();

        $byName = collect($r->json('items'))->keyBy('name');
        $this->assertTrue($byName['On store widget']['on_store']);
        $this->assertFalse($byName['Catalog only widget']['on_store']);
    }

    public function test_catalog_search_narrows_and_skips_disabled_and_is_capped(): void
    {
        $this->seedProduct('Shimano Deore XT', 'SHI-XT');
        $this->seedProduct('Disabled thing', 'DIS-1', 0);
        for ($i = 1; $i <= 30; $i++) {
            $this->seedProduct('Widget ' . str_pad((string) $i, 2, '0', STR_PAD_LEFT), 'W-' . $i);
        }

        $r = $this->actingAs($this->manager())->getJson($this->base() . '/catalog-search?q=SHI-XT')->assertOk();
        $this->assertSame(['Shimano Deore XT'], collect($r->json('items'))->pluck('name')->all());

        $all = $this->actingAs($this->manager())->getJson($this->base() . '/catalog-search')->assertOk();
        $this->assertNotContains('Disabled thing', collect($all->json('items'))->pluck('name')->all());
        $this->assertSame(31, $all->json('total'));
        $this->assertSame(25, $all->json('shown'), 'a slide-over cannot list a whole catalog; it caps and names the total');
    }

    public function test_add_to_store_over_json_puts_the_product_on_the_store(): void
    {
        $pid = $this->seedProduct('Catalog only widget', 'OFF-1');

        $this->actingAs($this->manager())
            ->postJson($this->base() . '/' . $pid . '/add-to-store')
            ->assertOk()->assertJson(['ok' => true, 'product_id' => $pid, 'added' => true]);

        $row = TikTokListing::withoutGlobalScope('tiktokStore')->where('product_id', $pid)->first();
        $this->assertNotNull($row, 'the membership is a listing record for this store');
        $this->assertSame($this->store->id, (int) $row->store_id);
        $this->assertNull($row->tiktok_category_id, 'blank: the listing page fills it in');

        $html = $this->actingAs($this->manager())->get($this->base() . '?sync_status=all')->assertOk()->getContent();
        $this->assertStringContainsString('Catalog only widget', $html);

        $this->actingAs($this->manager())
            ->postJson($this->base() . '/' . $pid . '/add-to-store')
            ->assertOk()->assertJson(['added' => false]);
        $this->assertSame(1, TikTokListing::withoutGlobalScope('tiktokStore')->where('product_id', $pid)->count());
    }

    public function test_form_add_and_bulk_add_and_the_overflow_page(): void
    {
        $a = $this->seedProduct('Widget A', 'A-1');
        $b = $this->seedProduct('Widget B', 'B-1');

        $this->actingAs($this->manager())
            ->from($this->base() . '?list=add')
            ->post($this->base() . '/' . $a . '/add-to-store')
            ->assertRedirect()->assertSessionHas('status');
        $this->actingAs($this->manager())
            ->from($this->base() . '?list=add')
            ->post($this->base() . '/add-to-store', ['product_ids' => [$a, $b]])
            ->assertRedirect();
        $this->assertSame(2, TikTokListing::withoutGlobalScope('tiktokStore')->whereIn('product_id', [$a, $b])->where('store_id', $this->store->id)->count());

        $c = $this->seedProduct('Catalog only widget', 'OFF-1');
        $html = $this->actingAs($this->manager())->get($this->base() . '?list=add')->assertOk()->getContent();
        $this->assertStringContainsString('Catalog only widget', $html);
        $this->assertStringContainsString('Add to store', $html);
        $this->assertStringContainsString('Back to Products', $html);
    }

    public function test_remove_from_store_takes_the_product_off_the_store_freely(): void
    {
        $pid = $this->seedProduct('Live widget', 'LIVE-1');
        $this->onStore($pid, null, ['tiktok_product_id' => 'tt-901234', 'live_status' => 'ACTIVATE']);
        $group = $this->group();
        TikTokProductGroupProduct::create(['tiktok_product_group_id' => $group->id, 'product_id' => $pid, 'sync_status' => 'pending']);

        $html = $this->actingAs($this->manager())->get($this->base())->assertOk()->getContent();
        $this->assertStringContainsString('Remove from this channel', $html);
        $this->assertStringContainsString('tt-901234', $html);
        $this->assertStringContainsString('stays up, still orderable', $html);
        $this->assertStringContainsString('Use Delete from TikTok Shop for that', $html);

        $this->actingAs($this->manager())
            ->from($this->base())
            ->post($this->base() . '/' . $pid . '/remove-from-store')
            ->assertRedirect($this->base())->assertSessionHas('status');

        $this->assertSame(0, TikTokListing::withoutGlobalScope('tiktokStore')->where('product_id', $pid)->count(), 'the listing record is gone, so nothing is left to sync');
        $this->assertSame(0, TikTokProductGroupProduct::query()->where('product_id', $pid)->count(), 'its group membership went with it');

        $html = $this->actingAs($this->manager())->get($this->base())->assertOk()->getContent();
        $this->assertStringNotContainsString('Live widget', $html);
    }

    public function test_remove_from_store_cannot_reach_another_stores_product(): void
    {
        $other = TikTokStore::create([
            'mode' => 'production', 'store_name' => 'Outlet', 'app_key' => 'k', 'app_secret' => 's',
            'access_token' => 't', 'refresh_token' => 'r', 'shop_cipher' => 'c2', 'expires_at' => now()->addDays(3),
        ]);
        $pid = $this->seedProduct('Theirs', 'T-1');
        $this->onStore($pid, $other->id);

        $this->actingAs($this->manager())
            ->post($this->base() . '/' . $pid . '/remove-from-store')
            ->assertNotFound();

        $this->assertSame(1, TikTokListing::withoutGlobalScope('tiktokStore')->where('product_id', $pid)->count());
    }

    public function test_the_edit_form_is_the_groups_settings_only(): void
    {
        \Extensions\TikTok\Models\TikTokCategory::create(['id' => '900001', 'name' => 'Helmets', 'parent_id' => null, 'is_leaf' => true]);
        \Extensions\TikTok\Models\TikTokCategoryTemplate::create(['category_id' => '900001', 'attributes' => [], 'fetched_at' => now()]);
        $group = $this->group();
        $pid = $this->seedProduct('Already grouped', 'G-1');
        $this->onStore($pid);
        TikTokProductGroupProduct::create(['tiktok_product_group_id' => $group->id, 'product_id' => $pid, 'sync_status' => 'pending']);

        $html = $this->actingAs($this->manager())->get($this->groupBase($group->id) . '/edit')->assertOk()->getContent();

        $this->assertStringNotContainsString('gf-dual', $html);
        $this->assertStringNotContainsString('Products in this product group', $html);
        $this->assertStringNotContainsString('product_ids', $html);

        $this->actingAs($this->manager())
            ->put($this->groupBase($group->id), ['name' => 'Helmets renamed', 'tiktok_category_id' => '900001', 'product_ids' => []])
            ->assertRedirect();

        $this->assertSame('Helmets renamed', $group->fresh()->name);
        $this->assertSame(1, TikTokProductGroupProduct::query()->where('tiktok_product_group_id', $group->id)->where('product_id', $pid)->count(),
            'membership is the products page\'s business, not the form\'s');
    }
}

<?php

namespace Tests\Feature;

use App\Extensions\ExtensionManager;
use App\Models\Admin\Permission;
use App\Models\Admin\UserGroup;
use App\Models\Setting;
use App\Models\User;
use App\Services\PermissionCatalog;
use App\Support\Fulfillment\FulfillmentAccess;
use App\Support\Navigation;
use Extensions\Shopee\Models\ShopeeOrder;
use Extensions\Shopee\Models\ShopeeOrderProduct;
use Extensions\Shopee\Models\ShopeeStore;
use Extensions\Shopee\ShopeeExtension;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class FulfillmentAccessTest extends TestCase
{
    use RefreshDatabase;

    private ShopeeStore $alpha;

    private ShopeeStore $beta;

    protected function setUp(): void
    {
        parent::setUp();

        $manager = $this->app->make(ExtensionManager::class);
        $manager->install('shopee');
        $manager->enable('shopee');
        $this->app->register(ShopeeExtension::class);
        $this->app['router']->getRoutes()->refreshNameLookups();
        $this->app->forgetInstance(PermissionCatalog::class);
        $this->artisan('permissions:sync-catalog');

        $this->alpha = ShopeeStore::create(['mode' => 'production', 'store_name' => 'Alpha', 'enabled' => true]);
        $this->beta = ShopeeStore::create(['mode' => 'production', 'store_name' => 'Beta', 'enabled' => true]);
        Cache::flush();
    }

    private function user(array $keys = [], string $group = ''): User
    {
        $userGroup = UserGroup::create(['name' => $group !== '' ? $group : 'Group ' . uniqid()]);
        $userGroup->permissions()->attach(Permission::whereIn('key', $keys)->pluck('id')->all());

        return User::factory()->create(['user_group_id' => $userGroup->id]);
    }

    private function assign(User $user, ShopeeStore $store, string $level): void
    {
        DB::table('fulfillment_access')->insert([
            'user_id' => $user->id, 'channel' => 'shopee', 'store_id' => $store->id, 'level' => $level,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function order(ShopeeStore $store, string $sn): ShopeeOrder
    {
        $order = ShopeeOrder::create(['store_id' => $store->id, 'region' => 'ph', 'order_sn' => $sn, 'status' => 'READY_TO_SHIP',
            'order_created_at' => now(), 'raw' => ['order_status' => 'READY_TO_SHIP']]);
        ShopeeOrderProduct::create(['shopee_order_id' => $order->id, 'shopee_item_id' => 1, 'shopee_model_id' => 2,
            'sku' => 'SKU-' . $sn, 'name' => 'Item ' . $sn, 'quantity' => 2, 'price' => 100]);

        return $order;
    }

    private function settingsManager(): User
    {
        return $this->user(['manage_channels/settings']);
    }

    public function test_an_orders_level_user_sees_only_their_store_and_cannot_ship(): void
    {
        $packer = $this->user();
        $this->assign($packer, $this->alpha, FulfillmentAccess::ORDERS);
        $order = $this->order($this->alpha, 'ALPHA001');

        $html = $this->actingAs($packer)->get(route('channels.fulfillment'))->assertOk()->getContent();
        $this->assertStringContainsString('channel=shopee%3A' . $this->alpha->id, $html);
        $this->assertStringNotContainsString('channel=shopee%3A' . $this->beta->id, $html);

        $this->actingAs($packer)->get(route('channels.fulfillment', ['channel' => 'shopee:' . $this->alpha->id]))
            ->assertOk()->assertSee('ALPHA001');

        Http::fake();
        $this->actingAs($packer)
            ->postJson(route('ext.shopee.orders.ship', ['store' => $this->alpha->id, 'orderSn' => $order->order_sn]), ['shipping_type' => 'dropoff'])
            ->assertStatus(403)
            ->assertJson(['error' => 'permission_denied']);
        Http::assertNothingSent();
    }

    public function test_a_pack_level_user_works_their_store_only(): void
    {
        $packer = $this->user();
        $this->assign($packer, $this->alpha, FulfillmentAccess::PACK);
        $mine = $this->order($this->alpha, 'ALPHA002');
        $theirs = $this->order($this->beta, 'BETA002');

        $this->actingAs($packer)
            ->postJson(route('ext.shopee.orders.ship', ['store' => $this->alpha->id, 'orderSn' => $mine->order_sn]), ['shipping_type' => 'dropoff'])
            ->assertStatus(422)
            ->assertJson(['ok' => false]);

        $this->actingAs($packer)
            ->postJson(route('ext.shopee.orders.ship', ['store' => $this->beta->id, 'orderSn' => $theirs->order_sn]), ['shipping_type' => 'dropoff'])
            ->assertStatus(403);

        $this->actingAs($packer)
            ->postJson(route('ext.shopee.orders.ship', ['store' => $this->alpha->id, 'orderSn' => $theirs->order_sn]), ['shipping_type' => 'dropoff'])
            ->assertJson(['ok' => false]);
        $this->actingAs($packer)->get(route('ext.shopee.orders.show', ['store' => $this->alpha->id, 'orderSn' => $theirs->order_sn]))->assertNotFound();

        $this->actingAs($packer)->get(route('ext.shopee.orders.index', ['store' => $this->alpha->id]))->assertOk();
        $this->actingAs($packer)->get(route('ext.shopee.orders.index', ['store' => $this->beta->id]))->assertForbidden();

        $this->app->forgetInstance('shopee.route-store');
        $this->actingAs($packer)->post(route('fulfillment.print.pick', ['channel' => 'shopee']), ['ids' => [$mine->id]])
            ->assertOk()->assertSee('SKU-ALPHA002');
        $this->actingAs($packer)->post(route('fulfillment.print.pick', ['channel' => 'shopee']), ['ids' => [$mine->id, $theirs->id]])
            ->assertForbidden();

        Setting::singleton()->update(['packing_check' => true]);
        $this->actingAs($packer)->getJson(route('fulfillment.packing_check.show', ['channel' => 'shopee', 'order' => $mine->id]))->assertOk();
        $this->actingAs($packer)->getJson(route('fulfillment.packing_check.show', ['channel' => 'shopee', 'order' => $theirs->id]))->assertForbidden();
        $this->actingAs($packer)->getJson(route('fulfillment.packing_check.show', ['channel' => 'lazada', 'order' => $mine->id]))->assertForbidden();
    }

    public function test_an_order_of_another_store_is_not_found_through_your_own_store_on_tiktok_and_lazada(): void
    {
        $manager = $this->app->make(ExtensionManager::class);
        foreach (['tiktok' => \Extensions\TikTok\TikTokExtension::class, 'lazada' => \Extensions\Lazada\LazadaExtension::class] as $id => $provider) {
            $manager->install($id);
            $manager->enable($id);
            $this->app->register($provider);
        }
        $this->app['router']->getRoutes()->refreshNameLookups();
        $this->app->forgetInstance(PermissionCatalog::class);
        $this->artisan('permissions:sync-catalog');

        $packer = $this->user();

        $mineT = \Extensions\TikTok\Models\TikTokStore::create(['mode' => 'live', 'store_name' => 'TikTok one']);
        $theirsT = \Extensions\TikTok\Models\TikTokStore::create(['mode' => 'live', 'store_name' => 'TikTok two']);
        $orderT = \Extensions\TikTok\Models\TikTokOrder::create(['store_id' => $theirsT->id, 'order_id' => 'TT-OTHER', 'status' => 'AWAITING_SHIPMENT', 'raw' => []]);
        $mineL = \Extensions\Lazada\Models\LazadaStore::create(['mode' => 'live', 'store_name' => 'Lazada one']);
        $theirsL = \Extensions\Lazada\Models\LazadaStore::create(['mode' => 'live', 'store_name' => 'Lazada two']);
        $orderL = \Extensions\Lazada\Models\LazadaOrder::create(['store_id' => $theirsL->id, 'region' => 'ph', 'order_id' => '990001', 'status' => 'pending', 'raw' => []]);

        foreach ([['tiktok', $mineT->id], ['lazada', $mineL->id]] as [$channel, $storeId]) {
            DB::table('fulfillment_access')->insert(['user_id' => $packer->id, 'channel' => $channel, 'store_id' => $storeId,
                'level' => FulfillmentAccess::PACK, 'created_at' => now(), 'updated_at' => now()]);
        }

        $this->actingAs($packer)->get(route('ext.tiktok.orders.show', ['store' => $mineT->id, 'id' => $orderT->id]))->assertNotFound();
        $this->actingAs($packer)->post(route('ext.tiktok.orders.ship', ['store' => $mineT->id, 'id' => $orderT->id]))->assertNotFound();
        $this->actingAs($packer)->get(route('ext.tiktok.orders.show', ['store' => $theirsT->id, 'id' => $orderT->id]))->assertForbidden();

        $this->actingAs($packer)->get(route('ext.lazada.orders.show', ['store' => $mineL->id, 'orderId' => $orderL->order_id]))->assertNotFound();
        $this->actingAs($packer)->get(route('ext.lazada.orders.show', ['store' => $theirsL->id, 'orderId' => $orderL->order_id]))->assertForbidden();
    }

    public function test_an_assigned_user_never_reaches_listings_settings_or_the_channel_pages(): void
    {
        $packer = $this->user();
        $this->assign($packer, $this->alpha, FulfillmentAccess::PACK);
        $store = ['store' => $this->alpha->id];

        foreach (['ext.shopee.products.index', 'ext.shopee.settings.show', 'ext.shopee.categories.index', 'ext.shopee.logistics.index',
            'ext.shopee.watermarks.index', 'ext.shopee.vouchers.index', 'ext.shopee.description-templates.index'] as $name) {
            $this->actingAs($packer)->get(route($name, $store))->assertForbidden();
        }

        $this->actingAs($packer)->get(route('ext.shopee.dashboard', $store))->assertNotFound();
        $this->actingAs($packer)->get(route('channels.index'))->assertOk()->assertDontSee('Alpha');
        $this->actingAs($packer)->get(route('channels.settings'))->assertForbidden();
        $this->actingAs($packer)->postJson(route('ext.shopee.products.bulk_push', $store), ['ids' => [1]])->assertForbidden();
        $this->actingAs($packer)->postJson(route('ext.shopee.orders.reset', $store), [])->assertForbidden();
    }

    public function test_the_fulfillment_menu_item_follows_the_assignment(): void
    {
        $packer = $this->user();
        $nobody = $this->user();
        $this->assign($packer, $this->alpha, FulfillmentAccess::ORDERS);

        $this->actingAs($packer);
        $this->assertTrue(Navigation::allows('channels.fulfillment'));
        $this->assertFalse(Navigation::allows('channels.settings'));

        $this->actingAs($nobody);
        $this->assertFalse(Navigation::allows('channels.fulfillment'));
        $this->actingAs($nobody)->get(route('channels.fulfillment'))->assertForbidden();
    }

    public function test_a_channel_root_keeps_todays_behavior(): void
    {
        $reader = $this->user(['view_fulfillment', 'view_channel/shopee']);
        $writer = $this->user(['view_fulfillment', 'manage_channel/shopee']);
        $order = $this->order($this->beta, 'BETA003');

        $html = $this->actingAs($reader)->get(route('channels.fulfillment'))->assertOk()->getContent();
        $this->assertStringContainsString('channel=shopee%3A' . $this->alpha->id, $html);
        $this->assertStringContainsString('channel=shopee%3A' . $this->beta->id, $html);

        $this->actingAs($reader)
            ->postJson(route('ext.shopee.orders.ship', ['store' => $this->beta->id, 'orderSn' => $order->order_sn]), ['shipping_type' => 'dropoff'])
            ->assertStatus(403);
        $this->actingAs($writer)
            ->postJson(route('ext.shopee.orders.ship', ['store' => $this->beta->id, 'orderSn' => $order->order_sn]), ['shipping_type' => 'dropoff'])
            ->assertStatus(422);

        $this->assertSame(FulfillmentAccess::ORDERS, FulfillmentAccess::level($reader, 'shopee', $this->beta->id));
        $this->assertSame(FulfillmentAccess::PACK, FulfillmentAccess::level($writer, 'shopee', $this->beta->id));
        $this->actingAs($writer)->get(route('ext.shopee.products.index', ['store' => $this->beta->id]))->assertOk();
    }

    public function test_the_settings_page_saves_rows_per_store(): void
    {
        $boss = $this->settingsManager();
        $packer = $this->user([], 'Packers');
        $this->assign($packer, $this->beta, FulfillmentAccess::PACK);

        $page = $this->actingAs($boss)->get(route('channels.settings', ['user' => $packer->id]))->assertOk();
        $page->assertSee('See and pack')->assertSee('See orders')->assertSee('Alpha')->assertSee('Beta');
        $page->assertSee('name="access[shopee:' . $this->alpha->id . ']"', false);

        $this->actingAs($boss)->post(route('channels.settings.update'), [
            'user_id' => $packer->id,
            'access' => ['shopee:' . $this->alpha->id => 'read', 'shopee:' . $this->beta->id => 'none', 'shopee:999' => 'rw'],
        ])->assertRedirect(route('channels.settings', ['user' => $packer->id]))->assertSessionHas('status');

        $rows = DB::table('fulfillment_access')->where('user_id', $packer->id)->get();
        $this->assertCount(1, $rows);
        $this->assertSame([(int) $this->alpha->id, 'orders'], [(int) $rows[0]->store_id, $rows[0]->level]);

        $this->actingAs($boss)->post(route('channels.settings.update'), [
            'user_id' => $packer->id,
            'access' => ['shopee:' . $this->alpha->id => 'rw'],
        ]);
        $this->assertSame('pack', DB::table('fulfillment_access')->where('user_id', $packer->id)->value('level'));

        $this->actingAs($boss)->post(route('channels.settings.update'), ['user_id' => $packer->id, 'access' => ['shopee:' . $this->alpha->id => 'all']])
            ->assertSessionHasErrors('access.shopee:' . $this->alpha->id);
    }

    public function test_nobody_changes_their_own_rows_and_administrators_are_ignored(): void
    {
        $boss = $this->settingsManager();
        $admin = User::factory()->create(['user_group_id' => UserGroup::firstOrCreate(['name' => 'Administrator'])->id]);

        $page = $this->actingAs($boss)->get(route('channels.settings'))->assertOk();
        $this->assertStringNotContainsString('<option value="' . $boss->id . '"', $page->getContent());
        $this->assertStringNotContainsString('<option value="' . $admin->id . '"', $page->getContent());

        $this->actingAs($boss)->post(route('channels.settings.update'), [
            'user_id' => $boss->id,
            'access' => ['shopee:' . $this->alpha->id => 'rw'],
        ])->assertSessionHas('error');

        $this->actingAs($boss)->post(route('channels.settings.update'), [
            'user_id' => $admin->id,
            'access' => ['shopee:' . $this->alpha->id => 'rw'],
        ])->assertSessionHas('warning');

        $this->assertSame(0, DB::table('fulfillment_access')->count());

        $this->actingAs($boss)->get(route('channels.settings', ['user' => $boss->id]))
            ->assertOk()->assertDontSee('name="access[', false);
    }

    public function test_the_settings_page_needs_the_channel_settings_root(): void
    {
        $packer = $this->user();
        $reader = $this->user(['view_channels/settings']);
        $outsider = $this->user(['manage_channel/shopee', 'manage_fulfillment']);

        $this->actingAs($outsider)->get(route('channels.settings'))->assertForbidden();
        $this->actingAs($outsider)->post(route('channels.settings.update'), ['user_id' => $packer->id, 'access' => ['shopee:' . $this->alpha->id => 'rw']])
            ->assertSessionHas('error', "You don't have permission to change this.");

        $this->actingAs($reader)->get(route('channels.settings', ['user' => $packer->id]))->assertOk();
        $this->actingAs($reader)->post(route('channels.settings.update'), ['user_id' => $packer->id, 'access' => ['shopee:' . $this->alpha->id => 'rw']])
            ->assertSessionHas('error', "You don't have permission to change this.");

        $this->assertSame(0, DB::table('fulfillment_access')->count());

        $this->actingAs($reader);
        $this->assertTrue(Navigation::allows('channels.settings'));
    }

    public function test_a_new_store_starts_with_nobody_assigned(): void
    {
        $packer = $this->user();
        $this->assign($packer, $this->alpha, FulfillmentAccess::PACK);
        $this->assign($packer, $this->beta, FulfillmentAccess::PACK);

        $gamma = ShopeeStore::create(['mode' => 'production', 'store_name' => 'Gamma', 'enabled' => true]);

        $this->assertNull(FulfillmentAccess::level($packer, 'shopee', $gamma->id));
        $this->assertFalse(FulfillmentAccess::allows($packer, 'shopee', $gamma->id, false));

        $html = $this->actingAs($packer)->get(route('channels.fulfillment'))->assertOk()->getContent();
        $this->assertStringNotContainsString('channel=shopee%3A' . $gamma->id, $html);

        $page = $this->actingAs($this->settingsManager())->get(route('channels.settings', ['user' => $packer->id]))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/name="access\[shopee:' . $gamma->id . '\]" value="none"\s+checked/', $page);
    }
}

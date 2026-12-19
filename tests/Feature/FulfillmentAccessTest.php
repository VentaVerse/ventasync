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

    private function key(ShopeeStore $store): string
    {
        return 'shopee:' . $store->id;
    }

    private function save(User $as, array $access, array $extra = [])
    {
        return $this->actingAs($as)->post(route('channels.settings.update'), $extra + ['access' => $access]);
    }

    private function levels(User $user): array
    {
        return DB::table('fulfillment_access')->where('user_id', $user->id)->orderBy('store_id')
            ->pluck('level', 'store_id')->mapWithKeys(fn ($level, $store) => [(int) $store => $level])->all();
    }

    public function test_the_page_lists_every_store_once_and_the_people_once(): void
    {
        $boss = $this->settingsManager();
        $bea = $this->user([], 'Packers');
        $joy = $this->user([], 'Customer service');
        $this->assign($bea, $this->alpha, FulfillmentAccess::PACK);
        $this->assign($joy, $this->alpha, FulfillmentAccess::ORDERS);

        $html = $this->actingAs($boss)->get(route('channels.settings'))->assertOk()
            ->assertSee('Fulfillment access')->assertSee('View and pack')->assertSee('View orders')
            ->assertSee('Alpha')->assertSee('Beta')->assertSee('Count every item before booking')
            ->getContent();

        foreach ([$this->alpha, $this->beta] as $store) {
            $this->assertSame(1, substr_count($html, 'data-cs-store="' . $this->key($store) . '"'));
            $this->assertSame(1, substr_count($html, 'name="access[' . $this->key($store) . '][pack]"'));
            $this->assertSame(1, substr_count($html, 'name="access[' . $this->key($store) . '][orders]"'));
        }

        $this->assertSame(1, substr_count($html, 'id="cs-people"'));
        $this->assertSame(1, substr_count($html, 'id="cs-people-menu"'));
        $this->assertSame(1, substr_count($html, '"name":"' . $bea->name . '"'));
        $this->assertStringContainsString('name="access[' . $this->key($this->alpha) . '][pack]" value="' . $bea->id . '"', $html);
        $this->assertStringContainsString('name="access[' . $this->key($this->alpha) . '][orders]" value="' . $joy->id . '"', $html);
        $this->assertStringContainsString('name="access[' . $this->key($this->beta) . '][pack]" value=""', $html);
        $this->assertMatchesRegularExpression('/data-cs-gap-count>1</', $html);
    }

    public function test_the_page_reads_the_people_in_a_fixed_number_of_queries(): void
    {
        $boss = $this->settingsManager();
        $count = function () use ($boss) {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->actingAs($boss)->get(route('channels.settings'))->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };

        $this->assign($this->user(), $this->alpha, FulfillmentAccess::PACK);
        $count();
        $before = $count();

        foreach (range(1, 6) as $i) {
            $person = $this->user([], 'Group ' . $i);
            $store = ShopeeStore::create(['mode' => 'production', 'store_name' => 'Store ' . $i, 'enabled' => true]);
            $this->assign($person, $store, FulfillmentAccess::ORDERS);
        }
        Cache::flush();
        $count();

        $this->assertSame($before, $count());
    }

    public function test_a_person_is_assigned_moved_and_removed_through_the_page(): void
    {
        $boss = $this->settingsManager();
        $bea = $this->user([], 'Packers');
        $joy = $this->user([], 'Customer service');

        Setting::singleton()->update(['packing_check' => false]);

        $this->save($boss, [$this->key($this->alpha) => ['pack' => (string) $bea->id, 'orders' => (string) $joy->id]], ['packing_check' => '1'])
            ->assertRedirect(route('channels.settings'))->assertSessionHas('status', 'Channel settings saved.');
        $this->assertTrue((bool) Setting::singleton()->fresh()->packing_check, 'one Save keeps the switch and the access together');
        $this->assertSame([$this->alpha->id => 'pack'], $this->levels($bea));
        $this->assertSame([$this->alpha->id => 'orders'], $this->levels($joy));

        $this->save($boss, [$this->key($this->alpha) => ['pack' => $bea->id . ',' . $joy->id, 'orders' => '']]);
        $this->assertSame([$this->alpha->id => 'pack'], $this->levels($joy), 'moved to View and pack');
        $this->assertSame(1, DB::table('fulfillment_access')->where('user_id', $joy->id)->count());

        $this->save($boss, [$this->key($this->alpha) => ['pack' => (string) $joy->id, 'orders' => '']]);
        $this->assertSame([], $this->levels($bea), 'removed');
        $this->assertSame([$this->alpha->id => 'pack'], $this->levels($joy));

        $this->assertDatabaseHas('activity_logs', ['subject_type' => 'FulfillmentAccess', 'action' => 'updated']);
    }

    public function test_a_store_left_out_of_the_post_keeps_its_people(): void
    {
        $boss = $this->settingsManager();
        $bea = $this->user();
        $this->assign($bea, $this->beta, FulfillmentAccess::PACK);

        $this->save($boss, [$this->key($this->alpha) => ['pack' => (string) $bea->id, 'orders' => '']]);

        $this->assertSame([$this->alpha->id => 'pack', $this->beta->id => 'pack'], $this->levels($bea));
    }

    public function test_an_unchanged_save_writes_nothing(): void
    {
        $boss = $this->settingsManager();
        $bea = $this->user();
        $this->assign($bea, $this->alpha, FulfillmentAccess::PACK);
        $stamp = DB::table('fulfillment_access')->value('updated_at');

        $this->travel(5)->minutes();
        $this->save($boss, [$this->key($this->alpha) => ['pack' => (string) $bea->id, 'orders' => ''], $this->key($this->beta) => ['pack' => '', 'orders' => '']]);

        $this->assertSame($stamp, DB::table('fulfillment_access')->value('updated_at'));
        $this->assertDatabaseMissing('activity_logs', ['subject_type' => 'FulfillmentAccess']);
    }

    public function test_nobody_changes_their_own_rows_and_administrators_are_ignored(): void
    {
        $boss = $this->settingsManager();
        $admin = User::factory()->create(['user_group_id' => UserGroup::firstOrCreate(['name' => 'Administrator'])->id]);
        $bea = $this->user();
        $this->assign($boss, $this->alpha, FulfillmentAccess::PACK);

        $html = $this->actingAs($boss)->get(route('channels.settings'))->assertOk()->getContent();
        $this->assertStringNotContainsString('"id":' . $boss->id . ',', $html);
        $this->assertStringNotContainsString('"id":' . $admin->id . ',', $html);
        $this->assertStringContainsString('"id":' . $bea->id . ',', $html);
        $this->assertStringContainsString('name="access[' . $this->key($this->alpha) . '][pack]" value=""', $html);
        $this->assertStringContainsString('Administrators and you', $html);

        $this->save($boss, [
            $this->key($this->alpha) => ['pack' => $admin->id . ',' . $bea->id, 'orders' => ''],
            $this->key($this->beta) => ['pack' => (string) $boss->id, 'orders' => (string) $admin->id],
        ])->assertSessionHas('status');

        $this->assertSame([$this->alpha->id => 'pack'], $this->levels($boss), 'the saver keeps their own rows, and gains none');
        $this->assertSame([], $this->levels($admin));
        $this->assertSame([$this->alpha->id => 'pack'], $this->levels($bea));
    }

    public function test_unknown_stores_and_people_are_not_saved(): void
    {
        $boss = $this->settingsManager();
        $bea = $this->user();

        $this->save($boss, [
            'shopee:999' => ['pack' => (string) $bea->id, 'orders' => ''],
            'lazada:' . $this->alpha->id => ['pack' => (string) $bea->id, 'orders' => ''],
            $this->key($this->alpha) => ['pack' => '987654', 'orders' => ''],
        ])->assertSessionHas('status');

        $this->assertSame(0, DB::table('fulfillment_access')->count());
    }

    public function test_a_bad_post_saves_nothing(): void
    {
        $boss = $this->settingsManager();
        $bea = $this->user();
        Setting::singleton()->update(['packing_check' => false]);

        foreach ([
            [$this->key($this->alpha) => ['pack' => (string) $bea->id, 'orders' => (string) $bea->id]],
            [$this->key($this->alpha) => ['pack' => $bea->id . ';drop', 'orders' => '']],
            [$this->key($this->alpha) => ['pack' => (string) $bea->id, 'all' => '1']],
            [$this->key($this->alpha) => 'rw'],
            ['shopee.1' => ['pack' => (string) $bea->id]],
        ] as $access) {
            $this->save($boss, $access, ['packing_check' => '1'])->assertSessionHasErrors();
        }

        $this->assertSame(0, DB::table('fulfillment_access')->count());
        $this->assertFalse((bool) Setting::singleton()->fresh()->packing_check);
    }

    public function test_the_settings_page_needs_the_channel_settings_root(): void
    {
        $packer = $this->user();
        $reader = $this->user(['view_channels/settings']);
        $outsider = $this->user(['manage_channel/shopee', 'manage_fulfillment']);
        $post = [$this->key($this->alpha) => ['pack' => (string) $packer->id, 'orders' => '']];

        $this->actingAs($outsider)->get(route('channels.settings'))->assertForbidden();
        $this->save($outsider, $post)->assertSessionHas('error', "You don't have permission to change this.");

        $html = $this->actingAs($reader)->get(route('channels.settings'))->assertOk()->getContent();
        $this->assertStringContainsString('data-cs-add', $html);
        $this->assertStringContainsString('name="access[' . $this->key($this->alpha) . '][pack]"', $html);
        $this->save($reader, $post)->assertSessionHas('error', "You don't have permission to change this.");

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

        $page = $this->actingAs($this->settingsManager())->get(route('channels.settings'))->assertOk()->getContent();
        $this->assertStringContainsString('name="access[shopee:' . $gamma->id . '][pack]" value=""', $page);
        $this->assertStringContainsString('name="access[shopee:' . $gamma->id . '][orders]" value=""', $page);
        $this->assertMatchesRegularExpression('/class="cs-store is-gap" data-cs-store="shopee:' . $gamma->id . '"/', $page);
    }
}

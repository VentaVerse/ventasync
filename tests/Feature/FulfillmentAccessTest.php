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
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\Support\GrantsFulfillment;
use Tests\TestCase;

class FulfillmentAccessTest extends TestCase
{
    use GrantsFulfillment;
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
        $this->grantFulfillment($user, 'shopee', $store->id, $level);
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
            $this->grantFulfillment($packer, $channel, $storeId);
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
        $this->actingAs($packer)->postJson(route('ext.shopee.vouchers.store', $store), [])->assertForbidden();
    }

    public function test_the_fulfillment_menu_item_follows_the_door(): void
    {
        $packer = $this->user(['view_fulfillment']);
        $assignedOnly = $this->user();
        $this->assignFulfillment($assignedOnly, 'shopee', $this->alpha->id, FulfillmentAccess::PACK);

        $this->actingAs($packer);
        $this->assertTrue(Navigation::allows('channels.fulfillment'));
        $this->assertFalse(Navigation::allows('channels.settings'));

        $this->actingAs($assignedOnly);
        $this->assertFalse(Navigation::allows('channels.fulfillment'));
        $this->assertFalse(Navigation::allows('ext.shopee.orders.index', ['store' => $this->alpha->id]));
    }

    public function test_the_door_without_an_assignment_shows_the_empty_state_and_no_store(): void
    {
        $packer = $this->user(['view_fulfillment', 'manage_fulfillment']);
        $this->order($this->alpha, 'ALPHA010');

        $html = $this->actingAs($packer)->get(route('channels.fulfillment'))->assertOk()
            ->assertSee('No stores assigned yet')->assertSee('Contact your administrator.')
            ->assertDontSee('ALPHA010')
            ->getContent();
        $this->assertStringNotContainsString('channel=shopee%3A', $html);

        $this->actingAs($packer)->get(route('channels.fulfillment', ['channel' => 'shopee:' . $this->alpha->id]))
            ->assertOk()->assertDontSee('ALPHA010');
        $this->actingAs($packer)->get(route('ext.shopee.orders.index', ['store' => $this->alpha->id]))->assertForbidden();
        $this->assertNull(FulfillmentAccess::level($packer, 'shopee', $this->alpha->id));
    }

    public function test_a_channel_notice_shows_only_to_a_person_who_may_open_that_channel(): void
    {
        Cache::put('shopee_sync_paused:' . $this->beta->id, 'The sign-in has lapsed.', 600);

        $packer = $this->grantFulfillment($this->user(), 'shopee', $this->alpha->id);
        $this->actingAs($packer)->get(route('channels.fulfillment'))->assertOk()
            ->assertDontSee('Order sync paused')->assertDontSee('Beta');

        $manager = $this->user(['view_channel/shopee', 'view_fulfillment']);
        $this->actingAs($manager)->get(route('channels.fulfillment'))->assertOk()
            ->assertSee('Shopee (Beta): Order sync paused');
    }

    public function test_an_assignment_without_the_door_is_refused(): void
    {
        $packer = $this->user();
        $this->assignFulfillment($packer, 'shopee', $this->alpha->id, FulfillmentAccess::PACK);
        $order = $this->order($this->alpha, 'ALPHA011');

        $this->assertNull(FulfillmentAccess::level($packer, 'shopee', $this->alpha->id));
        $this->actingAs($packer)->get(route('channels.fulfillment'))->assertForbidden();
        $this->actingAs($packer)->get(route('ext.shopee.orders.index', ['store' => $this->alpha->id]))->assertForbidden();
        $this->actingAs($packer)->get(route('ext.shopee.orders.show', ['store' => $this->alpha->id, 'orderSn' => $order->order_sn]))->assertForbidden();
        $this->actingAs($packer)->postJson(route('fulfillment.print.pick', ['channel' => 'shopee']), ['ids' => [$order->id]])->assertForbidden();
    }

    public function test_a_read_door_and_a_pack_assignment_shows_the_buttons_and_refuses_the_write(): void
    {
        $packer = $this->openFulfillment($this->user(), 'view');
        $this->assignFulfillment($packer, 'shopee', $this->alpha->id, FulfillmentAccess::PACK);
        $order = $this->order($this->alpha, 'ALPHA012');

        $this->assertSame(FulfillmentAccess::ORDERS, FulfillmentAccess::level($packer, 'shopee', $this->alpha->id));

        $this->actingAs($packer)->get(route('channels.fulfillment', ['channel' => 'shopee:' . $this->alpha->id]))
            ->assertOk()->assertSee('ALPHA012')->assertSee('data-pc-channel="shopee" data-pc-order="' . $order->id . '"', false);

        Http::fake();
        $this->actingAs($packer)
            ->postJson(route('ext.shopee.orders.ship', ['store' => $this->alpha->id, 'orderSn' => $order->order_sn]), ['shipping_type' => 'dropoff'])
            ->assertStatus(403)
            ->assertJson(['error' => 'permission_denied', 'message' => "You don't have permission to change this."]);
        $this->actingAs($packer)
            ->from(route('channels.fulfillment'))
            ->post(route('ext.shopee.orders.ship', ['store' => $this->alpha->id, 'orderSn' => $order->order_sn]), ['shipping_type' => 'dropoff'])
            ->assertRedirect(route('channels.fulfillment'))
            ->assertSessionHas('error', "You don't have permission to change this.");
        Http::assertNothingSent();

        $this->assertSame('READY_TO_SHIP', $order->fresh()->status);
    }

    public function test_a_read_write_door_and_an_orders_assignment_is_view_only(): void
    {
        $packer = $this->openFulfillment($this->user(), 'manage');
        $this->assignFulfillment($packer, 'shopee', $this->alpha->id, FulfillmentAccess::ORDERS);
        $order = $this->order($this->alpha, 'ALPHA013');

        $this->assertSame(FulfillmentAccess::ORDERS, FulfillmentAccess::level($packer, 'shopee', $this->alpha->id));
        $this->actingAs($packer)->get(route('ext.shopee.orders.index', ['store' => $this->alpha->id]))->assertOk();

        Http::fake();
        $this->actingAs($packer)
            ->postJson(route('ext.shopee.orders.ship', ['store' => $this->alpha->id, 'orderSn' => $order->order_sn]), ['shipping_type' => 'dropoff'])
            ->assertStatus(403)
            ->assertJson(['error' => 'permission_denied']);
        Http::assertNothingSent();
        $this->assertSame('READY_TO_SHIP', $order->fresh()->status);
    }

    public function test_a_channel_root_no_longer_opens_fulfillment(): void
    {
        $writer = $this->user(['manage_channel/shopee']);
        $withDoor = $this->user(['manage_channel/shopee', 'view_fulfillment', 'manage_fulfillment']);
        $order = $this->order($this->beta, 'BETA003');

        $this->actingAs($writer)->get(route('channels.fulfillment'))->assertForbidden();
        $this->actingAs($writer)->get(route('ext.shopee.orders.index', ['store' => $this->beta->id]))->assertForbidden();
        $this->actingAs($writer)->get(route('ext.shopee.orders.returns', ['store' => $this->beta->id]))->assertForbidden();
        $this->actingAs($writer)
            ->postJson(route('ext.shopee.orders.ship', ['store' => $this->beta->id, 'orderSn' => $order->order_sn]), ['shipping_type' => 'dropoff'])
            ->assertStatus(403);
        $this->actingAs($writer)->get(route('ext.shopee.products.index', ['store' => $this->beta->id]))->assertOk();

        $this->actingAs($writer);
        $this->assertFalse(Navigation::allows('ext.shopee.orders.index', ['store' => $this->beta->id]));
        $groups = app(\App\Support\ChannelWorkspace::class)->groups(
            app(\App\Support\ChannelWorkspace::class)->card('shopee:' . $this->beta->id, $writer), $writer, 'shopee:' . $this->beta->id);
        $labels = collect($groups)->flatMap(fn ($g) => array_column($g['items'], 'label'))->all();
        $this->assertContains('Products', $labels);
        $this->assertNotContains('Orders', $labels);
        $this->assertNotContains('Returns', $labels);

        $this->actingAs($withDoor)->get(route('channels.fulfillment'))->assertOk()->assertSee('No stores assigned yet');
        $this->actingAs($withDoor)->get(route('ext.shopee.orders.index', ['store' => $this->beta->id]))->assertForbidden();
        $this->assertNull(FulfillmentAccess::level($withDoor, 'shopee', $this->beta->id));
    }

    public function test_an_assigned_person_sees_the_orders_entries_in_the_channel_workspace(): void
    {
        $packer = $this->user();
        $this->assign($packer, $this->alpha, FulfillmentAccess::ORDERS);
        $workspace = app(\App\Support\ChannelWorkspace::class);

        $this->actingAs($packer);
        $card = $workspace->cardForAuthorisedPage('shopee:' . $this->alpha->id, null);
        $labels = collect($workspace->groups($card, $packer, 'shopee:' . $this->alpha->id))->flatMap(fn ($g) => array_column($g['items'], 'label'))->all();
        $this->assertContains('Orders', $labels);
        $this->assertContains('Returns', $labels);
        $this->assertNotContains('Products', $labels);

        $card = $workspace->cardForAuthorisedPage('shopee:' . $this->beta->id, null);
        $labels = collect($workspace->groups($card, $packer, 'shopee:' . $this->beta->id))->flatMap(fn ($g) => array_column($g['items'], 'label'))->all();
        $this->assertNotContains('Orders', $labels);
    }

    public function test_an_administrator_needs_no_assignment(): void
    {
        $admin = User::factory()->create(['user_group_id' => UserGroup::firstOrCreate(['name' => 'Administrator'])->id]);
        $order = $this->order($this->beta, 'BETA004');

        $html = $this->actingAs($admin)->get(route('channels.fulfillment'))->assertOk()->assertDontSee('No stores assigned yet')->getContent();
        $this->assertStringContainsString('channel=shopee%3A' . $this->alpha->id, $html);
        $this->assertStringContainsString('channel=shopee%3A' . $this->beta->id, $html);
        $this->assertSame(FulfillmentAccess::PACK, FulfillmentAccess::level($admin, 'shopee', $this->beta->id));

        $this->actingAs($admin)
            ->postJson(route('ext.shopee.orders.ship', ['store' => $this->beta->id, 'orderSn' => $order->order_sn]), ['shipping_type' => 'dropoff'])
            ->assertStatus(422);
    }

    private function carryOver(): void
    {
        (require base_path('database/migrations/2026_12_19_000004_channel_roots_carry_over_to_fulfillment_access.php'))->up();
    }

    private function groupKeys(User $user): array
    {
        return $user->userGroup->permissions()->pluck('key')->sort()->values()->all();
    }

    public function test_the_carry_over_turns_channel_roots_into_assignments_once(): void
    {
        $reader = $this->user(['view_channel/shopee'], 'Customer service');
        $readerTwo = User::factory()->create(['user_group_id' => $reader->user_group_id]);
        $writer = $this->user(['view_channel/shopee', 'manage_channel/shopee'], 'Packers');
        $raised = User::factory()->create(['user_group_id' => $writer->user_group_id]);
        $kept = User::factory()->create(['user_group_id' => $reader->user_group_id]);
        $admin = User::factory()->create(['user_group_id' => UserGroup::firstOrCreate(['name' => 'Administrator'])->id]);
        $admin->userGroup->permissions()->syncWithoutDetaching(Permission::where('key', 'manage_channel/shopee')->pluck('id')->all());
        $outsider = $this->user(['view_catalog/product']);

        $this->assignFulfillment($raised, 'shopee', $this->alpha->id, FulfillmentAccess::ORDERS);
        $this->assignFulfillment($kept, 'shopee', $this->beta->id, FulfillmentAccess::PACK);
        $adminKeys = $this->groupKeys($admin);

        $this->carryOver();
        $first = DB::table('fulfillment_access')->orderBy('id')->get(['user_id', 'channel', 'store_id', 'level'])->map(fn ($r) => (array) $r)->all();
        $this->carryOver();

        $this->assertSame($first, DB::table('fulfillment_access')->orderBy('id')->get(['user_id', 'channel', 'store_id', 'level'])->map(fn ($r) => (array) $r)->all(), 'a second run changes nothing');

        $both = [$this->alpha->id => 'orders', $this->beta->id => 'orders'];
        $this->assertSame($both, $this->levels($reader));
        $this->assertSame($both, $this->levels($readerTwo));
        $this->assertSame([$this->alpha->id => 'orders', $this->beta->id => 'pack'], $this->levels($kept), 'an existing higher assignment is not lowered');
        $this->assertSame([$this->alpha->id => 'pack', $this->beta->id => 'pack'], $this->levels($writer));
        $this->assertSame([$this->alpha->id => 'pack', $this->beta->id => 'pack'], $this->levels($raised), 'an orders row is raised to pack');
        $this->assertSame([], $this->levels($admin));
        $this->assertSame([], $this->levels($outsider));

        $this->assertContains('view_fulfillment', $this->groupKeys($reader));
        $this->assertNotContains('manage_fulfillment', $this->groupKeys($reader));
        $this->assertContains('view_fulfillment', $this->groupKeys($writer));
        $this->assertContains('manage_fulfillment', $this->groupKeys($writer));
        $this->assertNotContains('view_fulfillment', $this->groupKeys($outsider));
        $this->assertSame($adminKeys, $this->groupKeys($admin));

        $this->assertSame(1, DB::table('user_group_permissions')->where('user_group_id', $writer->user_group_id)
            ->whereIn('permission_id', Permission::where('key', 'manage_fulfillment')->pluck('id'))->count());

        $this->assertSame(FulfillmentAccess::PACK, FulfillmentAccess::level($writer->fresh(), 'shopee', $this->beta->id));
        $this->assertSame(FulfillmentAccess::ORDERS, FulfillmentAccess::level($kept->fresh(), 'shopee', $this->beta->id), 'the door caps the kept pack row');
    }

    public function test_the_carry_over_does_nothing_without_stores(): void
    {
        $reader = $this->user(['view_channel/shopee']);
        ShopeeStore::query()->delete();

        $this->carryOver();

        $this->assertSame(0, DB::table('fulfillment_access')->count());
        $this->assertNotContains('view_fulfillment', $this->groupKeys($reader));
    }

    private function appToken(User $user): string
    {
        $user->forceFill(['username' => 'app' . $user->id, 'password' => Hash::make('secret-pass')])->save();

        return (string) $this->postJson('/api/login', ['username' => 'app' . $user->id, 'password' => 'secret-pass'])->assertOk()->json('token');
    }

    private function phone(string $token)
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeaders(['Authorization' => 'Bearer ' . $token, 'Accept' => 'application/json']);
    }

    public function test_the_mobile_app_door_follows_the_same_rule(): void
    {
        $mine = $this->order($this->alpha, 'ALPHA020');
        $theirs = $this->order($this->beta, 'BETA020');

        $channelOnly = $this->appToken($this->user(['manage_channel/shopee']));
        $this->phone($channelOnly)->getJson('/api/app/v1/marketplace/shopee/orders')->assertForbidden();
        $this->phone($channelOnly)->getJson('/api/app/v1/marketplace/shopee/orders/' . $mine->id)->assertForbidden();
        $this->phone($channelOnly)->getJson('/api/app/v1/channels')->assertOk()->assertExactJson([]);

        $reader = $this->user();
        $this->openFulfillment($reader, 'view');
        $this->assignFulfillment($reader, 'shopee', $this->alpha->id, FulfillmentAccess::PACK);
        $readerToken = $this->appToken($reader);

        $list = $this->phone($readerToken)->getJson('/api/app/v1/marketplace/shopee/orders')->assertOk()->json('data');
        $this->assertSame(['ALPHA020'], array_column($list, 'order_id'));
        $this->phone($readerToken)->getJson('/api/app/v1/marketplace/shopee/orders?store=' . $this->beta->id)->assertForbidden();
        $this->phone($readerToken)->getJson('/api/app/v1/marketplace/shopee/orders/' . $mine->id)->assertOk()->assertJsonPath('order_id', 'ALPHA020');
        $this->phone($readerToken)->getJson('/api/app/v1/marketplace/shopee/orders/' . $theirs->id)->assertForbidden();
        $this->phone($readerToken)->getJson('/api/app/v1/channels/shopee/stores')->assertOk()
            ->assertExactJson([['id' => $this->alpha->id, 'name' => 'Alpha']]);

        Http::fake();
        $this->phone($readerToken)->postJson('/api/app/v1/marketplace/shopee/orders/' . $mine->id . '/ship', ['shipping_type' => 'dropoff'])
            ->assertForbidden()->assertJsonPath('error', 'permission_denied');

        $packer = $this->user();
        $this->grantFulfillment($packer, 'shopee', $this->alpha->id, FulfillmentAccess::PACK);
        $packerToken = $this->appToken($packer);
        $this->phone($packerToken)->postJson('/api/app/v1/marketplace/shopee/orders/' . $theirs->id . '/ship', ['shipping_type' => 'dropoff'])
            ->assertForbidden();
        $this->phone($packerToken)->postJson('/api/app/v1/marketplace/shopee/orders/' . $mine->id . '/ship', ['shipping_type' => 'dropoff'])
            ->assertStatus(422);
        Http::assertNothingSent();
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

    public function test_the_mobile_app_venta_cart_door_follows_the_same_rule(): void
    {
        $manager = $this->app->make(ExtensionManager::class);
        $manager->install('ventacart');
        $manager->enable('ventacart');
        $this->app->register(\Extensions\VentaCart\VentaCartExtension::class);
        $this->app['router']->getRoutes()->refreshNameLookups();
        $this->app->forgetInstance(PermissionCatalog::class);
        $this->artisan('permissions:sync-catalog');

        $mine = \Extensions\VentaCart\Models\VentaCartStore::create(['store_name' => 'Mine', 'base_url' => 'https://mine.test', 'api_token' => 'a', 'enabled' => true]);
        $theirs = \Extensions\VentaCart\Models\VentaCartStore::create(['store_name' => 'Theirs', 'base_url' => 'https://theirs.test', 'api_token' => 'b', 'enabled' => true]);

        $channelOnly = $this->appToken($this->user(['manage_channel/ventacart']));
        $this->phone($channelOnly)->getJson('/api/app/v1/ventacart/' . $mine->id . '/orders')->assertForbidden()->assertJsonPath('error', 'permission_denied');
        $this->phone($channelOnly)->getJson('/api/app/v1/ventacart-stores')->assertForbidden();

        $reader = $this->user();
        $this->openFulfillment($reader, 'view');
        $this->assignFulfillment($reader, 'ventacart', $mine->id, FulfillmentAccess::PACK);
        $token = $this->appToken($reader);

        $this->phone($token)->getJson('/api/app/v1/ventacart/' . $mine->id . '/orders')->assertOk();
        $this->phone($token)->getJson('/api/app/v1/ventacart/' . $theirs->id . '/orders')->assertForbidden();
        $this->phone($token)->getJson('/api/app/v1/ventacart-stores')->assertOk()->assertExactJson([['id' => $mine->id, 'name' => 'Mine']]);
        Http::fake();
        $this->assertNotSame(403, $this->phone($token)->getJson('/api/app/v1/ventacart/' . $mine->id . '/pickup-addresses')->getStatusCode());
        $this->phone($token)->getJson('/api/app/v1/ventacart/' . $theirs->id . '/pickup-addresses')->assertForbidden();

        $this->phone($token)->postJson('/api/app/v1/ventacart/' . $mine->id . '/orders/1/book', [])
            ->assertForbidden()->assertJsonPath('message', "You don't have permission to change this.");
        Http::assertNotSent(fn ($request) => ! str_contains($request->url(), 'mine.test') || str_contains($request->url(), 'book'));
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

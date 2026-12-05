<?php

namespace Tests\Feature;

use App\Channels\OrderTab;
use App\Extensions\ExtensionManager;
use App\Models\Admin\Permission;
use App\Models\Admin\UserGroup;
use App\Models\User;
use Extensions\Lazada\LazadaExtension;
use Extensions\Lazada\Models\LazadaOrder;
use Extensions\Lazada\Models\LazadaOrderProduct;
use Extensions\Lazada\Models\LazadaStore;
use Extensions\Shopee\Models\ShopeeOrder;
use Extensions\Shopee\Models\ShopeeStore;
use Extensions\Shopee\ShopeeExtension;
use Extensions\TikTok\Models\TikTokOrder;
use Extensions\TikTok\Models\TikTokStore;
use Extensions\TikTok\TikTokExtension;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FulfillmentOverdueHandoverTest extends TestCase
{
    use RefreshDatabase;

    private function install(string $id, string $provider): void
    {
        $manager = $this->app->make(ExtensionManager::class);
        $manager->install($id);
        $manager->enable($id);
        $this->app->register($provider);
        $this->app['router']->getRoutes()->refreshNameLookups();
    }

    private function stages(object $extension, int $storeId): array
    {
        $tab = collect($extension->orderTabs())->first(fn (OrderTab $t) => str_ends_with($t->id, ':' . $storeId));
        $this->assertNotNull($tab, 'the store has an order tab');

        return collect($tab->stageCounts())->keyBy('key')->all();
    }

    public function test_shopee_counts_a_handover_order_past_its_ship_by_as_overdue(): void
    {
        $this->install('shopee', ShopeeExtension::class);
        $store = ShopeeStore::create(['mode' => 'live', 'store_name' => 'Main store']);
        foreach ([['LATE', 'PROCESSED', -3600], ['SOON', 'PROCESSED', 7200], ['RETRY', 'RETRY_SHIP', -60], ['PACK', 'READY_TO_SHIP', -3600], ['NONE', 'PROCESSED', null]] as [$sn, $status, $shift]) {
            ShopeeOrder::create(['store_id' => $store->id, 'region' => 'ph', 'order_sn' => $sn, 'status' => $status,
                'raw' => $shift === null ? [] : ['ship_by_date' => time() + $shift]]);
        }

        $stages = $this->stages($this->app->getProvider(ShopeeExtension::class), $store->id);
        $this->assertSame(4, $stages['to_handover']['count']);
        $this->assertSame(2, $stages['to_handover']['overdue'], 'two handover orders are past their ship-by; one with no ship-by is not counted');
        $this->assertSame(0, $stages['to_pack']['overdue'], 'only the handover stage counts what is late');

        $group = UserGroup::create(['name' => 'Overdue readers']);
        $group->permissions()->attach(Permission::whereIn('key', ['manage_fulfillment', 'view_channel/shopee'])->pluck('id')->all());
        $user = User::factory()->create(['user_group_id' => $group->id]);
        $html = $this->actingAs($user)->get('/channels/fulfillment?channel=shopee:' . $store->id)->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/<span class="tab__count tab__count--bad" title="2 past the ship-by time">4<\/span><span class="fq-tab__label">to handover<\/span>/', $html);
        $this->assertMatchesRegularExpression('/<span class="tab__count">1<\/span><span class="fq-tab__label">to pack<\/span>/', $html);
    }

    public function test_lazada_counts_overdue_from_the_same_ship_by_the_queue_chip_reads(): void
    {
        $this->install('lazada', LazadaExtension::class);
        $store = LazadaStore::create(['mode' => 'live', 'store_name' => 'Main store']);
        $late = LazadaOrder::create(['store_id' => $store->id, 'region' => 'ph', 'order_id' => '660000000001', 'status' => 'ready_to_ship', 'order_created_at' => now(), 'raw' => []]);
        LazadaOrderProduct::create(['lazada_order_id' => $late->id, 'order_item_id' => 1, 'sku' => 'A', 'name' => 'A', 'quantity' => 1, 'raw' => ['sla_time_stamp' => (string) ((time() - 600) * 1000)]]);
        LazadaOrder::create(['store_id' => $store->id, 'region' => 'ph', 'order_id' => '660000000002', 'status' => 'ready_to_ship', 'order_created_at' => now(),
            'raw' => ['_detail' => ['fulfillment_sla' => 'Ship by ' . date('Y-m-d H:i:s', time() + 86400)]]]);
        LazadaOrder::create(['store_id' => $store->id, 'region' => 'ph', 'order_id' => '660000000003', 'status' => 'pending', 'order_created_at' => now(),
            'raw' => ['promised_shipping_time' => (string) (time() - 600)]]);

        $this->assertSame(time() - 600, $late->fresh()->shipBy(), 'a millisecond stamp reads as seconds');

        $stages = $this->stages($this->app->getProvider(LazadaExtension::class), $store->id);
        $this->assertSame(2, $stages['to_handover']['count']);
        $this->assertSame(1, $stages['to_handover']['overdue']);
        $this->assertSame(0, $stages['to_pack']['overdue']);
    }

    public function test_tiktok_counts_an_awaiting_collection_order_past_its_sla_as_overdue(): void
    {
        $this->install('tiktok', TikTokExtension::class);
        $store = TikTokStore::create(['mode' => 'live', 'store_name' => 'Main store']);
        TikTokOrder::create(['store_id' => $store->id, 'order_id' => '770000000001', 'status' => 'AWAITING_COLLECTION', 'raw' => ['tts_sla_time' => time() - 60]]);
        TikTokOrder::create(['store_id' => $store->id, 'order_id' => '770000000002', 'status' => 'AWAITING_COLLECTION', 'raw' => ['tts_sla_time' => time() + 3600]]);
        TikTokOrder::create(['store_id' => $store->id, 'order_id' => '770000000003', 'status' => 'AWAITING_SHIPMENT', 'raw' => ['tts_sla_time' => time() - 60]]);

        $stages = $this->stages($this->app->getProvider(TikTokExtension::class), $store->id);
        $this->assertSame(2, $stages['to_handover']['count']);
        $this->assertSame(1, $stages['to_handover']['overdue']);
        $this->assertSame(0, $stages['to_pack']['overdue']);
    }
}

<?php

namespace Tests\Feature;

use App\Extensions\ExtensionManager;
use App\Models\Admin\Permission;
use App\Models\Admin\UserGroup;
use App\Models\User;
use App\Services\PermissionCatalog;
use App\Support\Fulfillment\FulfillmentAccess;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\Support\GrantsFulfillment;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class FulfillmentOrderRoutesTest extends TestCase
{
    use GrantsFulfillment;
    use RefreshDatabase;

    private const REFUSAL = "You don't have permission to change this.";

    protected function setUp(): void
    {
        parent::setUp();

        $manager = $this->app->make(ExtensionManager::class);
        foreach ([
            'shopee' => \Extensions\Shopee\ShopeeExtension::class,
            'lazada' => \Extensions\Lazada\LazadaExtension::class,
            'tiktok' => \Extensions\TikTok\TikTokExtension::class,
            'ventacart' => \Extensions\VentaCart\VentaCartExtension::class,
            'woocommerce' => \Extensions\WooCommerce\WooCommerceExtension::class,
            'shopify' => \Extensions\Shopify\ShopifyExtension::class,
            'magento' => \Extensions\Magento\MagentoExtension::class,
            'pedallion' => \Extensions\pedallion\PedallionExtension::class,
        ] as $id => $provider) {
            $manager->install($id);
            $manager->enable($id);
            $this->app->register($provider);
        }
        $this->app['router']->getRoutes()->refreshNameLookups();
        $this->app->forgetInstance(PermissionCatalog::class);
        $this->artisan('permissions:sync-catalog');
        Cache::flush();
        Http::fake();
    }

    private function person(array $keys = []): User
    {
        $group = UserGroup::create(['name' => 'Group ' . uniqid()]);
        $group->permissions()->attach(Permission::whereIn('key', $keys)->pluck('id')->all());

        return User::factory()->create(['user_group_id' => $group->id]);
    }

    private function packer(string $channel, int $storeId): User
    {
        return $this->grantFulfillment($this->person(), $channel, $storeId, FulfillmentAccess::PACK);
    }

    private function refused($response): void
    {
        $response->assertRedirect()->assertSessionHas('error', self::REFUSAL);
    }

    private function exists(Model $row): bool
    {
        return $row->newQueryWithoutScopes()->whereKey($row->getKey())->exists();
    }

    public function test_shopee_reset_follows_fulfillment_access_and_stays_in_its_store(): void
    {
        $alpha = \Extensions\Shopee\Models\ShopeeStore::create(['mode' => 'production', 'store_name' => 'Alpha', 'enabled' => true]);
        $beta = \Extensions\Shopee\Models\ShopeeStore::create(['mode' => 'production', 'store_name' => 'Beta', 'enabled' => true]);
        $mine = \Extensions\Shopee\Models\ShopeeOrder::create(['store_id' => $alpha->id, 'region' => 'ph', 'order_sn' => 'SA1', 'status' => 'READY_TO_SHIP', 'raw' => []]);
        $theirs = \Extensions\Shopee\Models\ShopeeOrder::create(['store_id' => $beta->id, 'region' => 'ph', 'order_sn' => 'SB1', 'status' => 'READY_TO_SHIP', 'raw' => []]);
        $post = ['confirm' => 'RESET', 'password' => 'password'];

        $this->refused($this->actingAs($this->person(['manage_channel/shopee']))->post(route('ext.shopee.orders.reset', ['store' => $alpha->id]), $post));
        $this->assertTrue($this->exists($mine));

        $this->refused($this->actingAs($this->packer('shopee', $beta->id))->post(route('ext.shopee.orders.reset', ['store' => $alpha->id]), $post));
        $this->assertTrue($this->exists($mine));

        $this->actingAs($this->packer('shopee', $alpha->id))->post(route('ext.shopee.orders.reset', ['store' => $alpha->id]), $post)
            ->assertSessionMissing('error');
        $this->assertFalse($this->exists($mine));
        $this->assertTrue($this->exists($theirs), 'a reset never reaches another store');
    }

    public function test_lazada_reset_cancel_and_cancel_reasons_follow_fulfillment_access(): void
    {
        $alpha = \Extensions\Lazada\Models\LazadaStore::create(['mode' => 'live', 'store_name' => 'Alpha', 'region' => 'ph', 'enabled' => true]);
        $beta = \Extensions\Lazada\Models\LazadaStore::create(['mode' => 'live', 'store_name' => 'Beta', 'region' => 'ph', 'enabled' => true]);
        $mine = \Extensions\Lazada\Models\LazadaOrder::create(['store_id' => $alpha->id, 'region' => 'ph', 'order_id' => '1001', 'status' => 'pending', 'raw' => []]);
        $theirs = \Extensions\Lazada\Models\LazadaOrder::create(['store_id' => $beta->id, 'region' => 'ph', 'order_id' => '2001', 'status' => 'pending', 'raw' => []]);
        $store = ['store' => $alpha->id];
        $root = $this->person(['view_channel/lazada', 'manage_channel/lazada']);
        $packer = $this->packer('lazada', $alpha->id);

        $this->actingAs($root)->getJson(route('ext.lazada.orders.cancel_reasons', $store + ['orderId' => '1001']))
            ->assertForbidden()->assertJson(['error' => 'permission_denied', 'message' => self::REFUSAL]);
        $this->refused($this->actingAs($root)->post(route('ext.lazada.orders.cancel', $store + ['orderId' => '1001']), ['reason_id' => 1]));
        $this->refused($this->actingAs($root)->post(route('ext.lazada.orders.reset', $store), ['confirm' => 'RESET', 'password' => 'password']));
        $this->assertSame('pending', $mine->fresh()->status);
        $this->assertTrue($this->exists($mine));

        $this->assertNotSame(403, $this->actingAs($packer)->getJson(route('ext.lazada.orders.cancel_reasons', $store + ['orderId' => '1001']))->getStatusCode());
        $this->actingAs($packer)->getJson(route('ext.lazada.orders.cancel_reasons', ['store' => $beta->id, 'orderId' => '2001']))->assertForbidden();
        $this->actingAs($packer)->post(route('ext.lazada.orders.cancel', $store + ['orderId' => '1001']), ['reason_id' => 1])
            ->assertSessionMissing('error');

        $this->actingAs($packer)->post(route('ext.lazada.orders.reset', $store), ['confirm' => 'RESET', 'password' => 'password'])
            ->assertSessionMissing('error');
        $this->assertFalse($this->exists($mine));
        $this->assertTrue($this->exists($theirs), 'a reset never reaches another store');
    }

    public static function deletions(): array
    {
        return [
            'woocommerce' => ['woocommerce'],
            'ventacart' => ['ventacart'],
            'magento' => ['magento'],
            'shopify' => ['shopify'],
            'pedallion' => ['pedallion'],
            'lazada' => ['lazada'],
            'shopee' => ['shopee'],
            'tiktok' => ['tiktok'],
        ];
    }

    private function storeAndOrder(string $channel, string $name, int $n): array
    {
        return match ($channel) {
            'woocommerce' => [$s = \Extensions\WooCommerce\Models\WooCommerceStore::create(['store_name' => $name, 'base_url' => 'https://' . $n . '.test', 'enabled' => true]),
                \Extensions\WooCommerce\Models\WooCommerceOrder::query()->withoutGlobalScopes()->create(['store_id' => $s->id, 'woo_order_id' => $n, 'woo_order_number' => (string) $n, 'status' => 'processing'])],
            'ventacart' => [$s = \Extensions\VentaCart\Models\VentaCartStore::create(['store_name' => $name, 'base_url' => 'https://' . $n . '.test', 'api_token' => 't', 'enabled' => true]),
                \Extensions\VentaCart\Models\VentaCartOrder::create(['store_id' => $s->id, 'ventacart_order_id' => $n, 'ventacart_order_number' => $n, 'status' => 'processing', 'raw' => []])],
            'magento' => [$s = \Extensions\Magento\Models\MagentoStore::create(['store_name' => $name, 'base_url' => 'https://' . $n . '.test', 'enabled' => true]),
                \Extensions\Magento\Models\MagentoOrder::query()->withoutGlobalScopes()->create(['store_id' => $s->id, 'magento_order_id' => $n, 'status' => 'processing'])],
            'shopify' => [$s = \Extensions\Shopify\Models\ShopifyStore::create(['store_name' => $name, 'shop_domain' => $n . '.myshopify.com', 'access_token' => 't']),
                \Extensions\Shopify\Models\ShopifyOrder::create(['store_id' => $s->id, 'shopify_order_id' => $n, 'order_number' => (string) $n])],
            'pedallion' => [$s = \Extensions\pedallion\Models\PedallionStore::create(['store_name' => $name, 'base_url' => 'https://' . $n . '.test']),
                \Extensions\pedallion\Models\PedallionOrder::create(['store_id' => $s->id, 'order_number' => 'P' . $n, 'status' => 'processing'])],
            'lazada' => [$s = \Extensions\Lazada\Models\LazadaStore::create(['mode' => 'production', 'store_name' => $name, 'region' => 'ph', 'enabled' => true]),
                $this->storeAndOrderOn($channel, $s, $n)],
            'shopee' => [$s = \Extensions\Shopee\Models\ShopeeStore::create(['mode' => 'production', 'store_name' => $name, 'enabled' => true]),
                $this->storeAndOrderOn($channel, $s, $n)],
            'tiktok' => [$s = \Extensions\TikTok\Models\TikTokStore::create(['mode' => 'production', 'store_name' => $name, 'enabled' => true]),
                $this->storeAndOrderOn($channel, $s, $n)],
        };
    }

    #[DataProvider('deletions')]
    public function test_order_deletes_follow_fulfillment_access_and_stay_in_their_store(string $channel): void
    {
        [$alpha, $mine] = $this->storeAndOrder($channel, 'Alpha', 101);
        [$beta, $theirs] = $this->storeAndOrder($channel, 'Beta', 202);
        $destroy = route('ext.' . $channel . '.orders.destroy', ['store' => $alpha->id, 'order' => $mine->id]);

        $root = $this->person(['view_channel/' . $channel, 'manage_channel/' . $channel]);
        $this->refused($this->actingAs($root)->delete($destroy));
        $this->assertTrue($this->exists($mine));

        $reader = $this->openFulfillment($this->person(), 'view');
        $this->assignFulfillment($reader, $channel, $alpha->id, FulfillmentAccess::PACK);
        $this->refused($this->actingAs($reader)->delete($destroy));
        $this->assertTrue($this->exists($mine), 'Read on the door caps a pack assignment');

        $packer = $this->packer($channel, $alpha->id);
        $this->actingAs($packer)->delete(route('ext.' . $channel . '.orders.destroy', ['store' => $alpha->id, 'order' => $theirs->id]))->assertNotFound();
        $this->assertTrue($this->exists($theirs), 'an order of another store is not reachable through your own store');

        $this->actingAs($packer)->delete($destroy)->assertRedirect()->assertSessionMissing('error');
        $this->assertFalse($this->exists($mine));
        if (method_exists($mine, 'products')) {
            $this->assertSame(0, $mine->products()->count(), 'the order takes its lines with it');
        }

        if ($channel !== 'shopify') {
            $again = $this->storeAndOrderOn($channel, $alpha, 303);
            $bulk = route('ext.' . $channel . '.orders.bulk_delete', ['store' => $alpha->id]);

            $this->refused($this->actingAs($root)->post($bulk, ['ids' => [$again->id]]));
            $this->assertTrue($this->exists($again));

            $this->actingAs($packer)->post($bulk, ['ids' => [$again->id, $theirs->id]])->assertSessionMissing('error');
            $this->assertFalse($this->exists($again));
            $this->assertTrue($this->exists($theirs), 'bulk ids are limited to the route store');
        }
    }

    public static function marketplaces(): array
    {
        return ['lazada' => ['lazada'], 'shopee' => ['shopee'], 'tiktok' => ['tiktok']];
    }

    #[DataProvider('marketplaces')]
    public function test_a_marketplace_queue_offers_delete_on_the_row_and_for_a_selection(string $channel): void
    {
        [$alpha, $mine] = $this->storeAndOrder($channel, 'Alpha', 101);

        $html = $this->actingAs($this->packer($channel, $alpha->id))
            ->get(route('ext.' . $channel . '.orders.index', ['store' => $alpha->id, 'tab' => 'ALL']))
            ->assertOk()->getContent();

        $this->assertStringContainsString(route('ext.' . $channel . '.orders.destroy', ['store' => $alpha->id, 'order' => $mine->id]), $html);
        $this->assertStringContainsString(route('ext.' . $channel . '.orders.bulk_delete', ['store' => $alpha->id]), $html);
        $this->assertStringContainsString('Delete selected', $html);
    }

    private function storeAndOrderOn(string $channel, Model $store, int $n): Model
    {
        return match ($channel) {
            'woocommerce' => \Extensions\WooCommerce\Models\WooCommerceOrder::query()->withoutGlobalScopes()->create(['store_id' => $store->id, 'woo_order_id' => $n, 'woo_order_number' => (string) $n, 'status' => 'processing']),
            'ventacart' => \Extensions\VentaCart\Models\VentaCartOrder::create(['store_id' => $store->id, 'ventacart_order_id' => $n, 'ventacart_order_number' => $n, 'status' => 'processing', 'raw' => []]),
            'magento' => \Extensions\Magento\Models\MagentoOrder::query()->withoutGlobalScopes()->create(['store_id' => $store->id, 'magento_order_id' => $n, 'status' => 'processing']),
            'pedallion' => \Extensions\pedallion\Models\PedallionOrder::create(['store_id' => $store->id, 'order_number' => 'P' . $n, 'status' => 'processing']),
            'lazada' => $this->withLine(\Extensions\Lazada\Models\LazadaOrder::create(['store_id' => $store->id, 'region' => 'ph', 'order_id' => 'L' . $n, 'status' => 'pending', 'raw' => []]), 'lazada_order_id'),
            'shopee' => $this->withLine(\Extensions\Shopee\Models\ShopeeOrder::create(['store_id' => $store->id, 'region' => 'ph', 'order_sn' => 'S' . $n, 'status' => 'READY_TO_SHIP', 'raw' => []]), 'shopee_order_id'),
            'tiktok' => $this->withLine(\Extensions\TikTok\Models\TikTokOrder::create(['store_id' => $store->id, 'region' => 'ph', 'order_id' => 'T' . $n, 'status' => 'AWAITING_SHIPMENT', 'raw' => []]), 'tiktok_order_id'),
        };
    }

    private function withLine(Model $order, string $key): Model
    {
        $order->products()->create(['sku' => 'LINE-' . $order->id, 'quantity' => 1] + ($key === 'lazada_order_id' ? ['order_item_id' => $order->id] : []));
        $this->assertSame(1, $order->products()->count());

        return $order;
    }

    public function test_pedallion_cancel_follows_fulfillment_access(): void
    {
        [$alpha, $mine] = $this->storeAndOrder('pedallion', 'Alpha', 401);
        [, $theirs] = $this->storeAndOrder('pedallion', 'Beta', 402);
        $cancel = route('ext.pedallion.orders.cancel', ['store' => $alpha->id, 'order' => $mine->id]);

        $this->refused($this->actingAs($this->person(['view_channel/pedallion', 'manage_channel/pedallion']))->post($cancel));
        $this->assertSame('processing', $mine->fresh()->status);

        $packer = $this->packer('pedallion', $alpha->id);
        $this->actingAs($packer)->post(route('ext.pedallion.orders.cancel', ['store' => $alpha->id, 'order' => $theirs->id]))->assertNotFound();
        $response = $this->actingAs($packer)->post($cancel);
        $this->assertNotSame(self::REFUSAL, session('error'));
        $response->assertRedirect();
    }
}

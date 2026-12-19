<?php

namespace Tests\Feature;

use App\Extensions\ExtensionManager;
use App\Models\Admin\Permission;
use App\Models\Admin\UserGroup;
use App\Models\User;
use Extensions\Lazada\Models\LazadaOrder;
use Extensions\Lazada\Models\LazadaStore;
use Extensions\Shopee\Models\ShopeeOrder;
use Extensions\Shopee\Models\ShopeeStore;
use Extensions\TikTok\Models\TikTokOrder;
use Extensions\TikTok\Models\TikTokStore;
use Extensions\VentaCart\Models\VentaCartOrder;
use Extensions\VentaCart\Models\VentaCartStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\Support\GrantsFulfillment;
use Tests\TestCase;

class AppOrderListProductsTest extends TestCase
{
    use GrantsFulfillment;
    use RefreshDatabase;

    private const BASE = 'https://depot.ventacart.test';

    private string $token;

    private int $serial = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $manager = $this->app->make(ExtensionManager::class);
        foreach (['mobileapp' => \Extensions\MobileApp\MobileAppExtension::class,
            'shopee' => \Extensions\Shopee\ShopeeExtension::class,
            'lazada' => \Extensions\Lazada\LazadaExtension::class,
            'tiktok' => \Extensions\TikTok\TikTokExtension::class,
            'ventacart' => \Extensions\VentaCart\VentaCartExtension::class] as $id => $provider) {
            $manager->install($id);
            $manager->enable($id);
            $this->app->register($provider);
        }
        $this->app['router']->getRoutes()->refreshNameLookups();
        $this->artisan('permissions:sync-catalog');

        Http::preventStrayRequests();
        Http::fake([self::BASE . '/api/v1/order-statuses' => Http::response(['data' => []])]);

        $group = UserGroup::create(['name' => 'App packers']);
        $group->permissions()->attach(Permission::whereIn('key', [
            'view_channel/shopee', 'view_channel/lazada', 'view_channel/tiktok', 'view_channel/ventacart',
        ])->pluck('id')->all());
        $this->fulfillChannelRoots(User::factory()->create(['username' => 'mara', 'password' => Hash::make('secret-pass'), 'user_group_id' => $group->id]));
        $this->token = (string) $this->postJson('/api/app/v1/login', ['username' => 'mara', 'password' => 'secret-pass'])->assertOk()->json('token');
    }

    private function phone(): static
    {
        $this->fulfillEveryChannelRoot();
        $this->app['auth']->forgetGuards();

        return $this->withHeaders(['Authorization' => 'Bearer ' . $this->token, 'Accept' => 'application/json']);
    }

    private function lines(int $count): array
    {
        $lines = [];
        for ($i = 1; $i <= $count; $i++) {
            $this->serial++;
            $lines[] = ['sku' => 'SKU-' . $this->serial, 'name' => 'Item ' . $this->serial, 'quantity' => $i];
        }

        return $lines;
    }

    private function order(string $channel, object $store, int $lines): object
    {
        $this->serial++;
        $n = $this->serial;
        $order = match ($channel) {
            'lazada' => LazadaOrder::query()->create(['store_id' => $store->id, 'region' => 'ph', 'order_id' => 'LZ' . $n, 'status' => 'pending', 'order_created_at' => now(), 'raw' => []]),
            'shopee' => ShopeeOrder::create(['store_id' => $store->id, 'region' => 'ph', 'order_sn' => 'SN' . $n, 'status' => 'READY_TO_SHIP', 'order_created_at' => now(), 'raw' => []]),
            'tiktok' => TikTokOrder::create(['store_id' => $store->id, 'order_id' => 'TT' . $n, 'status' => 'AWAITING_SHIPMENT', 'order_created_at' => now(), 'raw' => []]),
            'ventacart' => VentaCartOrder::create(['store_id' => $store->id, 'ventacart_order_id' => 700000 + $n, 'ventacart_order_number' => 700000 + $n,
                'status' => 'Order Processed', 'status_id' => 35, 'customer_name' => 'Buyer', 'total' => 500, 'order_created_at' => now()]),
        };
        foreach ($this->lines($lines) as $line) {
            $order->products()->create($line + match ($channel) {
                'lazada' => ['order_item_id' => (string) ++$this->serial, 'variation' => 'Color:Red', 'raw' => ['item_price' => '120.00']],
                'shopee' => ['variation' => 'Red', 'price' => 120],
                'tiktok' => ['order_line_item_id' => (string) ++$this->serial, 'variation' => 'Red', 'sale_price' => 120],
                'ventacart' => ['variation_label' => 'Red', 'price' => 120, 'total' => 120],
            });
        }

        return $order;
    }

    private function store(string $channel): object
    {
        return match ($channel) {
            'lazada' => LazadaStore::query()->create(['mode' => 'live', 'region' => 'ph', 'store_name' => 'Main store', 'app_key' => 'k', 'app_secret' => 's', 'access_token' => 't', 'refresh_token' => 'r']),
            'shopee' => ShopeeStore::query()->create(['store_name' => 'Main store', 'region' => 'ph', 'mode' => 'live', 'partner_id' => 1, 'partner_key' => 'k', 'shop_id' => 1]),
            'tiktok' => TikTokStore::create(['store_name' => 'Main store', 'mode' => 'production', 'app_key' => 'k', 'app_secret' => encrypt('s'), 'access_token' => encrypt('t'), 'shop_cipher' => 'c']),
            'ventacart' => VentaCartStore::create(['store_name' => 'Gear Depot', 'base_url' => self::BASE, 'api_token' => 'ventacart-token-one', 'enabled' => true]),
        };
    }

    private function listPath(string $channel, object $store): string
    {
        return $channel === 'ventacart'
            ? '/api/app/v1/ventacart/' . $store->id . '/orders'
            : '/api/app/v1/channels/' . $channel . '/orders?store=' . $store->id;
    }

    private function showPath(string $channel, object $store, object $order): string
    {
        return $channel === 'ventacart'
            ? '/api/app/v1/ventacart/' . $store->id . '/orders/' . $order->id
            : '/api/app/v1/channels/' . $channel . '/orders/' . $order->id;
    }

    public static function channels(): array
    {
        return ['lazada' => ['lazada'], 'shopee' => ['shopee'], 'tiktok' => ['tiktok'], 'ventacart' => ['ventacart']];
    }

    /** @dataProvider channels */
    public function test_a_list_row_carries_every_product_exactly_as_the_order_answer_does(string $channel): void
    {
        $store = $this->store($channel);
        $three = $this->order($channel, $store, 3);
        $one = $this->order($channel, $store, 1);

        $rows = collect($this->phone()->getJson($this->listPath($channel, $store))->assertOk()->json('data'))->keyBy('id');

        foreach ([[$three, 3], [$one, 1]] as [$order, $count]) {
            $row = $rows[$order->id];
            $this->assertCount($count, $row['products']);
            $this->assertSame($this->phone()->getJson($this->showPath($channel, $store, $order))->assertOk()->json('products'), $row['products']);
            $this->assertSame(['name', 'sku', 'variation', 'quantity', 'price', 'image'], array_keys($row['products'][0]));
            foreach (['product_image', 'items_count', 'shipping_provider', 'tracking_number', 'fulfillment'] as $kept) {
                $this->assertArrayHasKey($kept, $row);
            }
            $this->assertSame($count, $row['items_count']);
        }
    }

    /** @dataProvider channels */
    public function test_lines_with_the_same_sku_and_variation_follow_the_order_answer(string $channel): void
    {
        $store = $this->store($channel);
        $order = $this->order($channel, $store, 1);
        $first = $order->products()->first();
        $twin = $first->replicate();
        if ($twin->getAttribute('order_item_id') !== null) {
            $twin->order_item_id = '999001';
        }
        if ($twin->getAttribute('order_line_item_id') !== null) {
            $twin->order_line_item_id = '999002';
        }
        $twin->save();

        $row = collect($this->phone()->getJson($this->listPath($channel, $store))->assertOk()->json('data'))->firstWhere('id', $order->id);

        $this->assertSame($this->phone()->getJson($this->showPath($channel, $store, $order))->assertOk()->json('products'), $row['products']);
    }

    /** @dataProvider channels */
    public function test_a_longer_page_runs_no_more_queries(string $channel): void
    {
        $store = $this->store($channel);
        for ($i = 0; $i < 4; $i++) {
            $this->order($channel, $store, 3);
        }
        $few = $this->queries($this->listPath($channel, $store));

        for ($i = 0; $i < 16; $i++) {
            $this->order($channel, $store, 3);
        }
        $many = $this->queries($this->listPath($channel, $store));

        $this->assertLessThanOrEqual($few, $many, 'the list runs a query per order');
        $this->assertLessThan(40, $many);
    }

    private function queries(string $path): int
    {
        $phone = $this->phone();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $phone->getJson($path)->assertOk();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    }
}

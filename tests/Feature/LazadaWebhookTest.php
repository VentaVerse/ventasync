<?php

namespace Tests\Feature;

use App\Models\ChannelWebhookEvent;
use Extensions\Lazada\Models\LazadaOrder;
use Extensions\Lazada\Models\LazadaStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LazadaWebhookTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $manager = $this->app->make(\App\Extensions\ExtensionManager::class);
        $manager->install('lazada');
        $manager->enable('lazada');
        $this->app->register(\Extensions\Lazada\LazadaExtension::class);
        $this->app['router']->getRoutes()->refreshNameLookups();
        Cache::flush();
    }

    private function store(array $more = []): LazadaStore
    {
        return LazadaStore::create($more + [
            'mode' => 'live', 'store_name' => 'Main store', 'region' => 'ph', 'enabled' => true,
            'app_key' => '123456', 'app_secret' => encrypt('app-secret'),
            'access_token' => encrypt('token'), 'expires_at' => now()->addDay(),
            'seller_id' => '1001', 'apply_order_pushes' => true,
        ]);
    }

    private function push(array $payload, string $key = '123456', string $secret = 'app-secret'): \Illuminate\Testing\TestResponse
    {
        $body = json_encode($payload);

        return $this->call('POST', route('channels.webhooks.receive', ['channel' => 'lazada']), [], [], [], [
            'HTTP_AUTHORIZATION' => hash_hmac('sha256', $key . $body, $secret),
            'CONTENT_TYPE' => 'application/json',
        ], $body);
    }

    private function orderPush(string $orderId = '260422900198363', string $status = 'pending', string $seller = '1001', string $line = '260422900298363'): array
    {
        return [
            'seller_id' => $seller, 'message_type' => 0,
            'data' => ['order_status' => $status, 'status_update_time' => 1603698638, 'trade_order_id' => $orderId, 'trade_order_line_id' => $line],
            'timestamp' => 1603766859530, 'site' => 'lazada_ph',
        ];
    }

    private function fakeLazada(string $orderId = '260422900198363', string $status = 'pending'): void
    {
        Http::fake([
            '*/order/items/get*' => Http::response(['code' => '0', 'data' => [
                ['order_item_id' => 260422900298363, 'order_id' => (int) $orderId, 'name' => 'Blue bag', 'sku' => 'BAG-1', 'status' => $status, 'item_price' => 100, 'paid_price' => 100],
            ]]),
            '*/order/get*' => Http::response(['code' => '0', 'data' => [
                'order_id' => (int) $orderId, 'order_number' => (int) $orderId, 'statuses' => [$status],
                'created_at' => '2026-12-21 10:00:00 +0800', 'updated_at' => '2026-12-21 10:05:00 +0800', 'price' => '100.00',
            ]]),
            '*' => Http::response(['code' => '0', 'data' => []]),
        ]);
    }

    public function test_a_push_signed_with_the_app_key_and_secret_is_accepted(): void
    {
        $this->store(['apply_order_pushes' => false]);
        Http::fake();

        $this->push($this->orderPush())->assertOk();
        $this->push($this->orderPush(), '123456', 'someone-elses-secret')->assertStatus(401);

        $this->assertSame([true, false], ChannelWebhookEvent::query()->orderBy('id')->pluck('signature_ok')->map(fn ($ok) => (bool) $ok)->all());
        Http::assertNothingSent();
    }

    public function test_an_order_push_brings_the_order_in_on_arrival_when_the_store_applies_pushes(): void
    {
        $store = $this->store();
        $this->fakeLazada();

        $this->push($this->orderPush())->assertOk();

        $order = LazadaOrder::query()->where('order_id', '260422900198363')->first();
        $this->assertNotNull($order, 'the order is read from Lazada the moment its push arrives');
        $this->assertSame((int) $store->id, (int) $order->store_id);
        $this->assertSame('pending', $order->status);
        $this->assertSame(1, $order->products()->count());
        $this->assertNotNull(\App\Models\Catalog\Order::query()->where('channel_order_id', '260422900198363')->first(), 'the sales order is made by the same path as the order sync');

        $event = ChannelWebhookEvent::query()->first();
        $this->assertSame('order_status', $event->event_type);
        $this->assertNotNull($event->processed_at);
        $this->assertStringContainsString('brought in from Lazada (on arrival)', $event->outcome);
    }

    public function test_the_pushes_for_each_line_of_one_order_read_the_order_once(): void
    {
        $this->store();
        $this->fakeLazada();

        $this->push($this->orderPush(line: '1'))->assertOk();
        $this->push($this->orderPush(line: '2'))->assertOk();

        Http::assertSentCount(count(Http::recorded(fn ($r) => ! str_contains($r->url(), '/order/get'))) + 1);
        $this->assertStringContainsString('a moment ago', ChannelWebhookEvent::query()->orderByDesc('id')->value('outcome'));
        $this->assertSame(1, LazadaOrder::query()->count());
    }

    public function test_a_store_with_the_switch_off_only_records_the_push(): void
    {
        $this->store(['apply_order_pushes' => false]);
        Http::fake();

        $this->push($this->orderPush())->assertOk();
        Http::assertNothingSent();
        $this->assertNull(ChannelWebhookEvent::query()->value('processed_at'));

        $this->artisan('webhooks:process')->assertExitCode(0);

        $this->assertStringContainsString('the next order sync applies it', ChannelWebhookEvent::query()->value('outcome'));
        $this->assertSame(0, LazadaOrder::query()->count());
        Http::assertNothingSent();
    }

    public function test_a_push_for_a_seller_no_store_has_is_recorded_and_touches_nothing(): void
    {
        $this->store();
        Http::fake();

        $this->push($this->orderPush(seller: '9999'))->assertOk();
        $this->artisan('webhooks:process')->assertExitCode(0);

        $this->assertStringContainsString('No store here has seller 9999', ChannelWebhookEvent::query()->value('outcome'));
        Http::assertNothingSent();
    }

    public function test_a_push_reaches_only_the_store_its_seller_names(): void
    {
        $this->store();
        $other = $this->store(['store_name' => 'Second', 'seller_id' => '2002']);
        $this->fakeLazada();

        $this->push($this->orderPush(seller: '2002'))->assertOk();

        $this->assertSame([(int) $other->id], LazadaOrder::query()->pluck('store_id')->map(fn ($v) => (int) $v)->all());
    }

    public function test_package_and_return_pushes_read_the_order_too(): void
    {
        $this->store();
        $this->fakeLazada(status: 'ready_to_ship');

        $this->push(['seller_id' => '1001', 'message_type' => 14, 'data' => ['trade_order_id' => '260422900198363', 'fulfillment_package_id' => 'FP1', 'status' => 'READY_TO_SHIP', 'status_update_time' => 1627440482], 'timestamp' => 1627441249, 'site' => 'lazada_ph'])->assertOk();
        $this->assertSame('ready_to_ship', LazadaOrder::query()->value('status'));

        $this->push(['seller_id' => '1001', 'message_type' => 10, 'data' => ['reverse_order_id' => 658960600102006, 'reverse_status' => 'RTM_INIT', 'trade_order_id' => 260422900198363, 'trade_order_line_id' => 1, 'status_update_time' => 1626767698], 'timestamp' => 1627889609, 'site' => 'lazada_ph'])->assertOk();

        $this->assertSame(['order_package', 'return_update'], ChannelWebhookEvent::query()->orderBy('id')->pluck('event_type')->all());
        $this->assertStringContainsString('the return itself arrives with the next return sync', ChannelWebhookEvent::query()->orderByDesc('id')->value('outcome'));
    }

    public function test_other_message_types_are_stored_and_not_applied(): void
    {
        $this->store();
        Http::fake();

        $this->push(['seller_id' => '1001', 'message_type' => 6, 'data' => ['item_id' => 1], 'timestamp' => 1627889609, 'site' => 'lazada_ph'])->assertOk();
        $this->artisan('webhooks:process')->assertExitCode(0);

        $event = ChannelWebhookEvent::query()->first();
        $this->assertSame('type_6', $event->event_type);
        $this->assertStringContainsString('no handler', $event->outcome);
        Http::assertNothingSent();
    }

    public function test_the_seller_id_is_taken_from_the_token_answer_for_the_stores_region(): void
    {
        $body = ['country_user_info' => [
            ['country' => 'sg', 'seller_id' => '500', 'user_id' => '1', 'short_code' => 'SG1'],
            ['country' => 'ph', 'seller_id' => '1001', 'user_id' => '2', 'short_code' => 'PH1'],
        ]];

        $this->assertSame('1001', LazadaStore::sellerIdFromToken($body, 'ph'));
        $this->assertSame('500', LazadaStore::sellerIdFromToken($body, 'vn'));
        $this->assertNull(LazadaStore::sellerIdFromToken([], 'ph'));
    }
}

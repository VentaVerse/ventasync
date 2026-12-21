<?php

namespace Tests\Feature;

use App\Models\ChannelWebhookEvent;
use Extensions\TikTok\Models\TikTokOrder;
use Extensions\TikTok\Models\TikTokStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TikTokWebhookTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $manager = $this->app->make(\App\Extensions\ExtensionManager::class);
        $manager->install('tiktok');
        $manager->enable('tiktok');
        $this->app->register(\Extensions\TikTok\TikTokExtension::class);
        $this->app['router']->getRoutes()->refreshNameLookups();
        Cache::flush();
    }

    private function store(array $more = []): TikTokStore
    {
        return TikTokStore::create($more + [
            'mode' => 'live', 'store_name' => 'Main store', 'region' => 'PH', 'enabled' => true,
            'app_key' => 'ak', 'app_secret' => encrypt('as'),
            'access_token' => encrypt('token'), 'expires_at' => now()->addDay(),
            'shop_id' => '7494049642642441621', 'shop_cipher' => 'cipher', 'apply_order_pushes' => true,
        ]);
    }

    private function push(array $payload, string $key = 'ak', string $secret = 'as'): \Illuminate\Testing\TestResponse
    {
        $body = json_encode($payload);

        return $this->call('POST', route('channels.webhooks.receive', ['channel' => 'tiktok']), [], [], [], [
            'HTTP_AUTHORIZATION' => hash_hmac('sha256', $key . $body, $secret),
            'CONTENT_TYPE' => 'application/json',
        ], $body);
    }

    private function orderPush(string $orderId = '576486316948490001', string $status = 'AWAITING_SHIPMENT', string $shop = '7494049642642441621'): array
    {
        return [
            'type' => 1, 'tts_notification_id' => '7327112393057371910', 'shop_id' => $shop, 'timestamp' => 1644412885,
            'data' => ['order_id' => $orderId, 'order_status' => $status, 'is_on_hold_order' => false, 'update_time' => 1644412885],
        ];
    }

    private function fakeTikTok(array $orderIds = ['576486316948490001'], string $status = 'AWAITING_SHIPMENT'): void
    {
        Http::fake([
            '*/order/202507/orders*' => Http::response(['code' => 0, 'message' => 'Success', 'data' => ['orders' => array_map(fn ($id) => [
                'id' => $id, 'status' => $status, 'create_time' => 1644412000, 'update_time' => 1644412885,
                'recipient_address' => ['name' => 'Juan'],
                'line_items' => [['id' => $id . '1', 'seller_sku' => 'BAG-1', 'product_name' => 'Blue bag', 'sku_name' => 'Blue', 'original_price' => '100', 'sale_price' => '100', 'display_status' => $status]],
            ], $orderIds)]]),
            '*' => Http::response(['code' => 0, 'message' => 'Success', 'data' => []]),
        ]);
    }

    public function test_a_push_is_checked_against_every_stores_keys(): void
    {
        $this->store(['apply_order_pushes' => false]);
        $this->store(['store_name' => 'Second', 'app_key' => 'ak2', 'app_secret' => encrypt('as2'), 'shop_id' => '2', 'apply_order_pushes' => false]);
        Http::fake();

        $this->push($this->orderPush())->assertOk();
        $this->push($this->orderPush(shop: '2'), 'ak2', 'as2')->assertOk();
        $this->push($this->orderPush(), 'ak', 'someone-elses-secret')->assertStatus(401);

        Http::assertNothingSent();
    }

    public function test_an_order_push_brings_the_order_in_on_arrival_when_the_store_applies_pushes(): void
    {
        $store = $this->store();
        $this->fakeTikTok();

        $this->push($this->orderPush())->assertOk();

        $order = TikTokOrder::query()->where('order_id', '576486316948490001')->first();
        $this->assertNotNull($order, 'the order is read from TikTok Shop the moment its push arrives');
        $this->assertSame((int) $store->id, (int) $order->store_id);
        $this->assertSame('AWAITING_SHIPMENT', $order->status);
        $this->assertSame(1, $order->products()->count());
        $this->assertNotNull(\App\Models\Catalog\Order::query()->where('channel_order_id', '576486316948490001')->first(), 'the sales order is made by the same path as the order sync');

        $event = ChannelWebhookEvent::query()->first();
        $this->assertSame('order_status', $event->event_type);
        $this->assertNotNull($event->processed_at);
        $this->assertStringContainsString('brought in from TikTok Shop (on arrival)', $event->outcome);
    }

    public function test_a_store_with_the_switch_off_only_records_the_push(): void
    {
        $this->store(['apply_order_pushes' => false]);
        Http::fake();

        $this->push($this->orderPush())->assertOk();
        $this->assertNull(ChannelWebhookEvent::query()->value('processed_at'));

        $this->artisan('webhooks:process')->assertExitCode(0);

        $this->assertStringContainsString('the next order sync applies it', ChannelWebhookEvent::query()->value('outcome'));
        $this->assertSame(0, TikTokOrder::query()->count());
        Http::assertNothingSent();
    }

    public function test_a_push_reaches_only_the_store_its_shop_names(): void
    {
        $this->store();
        $other = $this->store(['store_name' => 'Second', 'shop_id' => '2002']);
        $this->fakeTikTok();

        $this->push($this->orderPush(shop: '2002'))->assertOk();

        $this->assertSame([(int) $other->id], TikTokOrder::query()->pluck('store_id')->map(fn ($v) => (int) $v)->all());
    }

    public function test_a_push_for_a_shop_no_store_has_is_recorded_and_touches_nothing(): void
    {
        $this->store();
        Http::fake();

        $this->push($this->orderPush(shop: '9999'))->assertOk();
        $this->artisan('webhooks:process')->assertExitCode(0);

        $this->assertStringContainsString('No store here has shop 9999', ChannelWebhookEvent::query()->value('outcome'));
        Http::assertNothingSent();
    }

    public function test_a_package_push_reads_every_order_in_it_and_cancellation_and_return_pushes_read_theirs(): void
    {
        $this->store();
        $this->fakeTikTok(['152523', '532123']);

        $this->push(['type' => 4, 'shop_id' => '7494049642642441621', 'timestamp' => 1644412885, 'data' => [
            'sc_type' => 'COMBINE', 'role_type' => 'ROLE_USER', 'update_time' => 1644412885,
            'package_list' => [['package_id' => '123456', 'order_id_list' => ['152523', '532123']]],
        ]])->assertOk();

        $this->assertEqualsCanonicalizing(['152523', '532123'], TikTokOrder::query()->pluck('order_id')->all());

        $this->push(['type' => 11, 'shop_id' => '7494049642642441621', 'timestamp' => 1644412885, 'data' => ['order_id' => '152523', 'cancellations_role' => 'BUYER', 'cancel_status' => 'CANCELLATION_REQUEST_PENDING', 'cancel_id' => '1', 'create_time' => 1627587600]])->assertOk();
        $this->push(['type' => 12, 'shop_id' => '7494049642642441621', 'timestamp' => 1644412885, 'data' => ['order_id' => '532123', 'return_role' => 'BUYER', 'return_type' => 'REFUND', 'return_status' => 'RETURN_OR_REFUND_REQUEST_PENDING', 'return_id' => '2', 'update_time' => 1644412885]])->assertOk();

        $this->assertSame(['order_package', 'order_cancellation', 'return_update'], ChannelWebhookEvent::query()->orderBy('id')->pluck('event_type')->all());
        $this->assertSame(3, ChannelWebhookEvent::query()->whereNotNull('processed_at')->count());
        $this->assertStringContainsString('the return itself arrives with the next return sync', ChannelWebhookEvent::query()->orderByDesc('id')->value('outcome'));
    }

    public function test_an_order_tiktok_does_not_return_is_left_for_the_every_minute_job(): void
    {
        $this->store();
        Http::fake(['*' => Http::response(['code' => 0, 'message' => 'Success', 'data' => ['orders' => []]])]);

        $this->push($this->orderPush())->assertOk();

        $this->assertNull(ChannelWebhookEvent::query()->value('processed_at'), 'a failed read on arrival stays for webhooks:process');
    }
}

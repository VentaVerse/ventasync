<?php

namespace Tests\Feature;

use App\Extensions\ExtensionManager;
use App\Models\ChannelWebhookEvent;
use Extensions\VentaCart\Models\VentaCartOrder;
use Extensions\VentaCart\Models\VentaCartStore;
use Extensions\VentaCart\VentaCartExtension;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class VentaCartWebhookTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = 'https://one.ventacart.test';

    protected function setUp(): void
    {
        parent::setUp();

        $manager = $this->app->make(ExtensionManager::class);
        $manager->install('ventacart');
        $manager->enable('ventacart');
        $this->app->register(VentaCartExtension::class);
        $this->app['router']->getRoutes()->refreshNameLookups();
        Cache::flush();
    }

    private function store(array $more = []): VentaCartStore
    {
        return VentaCartStore::create($more + [
            'store_name' => 'One', 'base_url' => self::BASE, 'api_token' => 'token', 'enabled' => true,
            'webhook_secret' => 'whsec_one', 'apply_order_pushes' => true,
        ]);
    }

    private function message(string $event = 'order.placed', ?int $orderId = 1048, string $id = '3f6c1a7e-2b4d-4f7a-9c1e-8d2b5a6e0f13'): array
    {
        return ['id' => $id, 'event' => $event, 'order_id' => $orderId, 'occurred_at' => '2026-12-21T14:05:09+08:00'];
    }

    private function send(array $message, string $secret = 'whsec_one', ?int $timestamp = null): \Illuminate\Testing\TestResponse
    {
        $body = json_encode($message);
        $timestamp ??= time();

        return $this->call('POST', route('channels.webhooks.receive', ['channel' => 'ventacart']), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_WEBHOOK_ID' => $message['id'],
            'HTTP_X_WEBHOOK_EVENT' => $message['event'],
            'HTTP_X_WEBHOOK_TIMESTAMP' => (string) $timestamp,
            'HTTP_X_WEBHOOK_SIGNATURE' => 'sha256=' . hash_hmac('sha256', $timestamp . '.' . $body, $secret),
        ], $body);
    }

    private function fakeStore(int $orderId = 1048, string $status = 'Pending'): void
    {
        Http::fake([
            self::BASE . '/api/v1/order-statuses*' => Http::response(['data' => []]),
            self::BASE . '/api/v1/orders/' . $orderId => Http::response([
                'id' => $orderId, 'order_number' => $orderId, 'status' => $status, 'status_id' => 1,
                'totals' => ['total' => 500], 'items' => [], 'contact' => ['name' => 'Buyer', 'email' => 'buyer@example.test'],
            ]),
            '*' => Http::response(['data' => []]),
        ]);
    }

    public function test_a_message_signed_with_the_stores_secret_is_accepted_and_others_are_refused(): void
    {
        $this->store(['apply_order_pushes' => false]);
        Http::fake();

        $this->send($this->message('ping', null))->assertOk();
        $this->send($this->message(id: 'a'), 'whsec_wrong')->assertStatus(401);
        $this->send($this->message(id: 'b'), 'whsec_one', time() - 600)->assertStatus(401);

        $this->assertSame([true, false, false], ChannelWebhookEvent::query()->orderBy('id')->pluck('signature_ok')->map(fn ($ok) => (bool) $ok)->all());
        Http::assertNothingSent();
    }

    public function test_an_order_message_brings_the_order_in_on_arrival(): void
    {
        $store = $this->store();
        $this->fakeStore();

        $this->send($this->message())->assertOk();

        $order = VentaCartOrder::query()->where('ventacart_order_id', 1048)->first();
        $this->assertNotNull($order, 'the order is read from the store the moment its message arrives');
        $this->assertSame((int) $store->id, (int) $order->store_id);

        $event = ChannelWebhookEvent::query()->first();
        $this->assertSame('order_placed', $event->event_type);
        $this->assertNotNull($event->processed_at);
        $this->assertStringContainsString('order 1048 brought in from One', $event->outcome);
        $this->assertStringContainsString('(on arrival)', $event->outcome);
    }

    public function test_the_secret_that_matches_names_the_store(): void
    {
        $this->store();
        $two = $this->store(['store_name' => 'Two', 'webhook_secret' => 'whsec_two']);
        $this->fakeStore();

        $this->send($this->message(), 'whsec_two')->assertOk();

        $this->assertSame([(int) $two->id], VentaCartOrder::query()->pluck('store_id')->map(fn ($v) => (int) $v)->all());
    }

    public function test_a_retry_of_a_handled_message_is_skipped(): void
    {
        $this->store();
        $this->fakeStore();

        $this->send($this->message())->assertOk();
        $this->send($this->message())->assertOk();

        $this->assertStringContainsString('was already handled', ChannelWebhookEvent::query()->orderByDesc('id')->value('outcome'));
        Http::assertSentCount(count(Http::recorded(fn ($r) => ! str_contains($r->url(), '/orders/1048'))) + 1);
    }

    public function test_with_the_switch_off_the_message_is_only_recorded(): void
    {
        $this->store(['apply_order_pushes' => false]);
        Http::fake();

        $this->send($this->message('order.changed'))->assertOk();
        $this->assertNull(ChannelWebhookEvent::query()->value('processed_at'));

        $this->artisan('webhooks:process')->assertExitCode(0);

        $this->assertStringContainsString('the next order sync applies it', ChannelWebhookEvent::query()->value('outcome'));
        $this->assertSame(0, VentaCartOrder::query()->count());
        Http::assertNothingSent();
    }

    public function test_a_deleted_order_is_noted_and_its_copy_kept(): void
    {
        $store = $this->store();
        VentaCartOrder::create(['store_id' => $store->id, 'ventacart_order_id' => 1048, 'ventacart_order_number' => 1048, 'status' => 'Pending', 'raw' => []]);
        Http::fake();

        $this->send($this->message('order.deleted'))->assertOk();
        $this->artisan('webhooks:process')->assertExitCode(0);

        $this->assertStringContainsString('was deleted on One; VentaSync keeps its copy', ChannelWebhookEvent::query()->value('outcome'));
        $this->assertSame(1, VentaCartOrder::query()->count());
        Http::assertNothingSent();
    }

    public function test_an_order_the_store_does_not_return_is_left_for_the_every_minute_job(): void
    {
        $this->store();
        Http::fake(['*' => Http::response(['error' => 'Not found'], 404)]);

        $this->send($this->message())->assertOk();

        $this->assertNull(ChannelWebhookEvent::query()->value('processed_at'));
    }

    public function test_the_settings_page_shows_the_webhook_address_and_saves_the_secret_encrypted(): void
    {
        $store = $this->store(['webhook_secret' => null, 'apply_order_pushes' => false]);
        $this->artisan('permissions:sync-catalog');
        $group = \App\Models\Admin\UserGroup::create(['name' => 'ventacart settings']);
        $group->permissions()->attach(\App\Models\Admin\Permission::whereIn('key', ['view_channel/ventacart', 'manage_channel/ventacart'])->pluck('id')->all());
        $user = \App\Models\User::factory()->create(['user_group_id' => $group->id]);

        $this->actingAs($user)->get(route('ext.ventacart.settings.show', ['store' => $store->id]))
            ->assertOk()->assertSee('/webhooks/ventacart')->assertSee('Webhook signing secret')->assertSee('Enable webhook');

        $this->actingAs($user)->post(route('ext.ventacart.save'), [
            'store_id' => $store->id, 'base_url' => self::BASE, 'webhook_secret' => 'whsec_new', 'apply_order_pushes' => '1',
        ])->assertRedirect();

        $store->refresh();
        $this->assertSame('whsec_new', $store->webhook_secret);
        $this->assertTrue($store->apply_order_pushes);
        $this->assertNotSame('whsec_new', \Illuminate\Support\Facades\DB::table('ch_ventacart_stores')->where('id', $store->id)->value('webhook_secret'));

        $this->actingAs($user)->post(route('ext.ventacart.save'), [
            'store_id' => $store->id, 'base_url' => self::BASE, 'webhook_secret' => '', 'apply_order_pushes' => '0',
        ])->assertRedirect();
        $this->assertSame('whsec_new', $store->fresh()->webhook_secret, 'a blank field keeps the saved secret');
        $this->assertFalse($store->fresh()->apply_order_pushes);
    }
}

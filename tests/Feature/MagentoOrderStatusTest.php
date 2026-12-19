<?php

namespace Tests\Feature;

use App\Extensions\ExtensionManager;
use App\Models\Admin\Permission;
use App\Models\Admin\UserGroup;
use App\Models\User;
use App\Support\ChannelStatusTone;
use Extensions\Magento\MagentoExtension;
use Extensions\Magento\Models\MagentoOrder;
use Extensions\Magento\Models\MagentoOrderStatusMap;
use Extensions\Magento\Models\MagentoStore;
use Extensions\Magento\Services\Magento\MagentoOrderStatusWriter;
use Extensions\Magento\Services\Magento\MagentoOrderSync;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\FakesMagento;
use Tests\Support\GrantsFulfillment;
use Tests\TestCase;

class MagentoOrderStatusTest extends TestCase
{
    use GrantsFulfillment;
    use FakesMagento;
    use RefreshDatabase;

    private int $groupSeq = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $manager = $this->app->make(ExtensionManager::class);
        $manager->install('magento');
        $manager->enable('magento');
        $this->app->register(MagentoExtension::class);
        $this->app['router']->getRoutes()->refreshNameLookups();
        $this->artisan('permissions:sync-catalog');

        $this->fakeMagento();
        $this->magentoAnswers['GET store/storeViews'] = [
            ['id' => 0, 'code' => 'admin', 'name' => 'Admin', 'website_id' => 0, 'store_group_id' => 0, 'is_active' => 1],
            ['id' => 1, 'code' => 'default', 'name' => 'Default Store View', 'website_id' => 1, 'store_group_id' => 1, 'is_active' => 1],
        ];
        $this->seedProduct('Guitar strap', 'STRAP-4');
    }

    private function userWith(array $keys): User
    {
        $group = UserGroup::create(['name' => 'Magento status group ' . (++$this->groupSeq)]);
        $group->permissions()->attach(Permission::whereIn('key', $keys)->pluck('id')->all());

        return $this->fulfillChannelRoots(User::factory()->create(['user_group_id' => $group->id]));
    }

    private function manager(): User
    {
        return $this->userWith(['view_channel/magento', 'manage_channel/magento', 'view_channel/magento', 'view_sales/order']);
    }

    private function seedProduct(string $name, string $sku): int
    {
        $id = DB::table('products')->insertGetId([
            'sku' => $sku, 'quantity' => 10, 'price' => 100, 'status' => 1, 'image' => '',
            'weight' => 1, 'length' => 1, 'width' => 1, 'height' => 1, 'brand_id' => 0,
            'date_added' => now()->subDay(), 'date_modified' => now()->subDay(),
        ]);
        DB::table('product_descriptions')->insert([
            'product_id' => $id, 'language_id' => (int) config('catalog.default_language_id'), 'name' => $name, 'description' => '',
            'meta_title' => '', 'meta_description' => '', 'meta_keyword' => '', 'tag' => '',
        ]);

        return $id;
    }

    private function item(int $itemId, array $extra = []): array
    {
        return array_merge([
            'item_id' => $itemId, 'parent_item_id' => null, 'product_id' => 500 + $itemId, 'product_type' => 'simple',
            'sku' => 'STRAP-4', 'name' => 'Guitar strap', 'qty_ordered' => 1, 'qty_shipped' => 0, 'qty_canceled' => 0, 'qty_refunded' => 0,
            'price' => 80, 'base_price' => 80, 'row_total' => 80, 'base_row_total' => 80, 'discount_amount' => 0, 'base_discount_amount' => 0,
        ], $extra);
    }

    private function magentoOrder(int $id, string $status, array $extra = [], array $itemExtra = []): array
    {
        $address = [
            'firstname' => 'Ana', 'lastname' => 'Cruz', 'street' => ['1 Main St'], 'city' => 'Makati',
            'region' => 'Metro Manila', 'postcode' => '1200', 'country_id' => 'PH', 'telephone' => '0917', 'email' => 'ana@example.com',
        ];

        return array_merge([
            'entity_id' => $id, 'increment_id' => '000000' . $id, 'state' => $status, 'status' => $status,
            'store_id' => 1, 'base_currency_code' => 'PHP', 'order_currency_code' => 'PHP',
            'base_grand_total' => 80, 'base_subtotal' => 80, 'base_total_invoiced' => 0,
            'base_shipping_amount' => 0, 'base_discount_amount' => 0, 'base_tax_amount' => 0,
            'customer_email' => 'ana@example.com', 'customer_firstname' => 'Ana', 'customer_lastname' => 'Cruz',
            'billing_address' => $address,
            'payment' => ['method' => 'checkmo', 'additional_information' => ['Check / Money order']],
            'shipping_description' => 'Flat Rate - Fixed',
            'extension_attributes' => ['shipping_assignments' => [['shipping' => ['address' => $address, 'method' => 'flatrate_flatrate']]]],
            'created_at' => '2026-11-20 08:00:00', 'updated_at' => '2026-11-20 08:30:00',
            'items' => [$this->item(1, $itemExtra)],
        ], $extra);
    }

    private function shipped(): array
    {
        return ['qty_shipped' => 1];
    }

    private function syncOrders(MagentoStore $store, array $orders): void
    {
        $this->magentoAnswers['GET orders'] = ['items' => $orders, 'total_count' => count($orders)];
        $log = MagentoOrderSync::for($store)->pull();
        $this->assertSame('completed', $log->status, (string) $log->error_message);
    }

    private function answerReads(int $id, array $before, array $after): void
    {
        $reads = 0;
        $this->magentoAnswers['GET orders/' . $id] = function () use (&$reads, $before, $after) {
            return ++$reads === 1 ? $before : $after;
        };
    }

    private function mirror(int $id): MagentoOrder
    {
        return MagentoOrder::query()->where('magento_order_id', $id)->firstOrFail();
    }

    private function setStatus(MagentoStore $store, MagentoOrder $mirror, array $input)
    {
        return $this->actingAs($this->manager())->from(route('ext.magento.orders.index', ['store' => $store->id]))
            ->post(route('ext.magento.orders.status', ['store' => $store->id, 'order' => $mirror->id]), $input);
    }

    private function processingOrder(MagentoStore $store, int $id = 401): MagentoOrder
    {
        $this->syncOrders($store, [$this->magentoOrder($id, 'processing')]);

        return $this->mirror($id);
    }

    public function test_complete_ships_with_the_tracking_number_then_invoices(): void
    {
        $store = $this->magentoStore();
        $mirror = $this->processingOrder($store);
        $this->answerReads(401, $this->magentoOrder(401, 'processing'), $this->magentoOrder(401, 'complete', ['base_total_invoiced' => 80], $this->shipped()));
        $this->magentoAnswers['POST order/401/ship'] = '31';
        $this->magentoAnswers['POST order/401/invoice'] = '41';
        $this->magentoAnswers['GET shipments'] = ['items' => [['entity_id' => 31, 'tracks' => [['track_number' => 'JT123']]]], 'total_count' => 1];

        $this->setStatus($store, $mirror, ['status' => 'complete', 'tracking_number' => 'JT123'])->assertRedirect()->assertSessionHas('status');

        $ship = $this->magentoCalls('POST', 'order/401/ship')[0]['body'];
        $this->assertSame([['track_number' => 'JT123', 'title' => 'Tracking', 'carrier_code' => 'custom']], $ship['tracks']);
        $this->assertTrue($ship['notify']);
        $this->assertFalse($ship['appendComment']);
        $this->assertSame(['capture' => false, 'notify' => false], $this->magentoCalls('POST', 'order/401/invoice')[0]['body']);
        $this->assertSame([], $this->magentoCalls('POST', 'orders/401/comments'), 'no note typed, no comment');
        $this->assertSame('complete', $mirror->fresh()->status, 'the row moved at once through the re-read');
        $this->assertSame('JT123', $mirror->fresh()->tracking_number);
        $this->assertSame('Order 000000401 is now Complete on Gear Depot, with the tracking number on the shipment.', session('status'));
        $this->assertStringContainsString('with the tracking number on the shipment', session('status'));
    }

    public function test_complete_without_a_tracking_number_ships_quietly(): void
    {
        $store = $this->magentoStore();
        $mirror = $this->processingOrder($store);
        $this->answerReads(401, $this->magentoOrder(401, 'processing'), $this->magentoOrder(401, 'complete', ['base_total_invoiced' => 80], $this->shipped()));
        $this->magentoAnswers['POST order/401/ship'] = '31';
        $this->magentoAnswers['POST order/401/invoice'] = '41';
        $this->magentoAnswers['POST orders/401/comments'] = 'true';
        $this->magentoAnswers['GET shipments'] = ['items' => [['entity_id' => 31, 'tracks' => []]], 'total_count' => 1];

        $this->setStatus($store, $mirror, ['status' => 'complete', 'note' => 'Left at the gate.'])->assertRedirect()->assertSessionHas('status');

        $ship = $this->magentoCalls('POST', 'order/401/ship')[0]['body'];
        $this->assertFalse($ship['notify']);
        $this->assertArrayNotHasKey('tracks', $ship);
        $this->assertCount(1, $this->magentoCalls('POST', 'order/401/invoice'));
        $comment = $this->magentoCalls('POST', 'orders/401/comments');
        $this->assertCount(1, $comment, 'the typed note goes up after the shipment');
        $h = $comment[0]['body']['statusHistory'];
        $this->assertSame(['Left at the gate.', 1, 401, 0], [$h['comment'], $h['is_visible_on_front'], $h['parent_id'], $h['is_customer_notified']]);
        $this->assertArrayNotHasKey('status', $h);
        $this->assertSame('Order 000000401 is now Complete on Gear Depot.', session('status'));
    }

    public function test_complete_on_a_shipped_order_adds_the_track_and_does_not_ship_again(): void
    {
        $store = $this->magentoStore();
        $before = $this->magentoOrder(401, 'processing', ['base_total_invoiced' => 80], $this->shipped());
        $this->magentoAnswers['GET shipments'] = ['items' => [['entity_id' => 30, 'tracks' => []], ['entity_id' => 31, 'tracks' => []]], 'total_count' => 2];
        $this->syncOrders($store, [$before]);
        $mirror = $this->mirror(401);
        $this->answerReads(401, $before, $this->magentoOrder(401, 'complete', ['base_total_invoiced' => 80], $this->shipped()));
        $this->magentoAnswers['POST shipment/track'] = '7';

        $this->setStatus($store, $mirror, ['status' => 'complete', 'tracking_number' => 'JT9'])->assertRedirect()->assertSessionHas('status');

        $this->assertSame([], $this->magentoCalls('POST', 'order/401/ship'));
        $this->assertSame(['order_id' => 401, 'parent_id' => 31, 'track_number' => 'JT9', 'title' => 'Tracking', 'carrier_code' => 'custom'], $this->magentoCalls('POST', 'shipment/track')[0]['body']['entity']);
        $this->assertSame([], $this->magentoCalls('POST', 'order/401/invoice'), 'already fully invoiced');
        $this->assertSame('complete', $mirror->fresh()->status);
    }

    public function test_a_tracking_number_already_on_the_shipments_is_not_added_twice_and_the_rest_is_invoiced(): void
    {
        $store = $this->magentoStore();
        $before = $this->magentoOrder(401, 'processing', ['base_total_invoiced' => 0], $this->shipped());
        $this->magentoAnswers['GET shipments'] = ['items' => [['entity_id' => 31, 'tracks' => [['track_number' => 'JT9']]]], 'total_count' => 1];
        $this->syncOrders($store, [$before]);
        $mirror = $this->mirror(401);
        $this->answerReads(401, $before, $this->magentoOrder(401, 'complete', ['base_total_invoiced' => 80], $this->shipped()));
        $this->magentoAnswers['POST order/401/invoice'] = '41';

        $this->setStatus($store, $mirror, ['status' => 'complete', 'tracking_number' => 'JT9'])->assertRedirect()->assertSessionHas('status');

        $this->assertSame([], $this->magentoCalls('POST', 'order/401/ship'));
        $this->assertSame([], $this->magentoCalls('POST', 'shipment/track'));
        $this->assertCount(1, $this->magentoCalls('POST', 'order/401/invoice'));
    }

    public function test_a_refused_invoice_after_a_shipment_names_both_and_re_reads_the_order(): void
    {
        $store = $this->magentoStore();
        $mirror = $this->processingOrder($store);
        $this->answerReads(401, $this->magentoOrder(401, 'processing'), $this->magentoOrder(401, 'processing', [], $this->shipped()));
        $this->magentoAnswers['POST order/401/ship'] = '31';
        $this->magentoAnswers['POST order/401/invoice'] = [400, ['message' => 'The order does not allow an invoice to be created.']];
        $this->magentoAnswers['GET shipments'] = ['items' => [['entity_id' => 31, 'tracks' => [['track_number' => 'JT123']]]], 'total_count' => 1];

        $this->setStatus($store, $mirror, ['status' => 'complete', 'tracking_number' => 'JT123'])->assertRedirect()->assertSessionHas('error');

        $this->assertSame('Magento refused: Shipped on Gear Depot with tracking JT123, but the invoice was refused: The order does not allow an invoice to be created.', session('error'));
        $this->assertCount(2, $this->magentoCalls('GET', 'orders/401'));
        $this->assertCount(1, $this->magentoCalls('POST', 'order/401/invoice'), 'nothing is retried');
        $this->assertSame('JT123', $mirror->fresh()->tracking_number, 'the re-read shows what Magento holds now');
    }

    public function test_a_refused_order_read_does_nothing_and_says_magentos_words(): void
    {
        $store = $this->magentoStore();
        $mirror = $this->processingOrder($store);
        $this->magentoAnswers['GET orders/401'] = [401, ['message' => 'The consumer isn\'t authorized to access %resources.', 'parameters' => ['resources' => 'Magento_Sales::actions_view']]];

        $this->setStatus($store, $mirror, ['status' => 'complete'])->assertRedirect()->assertSessionHas('error');

        $this->assertStringStartsWith('Magento refused: The Integration is not allowed to do this', session('error'));
        $this->assertStringContainsString('Magento_Sales::actions_view', session('error'));
        $this->assertSame([], array_values(array_filter($this->magentoCalls, fn ($c) => $c['method'] === 'POST')));
        $this->assertSame('processing', $mirror->fresh()->status);
    }

    public function test_cancel_that_magento_declines_is_said_in_words(): void
    {
        $store = $this->magentoStore();
        $mirror = $this->processingOrder($store);
        $this->answerReads(401, $this->magentoOrder(401, 'processing', ['base_total_invoiced' => 80]), $this->magentoOrder(401, 'processing', ['base_total_invoiced' => 80]));
        $this->magentoAnswers['POST orders/401/cancel'] = 'false';

        $this->setStatus($store, $mirror, ['status' => 'canceled', 'note' => 'Buyer asked.'])->assertRedirect()->assertSessionHas('error');

        $this->assertStringContainsString('Magento would not cancel order 000000401', session('error'));
        $this->assertSame('Magento refused: Magento would not cancel order 000000401: an order that is invoiced or shipped is refunded with a credit memo in Magento.', session('error'));
        $this->assertSame([], $this->magentoCalls('POST', 'orders/401/comments'), 'the note waits on the action');
        $this->assertCount(2, $this->magentoCalls('GET', 'orders/401'));
        $this->assertSame('processing', $mirror->fresh()->status);
    }

    public function test_cancel_that_magento_accepts_moves_the_row(): void
    {
        $store = $this->magentoStore();
        $mirror = $this->processingOrder($store);
        $this->answerReads(401, $this->magentoOrder(401, 'processing'), $this->magentoOrder(401, 'canceled'));
        $this->magentoAnswers['POST orders/401/cancel'] = 'true';

        $this->setStatus($store, $mirror, ['status' => 'canceled'])->assertRedirect()->assertSessionHas('status');

        $this->assertCount(1, $this->magentoCalls('POST', 'orders/401/cancel'));
        $this->assertSame('canceled', $mirror->fresh()->status);
        $this->assertSame('Order 000000401 is now Canceled on Gear Depot.', session('status'));
    }

    public function test_hold_and_releasing_it(): void
    {
        $store = $this->magentoStore();
        $mirror = $this->processingOrder($store);
        $this->answerReads(401, $this->magentoOrder(401, 'processing'), $this->magentoOrder(401, 'holded'));
        $this->magentoAnswers['POST orders/401/hold'] = 'true';

        $this->setStatus($store, $mirror, ['status' => 'holded'])->assertRedirect()->assertSessionHas('status');

        $this->assertCount(1, $this->magentoCalls('POST', 'orders/401/hold'));
        $this->assertSame([], $this->magentoCalls('POST', 'orders/401/unhold'));
        $this->assertSame('holded', $mirror->fresh()->status);
        $this->assertSame('Order 000000401 is now On hold on Gear Depot.', session('status'));
        $this->assertDatabaseHas('activity_logs', ['subject_type' => 'MagentoOrder', 'subject_id' => $mirror->id, 'subject_label' => 'Set On hold on Gear Depot']);
        $this->assertDatabaseMissing('activity_logs', ['subject_label' => 'Set holded on Magento']);

        $this->magentoCalls = [];
        $this->answerReads(401, $this->magentoOrder(401, 'holded'), $this->magentoOrder(401, 'processing'));
        $this->magentoAnswers['POST orders/401/unhold'] = 'true';
        $this->magentoAnswers['POST orders/401/comments'] = 'true';

        $this->setStatus($store, $mirror, ['status' => 'processing'])->assertRedirect()->assertSessionHas('status');

        $this->assertSame(['POST orders/401/unhold', 'POST orders/401/comments'], array_values(array_map(
            fn ($c) => $c['method'] . ' ' . $c['path'],
            array_filter($this->magentoCalls, fn ($c) => $c['method'] === 'POST'),
        )));
        $h = $this->magentoCalls('POST', 'orders/401/comments')[0]['body']['statusHistory'];
        $this->assertSame(['processing', 'Status set to Processing by VentaSync.'], [$h['status'], $h['comment']]);
        $this->assertSame('processing', $mirror->fresh()->status);
        $this->assertSame([], $this->magentoCalls('POST', 'orders/401/hold'));
    }

    public function test_a_hold_magento_will_not_release_refuses_before_anything_else(): void
    {
        $store = $this->magentoStore();
        $this->syncOrders($store, [$this->magentoOrder(401, 'holded')]);
        $mirror = $this->mirror(401);
        $this->answerReads(401, $this->magentoOrder(401, 'holded'), $this->magentoOrder(401, 'holded'));
        $this->magentoAnswers['POST orders/401/unhold'] = 'false';

        $this->setStatus($store, $mirror, ['status' => 'complete', 'tracking_number' => 'JT1'])->assertRedirect()->assertSessionHas('error');

        $this->assertSame('Magento refused: Magento did not release the hold on order 000000401.', session('error'));
        $this->assertSame([], $this->magentoCalls('POST', 'order/401/ship'));
        $this->assertCount(2, $this->magentoCalls('GET', 'orders/401'));
    }

    public function test_a_hold_magento_declines_names_the_current_status(): void
    {
        $store = $this->magentoStore();
        $mirror = $this->processingOrder($store);
        $this->answerReads(401, $this->magentoOrder(401, 'payment_review'), $this->magentoOrder(401, 'payment_review'));
        $this->magentoAnswers['POST orders/401/hold'] = 'false';

        $this->setStatus($store, $mirror, ['status' => 'holded'])->assertSessionHas('error');

        $this->assertSame('Magento refused: Magento would not put order 000000401 on hold from Payment review.', session('error'));
        $this->assertSame('payment_review', $mirror->fresh()->status);
    }

    public function test_any_other_status_is_a_comment_carrying_it(): void
    {
        $store = $this->magentoStore();
        $mirror = $this->processingOrder($store);
        $this->answerReads(401, $this->magentoOrder(401, 'processing'), $this->magentoOrder(401, 'pending_payment'));
        $this->magentoAnswers['POST orders/401/comments'] = 'true';

        $this->setStatus($store, $mirror, ['status' => 'pending_payment', 'tracking_number' => 'JT5', 'note' => 'Waiting on the bank.'])->assertRedirect()->assertSessionHas('status');

        $calls = $this->magentoCalls('POST', 'orders/401/comments');
        $this->assertCount(1, $calls, 'one comment carries the status, the note and the tracking number');
        $h = $calls[0]['body']['statusHistory'];
        $this->assertSame(['pending_payment', 401, 0], [$h['status'], $h['parent_id'], $h['is_customer_notified']]);
        $this->assertSame(0, $h['is_visible_on_front']);
        $this->assertSame('Waiting on the bank. Tracking number: JT5.', $h['comment']);
        $this->assertSame('pending_payment', $mirror->fresh()->status);
        $this->assertSame([], $this->magentoCalls('POST', 'order/401/ship'));
    }

    public function test_a_complete_order_takes_another_tracking_number_from_its_row(): void
    {
        $store = $this->magentoStore();
        $done = $this->magentoOrder(401, 'complete', ['base_total_invoiced' => 80], $this->shipped());
        $this->magentoAnswers['GET shipments'] = ['items' => [['entity_id' => 31, 'tracks' => [['track_number' => 'JT1']]]], 'total_count' => 1];
        $this->syncOrders($store, [$done]);
        $mirror = $this->mirror(401);
        $this->assertSame('JT1', $mirror->tracking_number);
        $this->answerReads(401, $done, $done);
        $this->magentoAnswers['POST shipment/track'] = '8';

        $this->setStatus($store, $mirror, ['status' => 'complete', 'tracking_number' => 'JT2'])->assertRedirect()->assertSessionHas('status');

        $this->assertSame(['order_id' => 401, 'parent_id' => 31, 'track_number' => 'JT2', 'title' => 'Tracking', 'carrier_code' => 'custom'], $this->magentoCalls('POST', 'shipment/track')[0]['body']['entity']);
        $this->assertSame([], $this->magentoCalls('POST', 'order/401/ship'));
        $this->assertSame([], $this->magentoCalls('POST', 'order/401/invoice'));
        $this->assertSame('Added tracking number JT2 to order 000000401 on Gear Depot.', session('status'));

        $this->magentoCalls = [];
        $this->setStatus($store, $mirror, ['status' => 'complete', 'tracking_number' => 'JT1'])->assertRedirect();
        $this->assertSame('Order 000000401 is already Complete on Gear Depot; nothing was changed.', session('status'));
        $this->assertSame([], $this->magentoCalls, 'the pre-filled number alone sends nothing');
    }

    public function test_a_pre_filled_tracking_number_is_not_sent_or_claimed(): void
    {
        $store = $this->magentoStore();
        $before = $this->magentoOrder(401, 'processing', [], $this->shipped());
        $this->magentoAnswers['GET shipments'] = ['items' => [['entity_id' => 31, 'tracks' => [['track_number' => 'JT9']]]], 'total_count' => 1];
        $this->syncOrders($store, [$before]);
        $mirror = $this->mirror(401);
        $this->answerReads(401, $before, $this->magentoOrder(401, 'pending', [], $this->shipped()));
        $this->magentoAnswers['POST orders/401/comments'] = 'true';

        $this->setStatus($store, $mirror, ['status' => 'pending', 'tracking_number' => 'JT9'])->assertRedirect()->assertSessionHas('status');

        $this->assertSame('Status set to Pending by VentaSync.', $this->magentoCalls('POST', 'orders/401/comments')[0]['body']['statusHistory']['comment']);
        $this->assertSame('Order 000000401 is now Pending on Gear Depot.', session('status'));
    }

    public function test_a_row_change_to_the_status_the_order_already_has_sends_nothing(): void
    {
        $store = $this->magentoStore();
        $mirror = $this->processingOrder($store);

        $this->setStatus($store, $mirror, ['status' => 'processing'])->assertRedirect()->assertSessionHas('status');

        $this->assertSame('Order 000000401 is already Processing on Gear Depot; nothing was changed.', session('status'));
        $this->assertSame([], $this->magentoCalls('GET', 'orders/401'));
        $this->assertSame([], array_values(array_filter($this->magentoCalls, fn ($c) => $c['method'] === 'POST')));
    }

    public function test_a_tracking_number_with_no_shipment_to_add_it_to_names_the_order_and_the_number(): void
    {
        $store = $this->magentoStore();
        $before = $this->magentoOrder(401, 'processing', ['base_total_invoiced' => 80], $this->shipped());
        $this->magentoAnswers['GET shipments'] = ['items' => [], 'total_count' => 0];
        $this->syncOrders($store, [$before]);
        $mirror = $this->mirror(401);
        $this->answerReads(401, $before, $before);

        $this->setStatus($store, $mirror, ['status' => 'complete', 'tracking_number' => 'JT7'])->assertRedirect()->assertSessionHas('error');

        $this->assertSame('Magento refused: Magento has no shipment on order 000000401 to add tracking number JT7 to.', session('error'));
        $this->assertSame([], $this->magentoCalls('POST', 'shipment/track'));
    }

    public function test_the_writer_returns_null_when_done_and_the_refusal_otherwise(): void
    {
        $store = $this->magentoStore();
        $mirror = $this->processingOrder($store);
        $this->answerReads(401, $this->magentoOrder(401, 'processing'), $this->magentoOrder(401, 'fraud'));
        $this->magentoAnswers['POST orders/401/comments'] = 'true';

        $writer = MagentoOrderStatusWriter::for($store);
        $this->assertNull($writer->apply($mirror, 'fraud', '', ''));
        $this->assertSame('Status set to Suspected fraud by VentaSync.', $this->magentoCalls('POST', 'orders/401/comments')[0]['body']['statusHistory']['comment']);

        $this->answerReads(401, $this->magentoOrder(401, 'fraud'), $this->magentoOrder(401, 'fraud'));
        $this->magentoAnswers['POST orders/401/comments'] = [400, ['message' => 'The "%1" status is not assigned.', 'parameters' => ['pending']]];
        $this->assertSame('The "pending" status is not assigned.', $writer->apply($mirror->fresh(), 'pending', '', ''));
    }

    public function test_the_orders_page_is_a_flat_list_with_magentos_status_words(): void
    {
        $store = $this->magentoStore();
        $this->syncOrders($store, [
            $this->magentoOrder(401, 'processing'),
            $this->magentoOrder(402, 'complete', ['base_total_invoiced' => 80], $this->shipped()),
            $this->magentoOrder(403, 'holded'),
        ]);
        $manager = $this->manager();

        $page = $this->actingAs($manager)->get(route('ext.magento.orders.index', ['store' => $store->id]))->assertOk();
        $page->assertSee('000000401')->assertSee('000000402')->assertSee('000000403');
        $page->assertSee('Processing (1)')->assertSee('Complete (1)')->assertSee('On hold')->assertSee('Change status')
            ->assertSee('Pending payment')->assertSee('Suspected fraud')
            ->assertDontSee('Set back to Processing')->assertDontSee('webhooks')->assertDontSee('Completed');
        $page->assertSee("Change the selected orders' status on Gear Depot? Magento applies it at once. Complete ships what is left and invoices what is not invoiced. The customers are not emailed.", false)
            ->assertSee("Change :n orders' status on Gear Depot? Magento applies it at once. Complete ships what is left and invoices what is not invoiced. The customers are not emailed.", false)
            ->assertDontSee('the customers are notified');
        $html = $page->getContent();
        $this->assertSame(3, substr_count($html, 'class="fq-rowform"'), 'a complete order keeps its form, for another tracking number');
        $this->assertMatchesRegularExpression('/<option value="complete"\s+data-confirm-text="[^"]*"\s+selected/', $html, 'complete is the default target');
        $page->assertSee('data-confirm="Complete order 000000401 on Gear Depot? Magento ships what is left at once, with the tracking number if you type a new one, and invoices what is not invoiced."', false)
            ->assertSee('data-confirm="Add the tracking number you typed to order 000000402 on Gear Depot? Magento adds it to the order&#039;s last shipment at once."', false)
            ->assertSee('data-confirm-text="Cancel order 000000401 on Gear Depot? Magento cancels it at once.', false)
            ->assertSee('data-confirm-text="Put order 000000401 on hold on Gear Depot? Magento holds it at once."', false)
            ->assertSee('data-confirm-text="Set order 000000403 to Pending on Gear Depot? Magento applies it at once and adds a comment saying so, with the tracking number if you type a new one. The hold is released first."', false)
            ->assertDontSee('if you typed one');
        $this->assertSame(2 * count(\Extensions\Magento\Models\MagentoOrderStatusMap::STATUSES) + 1, preg_match_all('/<option\b[^>]*\bdata-confirm-text="/', $html), 'a complete order offers only Complete');
        $this->assertSame(2, substr_count($html, 'order 000000402 on Gear Depot? Magento adds it'), 'the form and its one target say it adds the tracking number');

        $this->actingAs($manager)->get(route('ext.magento.orders.index', ['store' => $store->id, 'status' => 'complete']))->assertOk()
            ->assertSee('000000402')->assertDontSee('000000403');
        $this->actingAs($this->userWith(['view_channel/magento']))->get(route('ext.magento.orders.index', ['store' => $store->id]))->assertOk()->assertSee('Change status');

        $mirror = $this->mirror(401);
        $this->actingAs($manager)->from(route('ext.magento.orders.index', ['store' => $store->id]))
            ->post(route('ext.magento.orders.status', ['store' => $store->id, 'order' => $mirror->id]), ['status' => 'shipped'])
            ->assertSessionHasErrors('status');
        $this->actingAs($manager)->from(route('ext.magento.orders.index', ['store' => $store->id]))
            ->post(route('ext.magento.orders.status', ['store' => $store->id, 'order' => $mirror->id]), ['status' => 'completed'])
            ->assertSessionHasErrors('status');
        $this->assertSame([], $this->magentoCalls('GET', 'orders/401'));
    }

    public function test_bulk_change_status_skips_orders_already_there_and_says_so(): void
    {
        $store = $this->magentoStore();
        $this->syncOrders($store, [
            $this->magentoOrder(501, 'processing'),
            $this->magentoOrder(502, 'holded'),
            $this->magentoOrder(503, 'complete', ['base_total_invoiced' => 80], $this->shipped()),
        ]);
        $this->magentoAnswers['GET shipments'] = ['items' => [['entity_id' => 9, 'tracks' => []]], 'total_count' => 1];
        foreach ([501 => 'processing', 502 => 'holded'] as $id => $now) {
            $this->answerReads($id, $this->magentoOrder($id, $now), $this->magentoOrder($id, 'complete', ['base_total_invoiced' => 80], $this->shipped()));
            $this->magentoAnswers['POST order/' . $id . '/ship'] = '9';
            $this->magentoAnswers['POST order/' . $id . '/invoice'] = '10';
        }
        $this->magentoAnswers['POST orders/502/unhold'] = 'true';
        $ids = MagentoOrder::query()->whereIn('magento_order_id', [501, 502, 503])->pluck('id')->all();

        $this->actingAs($this->manager())->from(route('ext.magento.orders.index', ['store' => $store->id]))
            ->post(route('ext.magento.orders.bulk_status', ['store' => $store->id]), ['status' => 'complete', 'ids' => $ids])
            ->assertRedirect()->assertSessionHas('status');

        $this->assertCount(1, $this->magentoCalls('POST', 'order/501/ship'));
        $this->assertCount(1, $this->magentoCalls('POST', 'order/502/ship'));
        $this->assertCount(1, $this->magentoCalls('POST', 'orders/502/unhold'));
        $this->assertSame([], $this->magentoCalls('GET', 'orders/503'), 'the order already complete is not touched');
        $this->assertSame([], $this->magentoCalls('POST', 'order/503/ship'));
        $this->assertFalse($this->magentoCalls('POST', 'order/501/ship')[0]['body']['notify']);
        $this->assertStringContainsString('2 orders now Complete on Gear Depot.', session('status'));
        $this->assertStringContainsString('1 already Complete, left as is.', session('status'));
        $this->assertSame(['complete', 'complete', 'complete'], MagentoOrder::query()->whereIn('magento_order_id', [501, 502, 503])->orderBy('magento_order_id')->pluck('status')->all());
    }

    public function test_bulk_change_status_takes_at_most_fifty_orders(): void
    {
        $store = $this->magentoStore();

        $this->actingAs($this->manager())->from(route('ext.magento.orders.index', ['store' => $store->id]))
            ->post(route('ext.magento.orders.bulk_status', ['store' => $store->id]), ['status' => 'complete', 'ids' => range(1, 51)])
            ->assertRedirect()->assertSessionHas('error', 'Change the status of at most 50 orders at a time; Magento takes several calls for each.');

        $this->assertSame([], $this->magentoCalls);
    }

    public function test_the_status_tones_and_labels_cover_every_magento_status(): void
    {
        foreach (MagentoOrderStatusMap::STATUSES as $s) {
            $this->assertNotSame('neutral', ChannelStatusTone::toneFor('magento.orders', $s), $s);
        }
        $this->assertSame('On hold', ChannelStatusTone::labelFor('magento.orders', 'holded'));
        $this->assertSame('Pending payment', ChannelStatusTone::labelFor('magento.orders', 'pending_payment'));
        $this->assertSame(
            ['Pending', 'Pending payment', 'Processing', 'On hold', 'Complete', 'Closed', 'Canceled', 'Suspected fraud', 'Payment review'],
            array_map(fn ($s) => ChannelStatusTone::labelFor('magento.orders', $s), MagentoOrderStatusMap::STATUSES),
        );
        $this->assertSame(
            ['info', 'info', 'warning', 'info', 'success', 'success', 'danger', 'danger', 'warning'],
            array_map(fn ($s) => ChannelStatusTone::toneFor('magento.orders', $s), MagentoOrderStatusMap::STATUSES),
        );
    }
}

<?php

namespace Tests\Feature;

use App\Extensions\ExtensionManager;
use App\Models\Admin\Permission;
use App\Models\Admin\UserGroup;
use App\Models\User;
use Extensions\Magento\MagentoExtension;
use Extensions\Magento\Models\MagentoListingLink;
use Extensions\Magento\Models\MagentoOrder;
use Extensions\Magento\Models\MagentoOrderProduct;
use Extensions\Magento\Models\MagentoOrderStatusMap;
use Extensions\Magento\Models\MagentoStore;
use Extensions\Magento\Services\Magento\MagentoOrderSync;
use Extensions\Magento\Services\Magento\MagentoSaleLines;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\FakesMagento;
use Tests\Support\GrantsFulfillment;
use Tests\TestCase;

class MagentoOrdersTest extends TestCase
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
    }

    private function manager(): User
    {
        $group = UserGroup::create(['name' => 'Magento orders group ' . (++$this->groupSeq)]);
        $group->permissions()->attach(Permission::whereIn('key', ['manage_fulfillment', 'view_channel/magento', 'manage_channel/magento', 'view_channel/magento', 'view_sales/order'])->pluck('id')->all());

        return $this->fulfillChannelRoots(User::factory()->create(['user_group_id' => $group->id]));
    }

    private function store(): MagentoStore
    {
        return $this->magentoStore(['sync_last_days' => 30]);
    }

    private function seedProduct(string $name, string $sku, int $qty = 10): int
    {
        $id = DB::table('products')->insertGetId([
            'sku' => $sku, 'quantity' => $qty, 'price' => 100, 'status' => 1, 'image' => '',
            'weight' => 1, 'length' => 1, 'width' => 1, 'height' => 1, 'brand_id' => 0,
            'date_added' => now()->subDay(), 'date_modified' => now()->subDay(),
        ]);
        DB::table('product_descriptions')->insert([
            'product_id' => $id, 'language_id' => (int) config('catalog.default_language_id'), 'name' => $name, 'description' => '',
            'meta_title' => '', 'meta_description' => '', 'meta_keyword' => '', 'tag' => '',
        ]);

        return $id;
    }

    private function coreStatusId(string $name, int $subtractStock = 0): int
    {
        $lang = (int) config('catalog.default_language_id');
        $id = DB::table('order_statuses')->where('language_id', $lang)->whereRaw('LOWER(name) = ?', [strtolower($name)])->value('order_status_id');
        if (! $id) {
            $id = ((int) DB::table('order_statuses')->max('order_status_id')) + 1;
            DB::table('order_statuses')->insert(['order_status_id' => $id, 'language_id' => $lang, 'name' => $name, 'subtract_stock' => $subtractStock]);
        }

        return (int) $id;
    }

    private function item(int $itemId, string $sku, int $qty, float $rowTotal, array $extra = []): array
    {
        return array_merge([
            'item_id' => $itemId, 'parent_item_id' => null, 'product_id' => 500 + $itemId, 'product_type' => 'simple',
            'sku' => $sku, 'name' => 'Strap', 'qty_ordered' => $qty, 'qty_shipped' => 0,
            'price' => $qty > 0 ? $rowTotal / $qty : 0, 'base_price' => $qty > 0 ? $rowTotal / $qty : 0,
            'row_total' => $rowTotal, 'base_row_total' => $rowTotal, 'discount_amount' => 0, 'base_discount_amount' => 0,
        ], $extra);
    }

    private function magentoOrder(int $id, string $status, array $items, array $extra = []): array
    {
        $rows = array_sum(array_map(fn ($i) => $i['parent_item_id'] === null ? (float) $i['base_row_total'] : 0.0, $items));
        $address = [
            'firstname' => 'Ana', 'lastname' => 'Cruz', 'street' => ['1 Main St', 'Unit 4'], 'city' => 'Makati',
            'region' => 'Metro Manila', 'postcode' => '1200', 'country_id' => 'PH', 'telephone' => '0917', 'email' => 'ana@example.com',
        ];

        return array_merge([
            'entity_id' => $id, 'increment_id' => '000000' . $id, 'state' => 'processing', 'status' => $status,
            'store_id' => 1, 'base_currency_code' => 'PHP', 'order_currency_code' => 'USD',
            'grand_total' => 9999, 'base_grand_total' => $rows, 'base_subtotal' => $rows,
            'base_shipping_amount' => 0, 'base_discount_amount' => 0, 'base_tax_amount' => 0,
            'customer_email' => 'ana@example.com', 'customer_firstname' => 'Ana', 'customer_lastname' => 'Cruz',
            'remote_ip' => '203.0.113.9',
            'billing_address' => $address,
            'payment' => ['method' => 'checkmo', 'additional_information' => ['Check / Money order']],
            'shipping_description' => 'Flat Rate - Fixed',
            'extension_attributes' => ['shipping_assignments' => [['shipping' => ['address' => $address, 'method' => 'flatrate_flatrate']]]],
            'created_at' => '2026-11-20 08:00:00', 'updated_at' => '2026-11-20 08:30:00',
            'items' => $items,
        ], $extra);
    }

    private function answerOrders(array $orders): void
    {
        $this->magentoAnswers['GET orders'] = ['items' => $orders, 'total_count' => count($orders)];
    }

    private function pull(MagentoStore $store)
    {
        $log = MagentoOrderSync::for($store)->pull();
        $this->assertSame('completed', $log->status, (string) $log->error_message);

        return $log;
    }

    private function coreOrder(MagentoStore $store, int $id): object
    {
        return DB::table('orders')->where('channel', 'magento:' . $store->id)->where('channel_order_id', (string) $id)->first();
    }

    public function test_a_pull_mirrors_the_orders_and_writes_the_core_order_stamped_with_the_store(): void
    {
        $store = $this->store();
        $pid = $this->seedProduct('Guitar strap', 'STRAP-4');
        $processing = $this->coreStatusId('Processing');
        $this->answerOrders([$this->magentoOrder(401, 'processing', [$this->item(1, 'STRAP-4', 1, 80.0, ['name' => 'Guitar strap'])])]);

        $log = $this->pull($store);
        $this->assertSame(1, $log->records_created);

        $search = $this->magentoCalls('GET', 'orders')[0]['query']['searchCriteria'];
        $filters = $search['filter_groups'];
        $this->assertSame(['updated_at', 'gteq'], [$filters[0]['filters'][0]['field'], $filters[0]['filters'][0]['condition_type']]);
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $filters[0]['filters'][0]['value']);
        $this->assertSame(['store_id', '1', 'eq'], [$filters[1]['filters'][0]['field'], (string) $filters[1]['filters'][0]['value'], $filters[1]['filters'][0]['condition_type']]);
        $this->assertSame([['field' => 'updated_at', 'direction' => 'ASC'], ['field' => 'entity_id', 'direction' => 'ASC']], $search['sortOrders']);
        $this->assertSame(['100', '1'], [(string) $search['pageSize'], (string) $search['currentPage']]);
        $this->assertSame('default', $this->magentoCalls('GET', 'orders')[0]['scope']);

        $mirror = MagentoOrder::query()->where('magento_order_id', 401)->firstOrFail();
        $this->assertSame(['000000401', 'processing', 'PHP', 'Check / Money order', 'Flat Rate - Fixed'], [$mirror->magento_order_number, $mirror->status, $mirror->currency, $mirror->payment_method_title, $mirror->shipping_method]);
        $this->assertSame(['checkmo', 'Ana Cruz', 'ana@example.com', '0917'], [$mirror->payment_method, $mirror->customer_name, $mirror->customer_email, $mirror->customer_telephone]);
        $this->assertEquals([['method' => 'flatrate_flatrate', 'title' => 'Flat Rate - Fixed', 'total' => 0]], $mirror->shipping_lines);
        $this->assertSame(['2026-11-20 08:00:00', '2026-11-20 08:30:00'], [$mirror->order_created_at->format('Y-m-d H:i:s'), $mirror->order_updated_at->format('Y-m-d H:i:s')]);
        $this->assertSame('', $mirror->tracking_number);

        $core = $this->coreOrder($store, 401);
        $this->assertSame([(int) $store->id, 'Gear Depot', '1 Main St', 'Unit 4'], [(int) $core->store_id, $core->store_name, $core->shipping_address_1, $core->shipping_address_2]);
        $this->assertSame(['Ana', 'Cruz', 'ana@example.com', '0917', 'Makati', '1200', 'PH', 'Metro Manila'], [$core->firstname, $core->lastname, $core->email, $core->telephone, $core->shipping_city, $core->shipping_postcode, $core->shipping_country, $core->shipping_zone]);
        $this->assertSame(['Check / Money order', 'Flat Rate - Fixed', '203.0.113.9', 'PHP'], [$core->payment_method, $core->shipping_method, $core->ip, $core->currency_code]);
        $this->assertNull($core->tracking_url);
        $this->assertSame($processing, (int) $core->order_status_id);
        $this->assertEquals(80.0, (float) $core->total, 'the total is the base grand total, not the order currency one');
        $this->assertSame((int) $core->order_id, (int) $mirror->sales_order_id);

        $lines = DB::table('order_products')->where('order_id', $core->order_id)->get();
        $this->assertCount(1, $lines);
        $this->assertSame([$pid, 'STRAP-4', 1], [(int) $lines[0]->product_id, $lines[0]->sku, (int) $lines[0]->quantity]);
        $this->assertNotNull($store->fresh()->last_order_sync_at);
    }

    public function test_a_full_pull_leaves_the_date_out_and_walks_every_page(): void
    {
        $store = $this->store();
        $this->seedProduct('Strap', 'STRAP-6');
        $pages = [];
        $this->magentoAnswers['GET orders'] = function (array $q) use (&$pages) {
            $page = (int) $q['searchCriteria']['currentPage'];
            $pages[] = $page;

            return ['items' => [$this->magentoOrder(600 + $page, 'pending', [$this->item($page, 'STRAP-6', 1, 10.0)])], 'total_count' => 201];
        };

        $log = MagentoOrderSync::for($store)->pull(full: true);

        $this->assertSame('completed', $log->status, (string) $log->error_message);
        $this->assertSame([1, 2, 3], $pages);
        $this->assertSame(3, $log->records_created);
        $filters = $this->magentoCalls('GET', 'orders')[0]['query']['searchCriteria']['filter_groups'];
        $this->assertCount(1, $filters);
        $this->assertSame('store_id', $filters[0]['filters'][0]['field']);
    }

    public function test_a_since_date_in_the_web_format_is_sent_in_magentos_format(): void
    {
        $store = $this->store();
        $this->answerOrders([]);

        MagentoOrderSync::for($store)->pull(since: '2026-11-01T00:00:00');

        $this->assertSame('2026-11-01 00:00:00', $this->magentoCalls('GET', 'orders')[0]['query']['searchCriteria']['filter_groups'][0]['filters'][0]['value']);
    }

    public function test_the_status_map_wins_over_the_name_match_and_a_status_change_moves_stock(): void
    {
        $store = $this->store();
        $pid = $this->seedProduct('Strap', 'STRAP-2', 10);
        $shelf = $this->coreStatusId('Back on shelf', 0);
        MagentoOrderStatusMap::create(['store_id' => $store->id, 'magento_status' => 'canceled', 'order_status_id' => $shelf]);
        $pending = $this->coreStatusId('Pending');

        $this->answerOrders([$this->magentoOrder(201, 'pending', [$this->item(1, 'STRAP-2', 3, 300.0)])]);
        $this->pull($store);
        $core = $this->coreOrder($store, 201);
        $this->assertSame($pending, (int) $core->order_status_id);
        $this->assertSame(7, (int) DB::table('products')->where('product_id', $pid)->value('quantity'), 'a pending order holds its stock');

        $this->answerOrders([$this->magentoOrder(201, 'canceled', [$this->item(1, 'STRAP-2', 3, 300.0)])]);
        $log = $this->pull($store);
        $this->assertSame(1, $log->records_updated);
        $core = $this->coreOrder($store, 201);
        $this->assertSame($shelf, (int) $core->order_status_id, 'the store\'s own map wins over the Canceled name');
        $this->assertSame(1, DB::table('order_history')->where('order_id', $core->order_id)->where('order_status_id', $shelf)->count());
        $this->assertSame(10, (int) DB::table('products')->where('product_id', $pid)->value('quantity'), 'the status change gave the stock back');
    }

    public function test_magento_statuses_resolve_to_core_statuses_by_name(): void
    {
        $store = $this->store();
        $this->seedProduct('Strap', 'STRAP-3');
        $onHold = $this->coreStatusId('On Hold');
        $complete = $this->coreStatusId('Complete');
        $canceled = $this->coreStatusId('Canceled');
        $pending = $this->coreStatusId('Pending');
        $this->assertSame(0, DB::table('order_statuses')->whereRaw('LOWER(name) IN (?, ?)', ['suspected fraud', 'fraud'])->count());

        $this->answerOrders([
            $this->magentoOrder(301, 'holded', [$this->item(1, 'STRAP-3', 1, 10.0)]),
            $this->magentoOrder(302, 'complete', [$this->item(2, 'STRAP-3', 1, 10.0)]),
            $this->magentoOrder(303, 'canceled', [$this->item(3, 'STRAP-3', 1, 10.0)]),
            $this->magentoOrder(304, 'fraud', [$this->item(4, 'STRAP-3', 1, 10.0)]),
        ]);
        $this->pull($store);

        $this->assertSame(
            [301 => $onHold, 302 => $complete, 303 => $canceled, 304 => $pending],
            collect([301, 302, 303, 304])->mapWithKeys(fn ($id) => [$id => (int) $this->coreOrder($store, $id)->order_status_id])->all(),
        );
    }

    public function test_a_configurable_line_becomes_one_core_line_keyed_to_the_child(): void
    {
        $store = $this->store();
        $pid = $this->seedProduct('Shirt', 'SHIRT', 10);
        $lang = (int) config('catalog.default_language_id');
        $typeId = DB::table('variation_types')->insertGetId(['type' => 'select', 'sort_order' => 0]);
        DB::table('variation_type_descriptions')->insert(['variation_type_id' => $typeId, 'language_id' => $lang, 'name' => 'Size']);
        $valueId = DB::table('variation_values')->insertGetId(['variation_type_id' => $typeId, 'image' => '', 'sort_order' => 0]);
        DB::table('variation_value_descriptions')->insert(['variation_value_id' => $valueId, 'language_id' => $lang, 'variation_type_id' => $typeId, 'name' => 'S']);
        $shirtSmallValueId = (int) DB::table('product_variation_values')->insertGetId([
            'product_variation_type_id' => 0, 'product_id' => $pid, 'variation_type_id' => $typeId, 'variation_value_id' => $valueId,
            'quantity' => 4, 'subtract_stock' => 1, 'price' => 0, 'price_prefix' => '+', 'points' => 0, 'points_prefix' => '+', 'weight' => 0, 'weight_prefix' => '+', 'sku' => 'OTHER-SKU',
        ]);
        MagentoListingLink::create(['store_id' => $store->id, 'product_id' => $pid, 'product_variation_value_id' => null, 'magento_product_id' => 601, 'magento_variation_id' => null, 'sku' => 'SHIRT']);
        MagentoListingLink::create(['store_id' => $store->id, 'product_id' => $pid, 'product_variation_value_id' => $shirtSmallValueId, 'magento_product_id' => 601, 'magento_variation_id' => 602, 'sku' => 'SHIRT-S']);

        $this->answerOrders([$this->magentoOrder(401, 'processing', [
            ['item_id' => 10, 'parent_item_id' => null, 'product_id' => 601, 'product_type' => 'configurable', 'sku' => 'SHIRT-S', 'name' => 'Shirt',
                'qty_ordered' => 2, 'qty_shipped' => 0, 'base_row_total' => 260, 'base_discount_amount' => 0,
                'product_option' => ['extension_attributes' => ['configurable_item_options' => [['option_id' => '140', 'option_value' => 7]]]]],
            ['item_id' => 11, 'parent_item_id' => 10, 'product_id' => 602, 'product_type' => 'simple', 'sku' => 'SHIRT-S', 'name' => 'Shirt Red / S',
                'qty_ordered' => 2, 'qty_shipped' => 0, 'base_row_total' => 0, 'base_discount_amount' => 0],
        ])]);

        $this->pull($store);

        $coreId = (int) $this->coreOrder($store, 401)->order_id;
        $this->assertSame(1, DB::table('order_products')->where('order_id', $coreId)->count());
        $this->assertSame(1, MagentoOrderProduct::query()->count());
        $line = MagentoOrderProduct::query()->firstOrFail();
        $this->assertSame([601, 602, 'Shirt Red / S'], [(int) $line->magento_product_id, (int) $line->magento_variation_id, $line->variation_label]);
        $this->assertSame([10, 'Shirt', 'SHIRT-S', 2], [(int) $line->magento_line_id, $line->name, $line->sku, (int) $line->quantity]);
        $this->assertEquals([260.0, 260.0, 130.0], [(float) $line->subtotal, (float) $line->total, (float) $line->price]);
        $this->assertSame(['configurable_item_options' => [['option_id' => '140', 'option_value' => 7]]], $line->meta['extension_attributes']);
        $this->assertSame($pid, (int) $line->product_id);
        $this->assertSame($shirtSmallValueId, (int) $line->product_variation_value_id);
        $this->assertEquals(260.0, (float) DB::table('order_products')->where('order_id', $coreId)->value('total'));
    }

    public function test_a_shipped_order_reads_its_tracking_number_from_the_shipments(): void
    {
        $store = $this->store();
        $this->seedProduct('Strap', 'STRAP-4');
        $this->answerOrders([$this->magentoOrder(401, 'complete', [$this->item(1, 'STRAP-4', 1, 80.0, ['qty_shipped' => 1])])]);
        $this->magentoAnswers['GET shipments'] = ['items' => [
            ['entity_id' => 1, 'order_id' => 401, 'tracks' => [['track_number' => 'JT1']]],
            ['entity_id' => 2, 'order_id' => 401, 'tracks' => [['track_number' => 'JT2']]],
        ], 'total_count' => 2];

        $this->pull($store);

        $filters = $this->magentoCalls('GET', 'shipments')[0]['query']['searchCriteria']['filter_groups'];
        $this->assertSame(['order_id', '401', 'eq'], [$filters[0]['filters'][0]['field'], (string) $filters[0]['filters'][0]['value'], $filters[0]['filters'][0]['condition_type']]);
        $this->assertSame([['field' => 'entity_id', 'direction' => 'ASC']], $this->magentoCalls('GET', 'shipments')[0]['query']['searchCriteria']['sortOrders'], 'the last track is the newest shipment\'s');
        $mirror = MagentoOrder::query()->where('magento_order_id', 401)->firstOrFail();
        $this->assertSame('JT2', $mirror->tracking_number);
        $core = $this->coreOrder($store, 401);
        $this->assertSame('JT2', $core->tracking_number);
        $this->assertNull($core->tracking_url);
    }

    public function test_a_refused_shipments_read_keeps_the_tracking_number_already_held(): void
    {
        $store = $this->store();
        $this->seedProduct('Strap', 'STRAP-4');
        $order = $this->magentoOrder(401, 'complete', [$this->item(1, 'STRAP-4', 1, 80.0, ['qty_shipped' => 1])]);
        $this->answerOrders([$order]);
        $this->magentoAnswers['GET shipments'] = ['items' => [['tracks' => [['track_number' => 'JT1']]]], 'total_count' => 1];
        $this->pull($store);

        $this->magentoAnswers['GET shipments'] = [401, ['message' => 'The consumer isn\'t authorized to access %resources.', 'parameters' => ['resources' => 'Magento_Sales::shipment']]];
        $this->pull($store);

        $this->assertSame('JT1', MagentoOrder::query()->where('magento_order_id', 401)->value('tracking_number'));
    }

    public function test_an_unshipped_order_asks_for_no_shipments(): void
    {
        $store = $this->store();
        $this->seedProduct('Strap', 'STRAP-4');
        $this->answerOrders([$this->magentoOrder(401, 'processing', [$this->item(1, 'STRAP-4', 1, 80.0)])]);

        $this->pull($store);

        $this->assertSame([], $this->magentoCalls('GET', 'shipments'));
        $this->assertSame(1, MagentoOrder::query()->count());
    }

    public function test_the_sale_lines_and_fee_buckets_read_the_base_figures(): void
    {
        $store = $this->store();
        $this->seedProduct('Strap', 'STRAP-7');
        $this->answerOrders([$this->magentoOrder(701, 'processing', [$this->item(1, 'STRAP-7', 2, 200.0, ['base_discount_amount' => 20])], [
            'base_discount_amount' => -20, 'discount_amount' => -999, 'coupon_code' => 'SAVE20',
            'base_shipping_amount' => 50, 'shipping_amount' => 999, 'base_tax_amount' => 0, 'base_grand_total' => 230, 'grand_total' => 9999,
        ])]);

        $this->pull($store);

        $mirror = MagentoOrder::query()->where('magento_order_id', 701)->firstOrFail();
        $raw = $mirror->raw;
        $this->assertEquals([230.0, 50.0, 20.0, 0.0], [(float) $mirror->total, (float) $mirror->shipping_total, (float) $mirror->discount_total, (float) $mirror->total_tax]);
        $line = MagentoOrderProduct::query()->firstOrFail();
        $this->assertEquals([200.0, 180.0, 90.0], [(float) $line->subtotal, (float) $line->total, (float) $line->price]);

        $this->assertSame(
            [['sub_total', 'Items Subtotal', 200.0], ['seller_voucher', 'Coupon(s): SAVE20', -20.0], ['shipping', 'Shipping', 50.0], ['total', 'Total', 230.0]],
            array_map(fn ($l) => [$l['code'], $l['title'], (float) $l['value']], MagentoSaleLines::lines($raw, 200, 50)),
        );
        $coreId = (int) $this->coreOrder($store, 701)->order_id;
        $buckets = (new MagentoExtension($this->app))->feeBucketsForOrder($coreId);
        $this->assertSame(20.0, $buckets['voucher']);
        $this->assertSame([0.0, 0.0, 0.0, 0.0], [$buckets['commission'], $buckets['payment'], $buckets['shipping'], $buckets['other']]);
        $totals = DB::table('order_totals')->where('order_id', $coreId)->pluck('value', 'code');
        $this->assertEquals([200.0, -20.0, 50.0, 230.0], [(float) $totals['sub_total'], (float) $totals['seller_voucher'], (float) $totals['shipping'], (float) $totals['total']]);
        $this->assertEquals(230.0, (float) $this->coreOrder($store, 701)->total);

        $this->assertSame('Coupon(s)', MagentoSaleLines::lines(['base_grand_total' => 10, 'base_discount_amount' => -5, 'items' => []], 15, 0)[1]['title']);
        $this->assertNull((new MagentoExtension($this->app))->feeBucketsForOrder(999999));
    }

    public function test_an_unknown_store_view_fails_the_run_in_words(): void
    {
        $store = $this->store();
        $this->magentoAnswers['GET store/storeViews'] = [];

        $log = MagentoOrderSync::for($store)->pull();

        $this->assertSame('failed', $log->status);
        $this->assertSame('Gear Depot has no store view called "default".', $log->error_message);
        $this->assertSame([], $this->magentoCalls('GET', 'orders'));
    }

    public function test_a_refused_orders_read_fails_the_run_in_magentos_words(): void
    {
        $store = $this->store();
        $this->magentoAnswers['GET orders'] = [401, ['message' => 'The consumer isn\'t authorized to access %resources.', 'parameters' => ['resources' => 'Magento_Sales::actions_view']]];

        $log = MagentoOrderSync::for($store)->pull();

        $this->assertSame('failed', $log->status);
        $this->assertStringContainsString('Magento_Sales::actions_view', (string) $log->error_message);
        $this->assertStringContainsString('System > Integrations', (string) $log->error_message);
    }

    public function test_pull_one_reads_the_order_by_its_entity_id(): void
    {
        $store = $this->store();
        $this->seedProduct('Strap', 'STRAP-8');
        $this->magentoAnswers['GET orders/801'] = $this->magentoOrder(801, 'processing', [$this->item(1, 'STRAP-8', 1, 10.0)]);
        $this->magentoAnswers['GET orders/802'] = $this->magentoOrder(999, 'processing', [$this->item(1, 'STRAP-8', 1, 10.0)]);

        $sync = MagentoOrderSync::for($store);
        $this->assertSame(801, (int) $sync->pullOne(801)?->magento_order_id);
        $this->assertNull($sync->pullOne(802));
        $this->assertSame(1, MagentoOrder::query()->count());
    }

    public function test_the_hub_and_the_fulfillment_hub_carry_the_store(): void
    {
        $store = $this->store();
        $tabs = app(\App\Channels\ChannelRegistry::class)->visibleOrderTabs($this->manager());
        $this->assertTrue(collect($tabs)->contains(fn ($t) => $t->id === 'magento:' . $store->id));
        $this->actingAs($this->manager())->get(route('channels.fulfillment', ['channel' => 'magento:' . $store->id]))->assertOk()->assertSee('Gear Depot');
    }

    public function test_deleting_a_mirror_row_leaves_the_sales_order(): void
    {
        $store = $this->store();
        $this->seedProduct('Strap', 'STRAP-5');
        $this->answerOrders([$this->magentoOrder(501, 'processing', [$this->item(1, 'STRAP-5', 1, 80.0)])]);
        $this->pull($store);
        $mirror = MagentoOrder::query()->where('magento_order_id', 501)->firstOrFail();

        $this->actingAs($this->manager())->delete(route('ext.magento.orders.destroy', ['store' => $store->id, 'order' => $mirror->id]))->assertRedirect();

        $this->assertNull(MagentoOrder::find($mirror->id));
        $this->assertSame(1, DB::table('orders')->where('channel', 'magento:' . $store->id)->where('channel_order_id', '501')->count());
    }
}

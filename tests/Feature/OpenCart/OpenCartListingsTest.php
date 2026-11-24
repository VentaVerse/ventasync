<?php

namespace Tests\Feature\OpenCart;

use App\Channels\Listings\AddToStore;
use App\Extensions\ExtensionManager;
use App\Models\Admin\Permission;
use App\Models\Admin\UserGroup;
use App\Models\DescriptionTemplate;
use App\Models\ScheduledJob;
use App\Models\User;
use Extensions\OpenCart\Models\OpenCartListing;
use Extensions\OpenCart\Models\OpenCartStore;
use Extensions\OpenCart\Services\OpenCart\OpenCartPushSteps;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class OpenCartListingsTest extends TestCase
{
    use RefreshDatabase;

    private OpenCartStore $store;

    private array $sent = [];

    private int $nextId = 900;

    private array $remote = [];

    private int $bulkStatus = 200;

    private array $remoteCategories = [];

    private array $ignored = [];

    protected function setUp(): void
    {
        parent::setUp();
        $manager = $this->app->make(ExtensionManager::class);
        $manager->install('opencart');
        $manager->enable('opencart');
        $this->app->register(\Extensions\OpenCart\OpenCartExtension::class);
        $this->app['router']->getRoutes()->refreshNameLookups();
        $this->artisan('permissions:sync-catalog');
        $this->store = OpenCartStore::query()->create(['store_name' => 'Gear Shop', 'enabled' => true, 'base_url' => 'https://oc.test', 'api_key' => 'k']);

        Http::preventStrayRequests();
        Http::fake(function (HttpRequest $request) {
            $route = (string) ($this->query($request->url())['route'] ?? '');
            $body = $request->data();
            $this->sent[] = ['route' => $route, 'body' => $body, 'query' => $this->query($request->url())];

            return match ($route) {
                'api/erp/ping' => Http::response(['success' => true]),
                'api/erp/product_bulk_update' => $this->bulkStatus !== 200
                    ? Http::response(['error' => 'Gateway timeout'], $this->bulkStatus)
                    : Http::response(['success' => true, 'data' => array_map(fn ($p) => ['product_id' => $p['product_id'], 'success' => true, 'ignored_category_ids' => $this->ignored], (array) ($body['products'] ?? []))]),
                'api/erp/products' => Http::response(['success' => true, 'data' => $this->remote, 'pagination' => ['total_pages' => 1]]),
                'api/erp/product_create' => Http::response(['success' => true, 'data' => ['product_id' => ++$this->nextId, 'ignored_category_ids' => $this->ignored]]),
                'api/erp/categories' => Http::response(['success' => true, 'data' => $this->remoteCategories, 'total' => count($this->remoteCategories)]),
                default => Http::response(['error' => 'unknown route'], 404),
            };
        });
    }

    private function query(string $url): array
    {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $out);

        return $out;
    }

    private function user(bool $manage = true): User
    {
        $group = UserGroup::create(['name' => 'OpenCart desk ' . uniqid()]);
        $keys = $manage ? ['view_opencart/listing', 'manage_opencart/listing', 'view_opencart/settings', 'view_opencart/product_group', 'manage_opencart/product_group', 'view_opencart/category', 'manage_opencart/category'] : ['view_opencart/listing'];
        $group->permissions()->attach(Permission::whereIn('key', $keys)->pluck('id')->all());

        return User::factory()->create(['user_group_id' => $group->id]);
    }

    private function product(string $name, float $price = 100): int
    {
        $id = (int) DB::table('products')->insertGetId([
            'sku' => strtoupper(str_replace(' ', '-', $name)), 'quantity' => 7, 'price' => $price, 'status' => 1, 'image' => '',
            'weight' => 0.5, 'length' => 10, 'width' => 10, 'height' => 5, 'brand_id' => 0, 'subtract_stock' => 1,
            'date_added' => now(), 'date_modified' => now(),
        ]);
        DB::table('product_descriptions')->insert([
            'product_id' => $id, 'language_id' => (int) config('catalog.default_language_id'), 'name' => $name,
            'description' => '<p>About ' . $name . '</p>', 'meta_title' => '', 'meta_description' => '', 'meta_keyword' => '', 'tag' => '',
        ]);

        return $id;
    }

    private function listing(int $pid, array $values = []): OpenCartListing
    {
        $listing = OpenCartListing::query()->create(['store_id' => $this->store->id, 'product_id' => $pid]);
        if ($values !== []) {
            $listing->forceFill($values)->save();
        }

        return $listing;
    }

    private function link(int $pid, int $ocId): void
    {
        DB::table('ch_opencart_listing_links')->insert([
            'store_id' => $this->store->id, 'product_id' => $pid, 'opencart_product_id' => $ocId, 'sku' => 'L' . $ocId,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function sentTo(string $route): array
    {
        return array_values(array_filter($this->sent, fn ($s) => $s['route'] === $route));
    }

    private function bulkRows(): array
    {
        $rows = [];
        foreach ($this->sentTo('api/erp/product_bulk_update') as $s) {
            foreach ((array) ($s['body']['products'] ?? []) as $row) {
                $rows[(int) $row['product_id']] = $row;
            }
        }

        return $rows;
    }

    private function index(array $query = []): string
    {
        return route('ext.opencart.listings.index', ['store' => $this->store->id] + $query);
    }

    public function test_products_page_lists_listings(): void
    {
        $listed = $this->product('Fuzz Face', 100);
        $waiting = $this->product('Tube Screamer', 100);
        $member = $this->product('Group Only Pedal');
        $stranger = $this->product('Nowhere Pedal');
        $this->listing($listed, ['markup_percent' => 20, 'markup_fixed' => 10]);
        $this->listing($waiting);
        $this->link($listed, 501);
        $group = (int) DB::table('ch_opencart_product_groups')->insertGetId(['store_id' => $this->store->id, 'name' => 'Drives', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ch_opencart_product_group_products')->insert(['opencart_product_group_id' => $group, 'product_id' => $member]);
        $user = $this->user();

        $page = $this->actingAs($user)->get($this->index())->assertOk();
        $page->assertSee('Fuzz Face')->assertSee('Tube Screamer')
            ->assertDontSee('Group Only Pedal')->assertDontSee('Nowhere Pedal');
        $page->assertSee('<th scope="col" class="cc-col-markup">Markup</th>', false);
        $page->assertSee('<span class="cc-markup">20% + ₱10</span>', false);
        $page->assertSee('<span class="x-num">501</span>', false);
        $page->assertSee('data-lsm', false)->assertSee('id="opencart-add-panel"', false)->assertSee('data-add-panel-open', false);
        $page->assertSee('Send to Gear Shop')->assertSee('>Edit listings</button>', false);
        $page->assertDontSee('Product group:');

        $viewer = $this->actingAs($this->user(false))->get($this->index())->assertOk();
        $viewer->assertSee('Fuzz Face')->assertDontSee('data-bulkbar', false)->assertDontSee('data-add-panel-open', false);

        $card = collect((new \Extensions\OpenCart\OpenCartExtension($this->app))->channelCards())->first();
        $menu = collect($card->stores[0]->menu);
        $this->assertSame('ext.opencart.listings.index', $menu->firstWhere('label', 'Products')?->routeName, 'the store menu opens Products');
        $this->assertNull($menu->firstWhere('routeName', 'ext.opencart.product-groups.index'), 'the store menu no longer opens Product groups');

        $edit = $this->actingAs($user)->get(route('ext.opencart.listings.edit', ['store' => $this->store->id, 'productId' => $listed]))->assertOk();
        $edit->assertSee('Save and push to Gear Shop')->assertSee('Description prefix')->assertSee('Description suffix')
            ->assertDontSee('Fill from template')->assertSee('Category on Gear Shop')->assertSee('name="opencart_category_id"', false);

        $this->actingAs($user)->get(route('ext.opencart.listings.edit', ['store' => $this->store->id, 'productId' => $stranger]))
            ->assertRedirect($this->index(['add' => 1]));
        $this->actingAs($user)->put(route('ext.opencart.listings.update', ['store' => $this->store->id, 'productId' => $stranger]), ['markup_percent' => 5])
            ->assertRedirect($this->index(['add' => 1]));
        $this->assertFalse(OpenCartListing::query()->where('product_id', $stranger)->exists(), 'no door but Add to store creates a listing');

        $this->actingAs($user)->put(route('ext.opencart.listings.update', ['store' => $this->store->id, 'productId' => $waiting]), ['markup_percent' => 15, 'name' => 'Screamer Own'])
            ->assertRedirect();
        $saved = OpenCartListing::query()->where('product_id', $waiting)->firstOrFail();
        $this->assertSame(15.0, $saved->markup_percent);
        $this->assertSame('Screamer Own', $saved->name);

        $this->actingAs($user)->post(route('ext.opencart.products.add_to_store', ['store' => $this->store->id]), ['product_ids' => [$stranger, $listed]])->assertRedirect();
        $this->assertTrue(OpenCartListing::query()->where('product_id', $stranger)->exists(), 'Add to store creates the listing');
        $this->assertSame(20.0, (float) OpenCartListing::query()->where('product_id', $listed)->value('markup_percent'), 'an existing listing is left as it is');

        $found = $this->actingAs($user)->getJson(route('ext.opencart.products.catalog_search', ['store' => $this->store->id, 'all' => 1]))->assertOk();
        $this->assertSame(['id', 'name', 'sku', 'quantity', 'price', 'thumb', 'on_store'], array_keys($found->json('items.0')));
    }

    public function test_push_reads_the_listing_markup(): void
    {
        $linked = $this->product('Big Muff', 100);
        $fresh = $this->product('Small Clone', 200);
        $off = $this->product('Off Store Pedal', 50);
        $prefix = (int) DescriptionTemplate::query()->create(['channel' => 'opencart', 'store_id' => (int) $this->store->id, 'name' => 'Warranty', 'body' => 'One year warranty.'])->id;
        $this->listing($linked, ['markup_percent' => 20, 'markup_fixed' => 10, 'name' => 'Muff Own Title', 'description_prefix_id' => $prefix]);
        $this->listing($fresh, ['markup_fixed' => 5]);
        $this->link($linked, 501);
        DB::table('product_specials')->insert(['product_id' => $fresh, 'customer_group_id' => 1, 'priority' => 1, 'price' => 150, 'date_start' => '2026-01-01', 'date_end' => '2027-01-01']);

        $this->actingAs($this->user())->from($this->index())
            ->post(route('ext.opencart.listings.bulk_push', ['store' => $this->store->id]), ['product_ids' => [$linked, $fresh, $off]])
            ->assertRedirect($this->index());

        $row = $this->bulkRows()[501] ?? null;
        $this->assertNotNull($row, 'the linked product is updated in place');
        $this->assertEqualsWithDelta(130.0, (float) $row['price'], 0.001, 'the price goes up through the listing rule');
        $this->assertSame('Muff Own Title', $row['name'], 'the listing title is sent');
        $this->assertStringStartsWith('One year warranty.', (string) $row['description'], 'the description prefix is sent');

        $created = $this->sentTo('api/erp/product_create');
        $this->assertCount(1, $created, 'only the listing without a link is created');
        $this->assertEqualsWithDelta(205.0, (float) $created[0]['body']['price'], 0.001);
        $this->assertSame('SMALL-CLONE', $created[0]['body']['sku']);
        $this->assertArrayNotHasKey('specials', $created[0]['body'], 'a Master Catalog special never goes over the listing price');
        $this->assertTrue(DB::table('ch_opencart_listing_links')->where('store_id', $this->store->id)->where('product_id', $fresh)->exists(), 'the create links the listing');

        foreach ($this->sent as $s) {
            $this->assertStringNotContainsString('OFF-STORE-PEDAL', json_encode($s['body']), 'a product not on the store is never sent');
        }
        $this->assertFalse(OpenCartListing::query()->where('product_id', $off)->exists(), 'a push never creates a listing');
        $this->assertStringContainsString(rtrim(AddToStore::NOT_ON_STORE, '.'), (string) (session('warning') ?? session('error') ?? session('status')));

        $pushed = OpenCartListing::query()->where('product_id', $linked)->firstOrFail();
        $this->assertNotNull($pushed->last_pushed_at);
        $this->assertSame('listing', $pushed->last_push_source);
        $this->assertNull($pushed->last_push_error);

        $this->sent = [];
        $this->artisan('opencart:push', ['--store' => $this->store->id, '--all' => true])->assertExitCode(0);
        $everything = json_encode(array_column($this->sent, 'body'));
        $this->assertStringContainsString('Muff Own Title', $everything);
        $this->assertStringNotContainsString('OFF-STORE-PEDAL', $everything, 'the push command sends only the store\'s listings');
        $this->assertSame(0, count($this->sentTo('api/erp/product_create')), 'every listing is linked now, so nothing is created twice');

        $this->sent = [];
        $this->actingAs($this->user())->from($this->index())
            ->post(route('ext.opencart.listings.push', ['store' => $this->store->id, 'productId' => $off]))
            ->assertRedirect($this->index(['add' => 1]));
        $this->assertSame([], $this->sent);
    }

    public function test_price_and_qty_crons_read_listings(): void
    {
        $listed = $this->product('Phaser', 100);
        $linkOnly = $this->product('Link Only Flanger', 100);
        $unlinked = $this->product('Unlinked Chorus', 100);
        $this->listing($listed, ['markup_percent' => 10]);
        $this->listing($unlinked, ['markup_percent' => 10]);
        $this->link($listed, 601);
        $this->link($linkOnly, 602);
        DB::table('product_variation_values')->insert([
            'product_variation_type_id' => 0, 'product_id' => $listed, 'variation_type_id' => 0, 'variation_value_id' => 0,
            'quantity' => 3, 'subtract_stock' => 1, 'price' => 0, 'price_prefix' => '+', 'absolute_price' => 200,
            'points' => 0, 'points_prefix' => '+', 'weight' => 0, 'weight_prefix' => '+', 'sku' => 'PHASER-BIG',
        ]);

        $this->artisan('opencart:push-price', ['--store' => $this->store->id])->assertExitCode(0);
        $rows = $this->bulkRows();
        $this->assertSame([601], array_keys($rows), 'the price cron reads the listings that are linked');
        $this->assertEqualsWithDelta(110.0, (float) $rows[601]['price'], 0.001, 'the price goes up through the listing rule');
        $variation = $rows[601]['option_values'][0] ?? null;
        $this->assertNotNull($variation);
        $this->assertSame('PHASER-BIG', $variation['sku']);
        $this->assertSame('+', $variation['price_prefix']);
        $this->assertEqualsWithDelta(110.0, (float) $variation['price'], 0.001, 'a variation is the rule on its own price, less the pushed base');

        $this->sent = [];
        $this->artisan('opencart:push-qty', ['--store' => $this->store->id])->assertExitCode(0);
        $rows = $this->bulkRows();
        $this->assertSame([601], array_keys($rows), 'the stock cron reads the listings that are linked');
        $this->assertSame(7, (int) $rows[601]['quantity']);

        $job = (new ScheduledJob())->forceFill(['command' => 'opencart:push-price', 'options' => ['store' => $this->store->id]]);
        $this->assertSame([$this->store->id . ':' . $listed], OpenCartPushSteps::units($job), 'Run now walks the linked listings only');

        $this->sent = [];
        $step = OpenCartPushSteps::step('price', [$this->store->id . ':' . $listed, $this->store->id . ':' . $linkOnly]);
        $this->assertSame(1, $step['ok']);
        $this->assertSame([601], array_keys($this->bulkRows()), 'a step for a product with no listing sends nothing for it');
    }

    public function test_remove_then_add_then_send_restores_the_link_and_never_creates(): void
    {
        $pid = $this->product('Phase 90', 100);
        $this->listing($pid, ['markup_percent' => 10]);
        $this->link($pid, 811);
        $user = $this->user();

        $this->actingAs($user)->from($this->index())
            ->post(route('ext.opencart.products.remove_from_store', ['store' => $this->store->id, 'productId' => $pid]))->assertRedirect();
        $this->assertFalse(OpenCartListing::query()->where('product_id', $pid)->exists());
        $this->assertNotNull(DB::table('ch_opencart_listing_links')->where('opencart_product_id', 811)->value('unlinked_at'), 'the link is kept, marked unlinked');
        $this->assertSame([], OpenCartPushSteps::units((new ScheduledJob())->forceFill(['command' => 'opencart:push-qty', 'options' => ['store' => $this->store->id]])));
        $this->artisan('opencart:push-qty', ['--store' => $this->store->id])->assertExitCode(0);
        $this->assertSame([], $this->bulkRows(), 'an unlinked product gets no stock push');
        $this->actingAs($user)->get($this->index())->assertOk()->assertDontSee('Phase 90');

        $this->actingAs($user)->post(route('ext.opencart.products.add_to_store', ['store' => $this->store->id]), ['product_ids' => [$pid]])->assertRedirect();
        $this->sent = [];
        $this->actingAs($user)->from($this->index())
            ->post(route('ext.opencart.listings.bulk_push', ['store' => $this->store->id]), ['product_ids' => [$pid]])->assertRedirect();

        $this->assertSame([], $this->sentTo('api/erp/product_create'), 'Send after a remove updates the product already there');
        $this->assertArrayHasKey(811, $this->bulkRows());
        $this->assertNull(DB::table('ch_opencart_listing_links')->where('opencart_product_id', 811)->value('unlinked_at'), 'the link is live again');
        $this->assertSame(1, DB::table('ch_opencart_listing_links')->where('store_id', $this->store->id)->where('product_id', $pid)->count());
    }

    public function test_a_failed_update_keeps_the_link_and_creates_nothing(): void
    {
        $pid = $this->product('Small Stone', 100);
        $this->listing($pid);
        $this->link($pid, 821);
        $this->bulkStatus = 504;

        $this->actingAs($this->user())->from($this->index())
            ->post(route('ext.opencart.listings.bulk_push', ['store' => $this->store->id]), ['product_ids' => [$pid]])->assertRedirect();

        $this->assertSame([], $this->sentTo('api/erp/product_create'), 'a timeout never recreates the product');
        $this->assertTrue(DB::table('ch_opencart_listing_links')->where('opencart_product_id', 821)->whereNull('unlinked_at')->exists(), 'the link stays');
        $this->assertNotNull(OpenCartListing::query()->where('product_id', $pid)->value('last_push_error'), 'the failure is on the listing');
    }

    public function test_the_push_and_the_price_cron_send_the_same_money(): void
    {
        $langId = (int) config('catalog.default_language_id');
        $typeId = (int) DB::table('variation_types')->insertGetId(['type' => 'select', 'sort_order' => 0]);
        DB::table('variation_type_descriptions')->insert(['variation_type_id' => $typeId, 'language_id' => $langId, 'name' => 'Size']);
        $values = [];
        foreach (['Big', 'Small'] as $label) {
            $values[$label] = (int) DB::table('variation_values')->insertGetId(['variation_type_id' => $typeId, 'image' => '', 'sort_order' => 0]);
            DB::table('variation_value_descriptions')->insert(['variation_value_id' => $values[$label], 'language_id' => $langId, 'variation_type_id' => $typeId, 'name' => $label]);
        }
        $pid = $this->product('Memory Man', 100);
        $povType = (int) DB::table('product_variation_types')->insertGetId(['product_id' => $pid, 'variation_type_id' => $typeId, 'value' => '', 'required' => 1]);
        $pov = fn (string $label, string $sku, array $price) => DB::table('product_variation_values')->insert($price + [
            'product_variation_type_id' => $povType, 'product_id' => $pid, 'variation_type_id' => $typeId, 'variation_value_id' => $values[$label],
            'quantity' => 2, 'subtract_stock' => 1, 'points' => 0, 'points_prefix' => '+', 'weight' => 0, 'weight_prefix' => '+', 'sku' => $sku,
        ]);
        $pov('Big', 'MM-BIG', ['price' => 0, 'price_prefix' => '+', 'absolute_price' => 150]);
        $pov('Small', 'MM-SMALL', ['price' => 20, 'price_prefix' => '-', 'absolute_price' => null]);
        $this->listing($pid, ['markup_percent' => 10, 'markup_fixed' => 5, 'price' => 999]);
        $this->link($pid, 831);
        $other = OpenCartStore::query()->create(['store_name' => 'Other Shop', 'enabled' => true, 'base_url' => 'https://oc-other.test', 'api_key' => 'k2']);
        OpenCartListing::query()->create(['store_id' => $other->id, 'product_id' => $pid, 'markup_percent' => 50]);
        DB::table('ch_opencart_listing_links')->insert(['store_id' => $other->id, 'product_id' => $pid, 'opencart_product_id' => 931, 'sku' => 'O1', 'created_at' => now(), 'updated_at' => now()]);
        $otherBefore = DB::table('ch_opencart_listings')->where('store_id', $other->id)->first();

        $this->actingAs($this->user())->from($this->index())
            ->post(route('ext.opencart.listings.push', ['store' => $this->store->id, 'productId' => $pid]))->assertRedirect();
        $pushed = $this->bulkRows()[831];
        $base = 100 * 1.1 + 5;
        $this->assertEqualsWithDelta($base, (float) $pushed['price'], 0.001, 'with variations the listing price is ignored and the catalog price goes through the rule');
        $deltas = [];
        foreach ($pushed['options'][0]['values'] as $v) {
            $deltas[$v['sku']] = [round((float) $v['price'], 2), $v['price_prefix']];
        }
        $this->assertSame(['MM-BIG' => [round(150 * 1.1 + 5 - $base, 2), '+'], 'MM-SMALL' => [round($base - (80 * 1.1 + 5), 2), '-']], $deltas);

        $this->sent = [];
        $this->artisan('opencart:push-price', ['--store' => $this->store->id])->assertExitCode(0);
        $cron = $this->bulkRows();
        $this->assertSame([831], array_keys($cron), 'the other store is not touched');
        $this->assertEqualsWithDelta((float) $pushed['price'], (float) $cron[831]['price'], 0.001, 'the cron sends the same product price');
        $cronDeltas = [];
        foreach ($cron[831]['option_values'] as $v) {
            $cronDeltas[$v['sku']] = [round((float) $v['price'], 2), $v['price_prefix']];
        }
        $this->assertSame($deltas, $cronDeltas, 'the cron sends the same variation deltas');

        DB::table('ch_listing_variation_prices')->insert(['channel' => 'opencart', 'store_id' => $this->store->id, 'product_id' => $pid, 'sku' => \App\Channels\Listings\ListingVariations::key('MM-BIG'), 'price' => 200]);
        $this->sent = [];
        $this->actingAs($this->user())->from($this->index())
            ->post(route('ext.opencart.listings.push', ['store' => $this->store->id, 'productId' => $pid]))->assertRedirect();
        $own = collect($this->bulkRows()[831]['options'][0]['values'])->firstWhere('sku', 'MM-BIG');
        $this->sent = [];
        $this->artisan('opencart:push-price', ['--store' => $this->store->id])->assertExitCode(0);
        $ownCron = collect($this->bulkRows()[831]['option_values'])->firstWhere('sku', 'MM-BIG');
        $this->assertEqualsWithDelta(200 * 1.1 + 5 - $base, (float) $own['price'], 0.001, 'the listing\'s own variation price wins on the push');
        $this->assertEqualsWithDelta((float) $own['price'], (float) $ownCron['price'], 0.001, 'and on the cron');

        $plain = $this->product('Plain Delay', 100);
        $this->listing($plain, ['markup_percent' => 10, 'price' => 80]);
        $this->link($plain, 841);
        $this->sent = [];
        $this->actingAs($this->user())->from($this->index())
            ->post(route('ext.opencart.listings.push', ['store' => $this->store->id, 'productId' => $plain]))->assertRedirect();
        $this->assertEqualsWithDelta(88.0, (float) $this->bulkRows()[841]['price'], 0.001, 'without variations the listing\'s own price wins');
        $this->sent = [];
        $this->artisan('opencart:push-price', ['--store' => $this->store->id])->assertExitCode(0);
        $this->assertEqualsWithDelta(88.0, (float) $this->bulkRows()[841]['price'], 0.001);

        $this->assertEquals($otherBefore, DB::table('ch_opencart_listings')->where('store_id', $other->id)->first(), 'the other store\'s listing is untouched');
        foreach ($this->sent as $s) {
            $this->assertNotContains(931, array_column((array) ($s['body']['products'] ?? []), 'product_id'));
        }
    }

    public function test_selection_bar_push_replaces_group_push(): void
    {
        $this->assertNull(Route::getRoutes()->getByName('ext.opencart.product-groups.push'), 'the group push is gone');
        $this->assertNull(Route::getRoutes()->getByName('ext.opencart.products.push'), 'the old one-product push is gone');
        foreach (['ext.opencart.listings.bulk_push', 'ext.opencart.listings.push', 'ext.opencart.listings.bulk_push_stock', 'ext.opencart.listings.bulk_push_prices'] as $name) {
            $this->assertNotNull(Route::getRoutes()->getByName($name), $name);
        }

        $pid = $this->product('Wah');
        $this->listing($pid);
        $this->link($pid, 701);
        $group = (int) DB::table('ch_opencart_product_groups')->insertGetId(['store_id' => $this->store->id, 'name' => 'Filters', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ch_opencart_product_group_products')->insert(['opencart_product_group_id' => $group, 'product_id' => $pid]);
        $user = $this->user();

        $this->actingAs($user)->get('/channels/opencart/' . $this->store->id . '/product-groups/' . $group . '/products')->assertNotFound();

        $page = $this->actingAs($user)->get($this->index())->assertOk()->getContent();
        $bar = substr($page, (int) strpos($page, 'data-bulkbar'));
        $this->assertStringContainsString('action="' . e(route('ext.opencart.listings.bulk_push', ['store' => $this->store->id])) . '"', $bar);
        $this->assertStringContainsString('action="' . e(route('ext.opencart.listings.bulk_edit', ['store' => $this->store->id])) . '"', $bar);

        $controller = new \Extensions\OpenCart\Controllers\OpenCartListingBulkEditController();
        $method = new \ReflectionMethod($controller, 'sendAction');
        [$class, $action] = $method->invoke($controller, $pid);
        $this->assertSame([\Extensions\OpenCart\Controllers\OpenCartListingController::class, 'bulkPush'], [$class, $action], 'Edit listings sends through the Products page push');

        $this->actingAs($user)->from($this->index())
            ->post(route('ext.opencart.listings.bulk_push_stock', ['store' => $this->store->id]), ['product_ids' => [$pid]])
            ->assertRedirect($this->index());
        $this->assertArrayHasKey(701, $this->bulkRows(), 'Sync stock sends from the selection bar');
    }

    public function test_parity_shape(): void
    {
        $read = fn (string $path) => (string) file_get_contents(base_path($path));
        $view = $read('extensions/opencart/views/listings/index.blade.php');
        $controller = $read('extensions/opencart/Controllers/OpenCartListingController.php');
        $edit = $read('extensions/opencart/views/listings/edit.blade.php');

        foreach (["@include('partials.listing-status-menu'", "@include('partials.listing-markup-cell'", '<x-channel.add-panel', "'edit' => ['action' => route('ext.opencart.listings.bulk_edit'", "@include('partials.channel-bulk-bar'"] as $piece) {
            $this->assertStringContainsString($piece, $view, "the Products page lost {$piece}");
        }
        $this->assertStringNotContainsString('listing-stand-segment', $view);
        foreach (['ProductsFilters::from(', '$filters->counts($source', 'StatusMenu::build(', 'AddToStore::add(', 'AddToStore::panel(', 'AddToStore::openFor('] as $piece) {
            $this->assertStringContainsString($piece, $controller, "the controller lost {$piece}");
        }
        $this->assertStringNotContainsString('OneGroupRule', $controller);
        $this->assertStringContainsString('Save and push to', $edit);
        $this->assertStringNotContainsString('partials.listing-template-fill', $edit);
        $this->assertStringContainsString("'name' => 'opencart_category_id'", $edit, 'the listing page picks the store category');
        $this->assertStringContainsString("'list' => 'categories'", $edit, 'the category picker has a Refresh');

        $parity = $read('tests/Feature/ChannelParityTest.php');
        $this->assertStringContainsString("'opencart' => ['extensions/opencart/views/listings/index.blade.php', 'extensions/opencart/Controllers/OpenCartListingController.php']", $parity, 'ChannelParityTest holds OpenCart in its Products page maps');

        $contract = $read('extensions/CHANNEL-CONTRACT.md');
        foreach (explode("\n", $contract) as $row) {
            $cells = array_map('trim', explode('|', $row));
            if (count($cells) === 12 && $cells[1] !== 'Piece') {
                $this->assertStringNotContainsString('#106', $cells[6], 'OpenCart closes gap #106: ' . $cells[1]);
            }
        }
        $this->assertStringContainsString('closes #106', $contract);
        $this->assertMatchesRegularExpression('/\| Listings workbench \+ Add products slide-over \| Y \| Y \| Y \| Y \| Y \|/', $contract);
    }

    private function category(int $ocId, string $name, int $parent = 0, ?int $storeId = null): void
    {
        DB::table('ch_opencart_categories')->insert([
            'store_id' => $storeId ?? $this->store->id, 'opencart_category_id' => $ocId, 'name' => $name, 'parent_id' => $parent,
            'enabled' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_refresh_keeps_only_this_stores_active_categories(): void
    {
        $other = OpenCartStore::query()->create(['store_name' => 'Other Shop', 'enabled' => true, 'base_url' => 'https://two.oc.test', 'api_key' => 'k2']);
        $this->category(5, 'Old on this store');
        $this->category(5, 'Kept on the other store', 0, (int) $other->id);
        $this->remoteCategories = [
            ['category_id' => 1, 'parent_id' => 0, 'name' => 'Pedals &amp; Effects', 'status' => '1'],
            ['category_id' => 2, 'parent_id' => 1, 'name' => 'Fuzz', 'status' => '1'],
            ['category_id' => 3, 'parent_id' => 0, 'name' => 'Hidden', 'status' => '0'],
            ['category_id' => 4, 'parent_id' => 3, 'name' => 'Under hidden', 'status' => '1'],
        ];

        $this->actingAs($this->user())->post(route('ext.opencart.categories.fetch', ['store' => $this->store->id]))
            ->assertRedirect(route('ext.opencart.categories.index', ['store' => $this->store->id]))
            ->assertSessionHas('status', '3 categories fetched.');

        $asked = $this->sentTo('api/erp/categories');
        $this->assertCount(1, $asked);
        $this->assertSame('1', (string) ($asked[0]['query']['active_only'] ?? ''), 'the refresh asks for active categories only');
        $rows = DB::table('ch_opencart_categories')->where('store_id', $this->store->id)->orderBy('opencart_category_id')->get();
        $this->assertSame([1, 2, 4], $rows->pluck('opencart_category_id')->map(fn ($v) => (int) $v)->all(), 'a disabled category is not kept');
        $this->assertSame('Pedals & Effects', $rows[0]->name, 'OpenCart names are decoded');
        $this->assertSame([0, 1, 0], $rows->pluck('parent_id')->map(fn ($v) => (int) $v)->all(), 'a category under a disabled one sits at the top');
        $this->assertSame('Kept on the other store', DB::table('ch_opencart_categories')->where('store_id', $other->id)->value('name'), 'another store keeps its own list');
        $this->assertNotNull($this->store->fresh()->last_category_sync_at);

        $this->actingAs($this->user())->get(route('ext.opencart.categories.index', ['store' => $this->store->id]))->assertOk()->assertSee('Fuzz');
        $this->actingAs($this->user())->postJson(route('ext.opencart.listings.refresh_list', ['store' => $this->store->id, 'list' => 'categories']))
            ->assertOk()->assertJson(['ok' => true, 'count' => 3]);
        $this->actingAs($this->user(false))->postJson(route('ext.opencart.listings.refresh_list', ['store' => $this->store->id, 'list' => 'categories']))
            ->assertForbidden();

        $this->actingAs($this->user())->getJson(route('ext.opencart.listings.category_search', ['store' => $this->store->id, 'q' => 'Fuzz']))
            ->assertOk()->assertJsonPath('items.0.id', 2)->assertJsonPath('items.0.path', 'Pedals & Effects / Fuzz');
    }

    public function test_the_listing_picks_a_store_category_and_the_push_sends_exactly_that_id(): void
    {
        $other = OpenCartStore::query()->create(['store_name' => 'Other Shop', 'enabled' => true, 'base_url' => 'https://two.oc.test', 'api_key' => 'k2']);
        $this->category(12, 'Fuzz');
        $this->category(77, 'Not here', 0, (int) $other->id);
        $linked = $this->product('Tone Bender', 100);
        $fresh = $this->product('Fuzz Factory', 100);
        $this->listing($linked);
        $this->listing($fresh);
        $this->link($linked, 601);
        $user = $this->user();
        $update = fn (int $pid) => route('ext.opencart.listings.update', ['store' => $this->store->id, 'productId' => $pid]);

        $this->actingAs($user)->from($this->index())->put($update($linked), ['opencart_category_id' => 77])
            ->assertSessionHasErrors('opencart_category_id');
        $this->assertNull(OpenCartListing::query()->where('product_id', $linked)->value('opencart_category_id'), 'another store\'s category is refused');

        foreach ([$linked, $fresh] as $pid) {
            $this->actingAs($user)->put($update($pid), ['opencart_category_id' => 12])->assertRedirect()->assertSessionHasNoErrors();
            $this->assertSame(12, (int) OpenCartListing::query()->where('product_id', $pid)->value('opencart_category_id'));
        }
        $this->actingAs($user)->put($update($linked), ['markup_percent' => 5])->assertRedirect();
        $this->assertSame(12, (int) OpenCartListing::query()->where('product_id', $linked)->value('opencart_category_id'), 'a save without the field keeps the category');

        $this->actingAs($user)->from($this->index())
            ->post(route('ext.opencart.listings.bulk_push', ['store' => $this->store->id]), ['product_ids' => [$linked, $fresh]])->assertRedirect();
        $this->assertSame([12], $this->bulkRows()[601]['category_ids'] ?? null, 'the update sends the picked id');
        $created = $this->sentTo('api/erp/product_create');
        $this->assertCount(1, $created);
        $this->assertSame([12], $created[0]['body']['category_ids'] ?? null, 'the create sends the picked id');
        $this->assertArrayNotHasKey('category_names', $created[0]['body']);

        $this->ignored = [12];
        $this->actingAs($user)->from($this->index())
            ->post(route('ext.opencart.listings.push', ['store' => $this->store->id, 'productId' => $linked]))
            ->assertRedirect()->assertSessionHas('warning', 'Updated on Gear Shop. Category 12 is no longer on this OpenCart store. Refresh categories.');

        $this->actingAs($user)->put($update($linked), ['opencart_category_id' => ''])->assertRedirect();
        $this->assertNull(OpenCartListing::query()->where('product_id', $linked)->value('opencart_category_id'), 'a blank pick clears it');
    }

    public function test_a_refresh_that_drops_a_category_clears_it_on_the_listings(): void
    {
        $other = OpenCartStore::query()->create(['store_name' => 'Other Shop', 'enabled' => true, 'base_url' => 'https://two.oc.test', 'api_key' => 'k2']);
        $this->category(12, 'Fuzz');
        $this->category(13, 'Delay');
        $this->category(12, 'Fuzz there', 0, (int) $other->id);
        $gone = $this->product('Tone Bender', 100);
        $kept = $this->product('Memory Boy', 100);
        $this->listing($gone, ['opencart_category_id' => 12]);
        $this->listing($kept, ['opencart_category_id' => 13]);
        $elsewhere = OpenCartListing::query()->create(['store_id' => $other->id, 'product_id' => $gone]);
        $elsewhere->forceFill(['opencart_category_id' => 12])->save();
        $this->link($gone, 631);
        $this->remoteCategories = [['category_id' => 12, 'parent_id' => 0, 'name' => 'Fuzz', 'status' => '0'], ['category_id' => 13, 'parent_id' => 0, 'name' => 'Delay', 'status' => '1']];
        $user = $this->user();

        $this->actingAs($user)->post(route('ext.opencart.categories.fetch', ['store' => $this->store->id]))->assertSessionHas('status', '1 category fetched.');

        $this->assertNull(OpenCartListing::query()->where('store_id', $this->store->id)->where('product_id', $gone)->value('opencart_category_id'), 'a dropped category is cleared on the listing');
        $this->assertSame(13, (int) OpenCartListing::query()->where('store_id', $this->store->id)->where('product_id', $kept)->value('opencart_category_id'), 'a category still on the store stays');
        $this->assertSame(12, (int) $elsewhere->fresh()->opencart_category_id, 'another store keeps its pick');

        $this->actingAs($user)->get(route('ext.opencart.listings.edit', ['store' => $this->store->id, 'productId' => $gone]))->assertOk()
            ->assertDontSee('data-chosen="12"', false);
        $this->actingAs($user)->from($this->index())->put(route('ext.opencart.listings.update', ['store' => $this->store->id, 'productId' => $gone]), ['markup_percent' => 5, 'opencart_category_id' => ''])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(5.0, (float) OpenCartListing::query()->where('store_id', $this->store->id)->where('product_id', $gone)->value('markup_percent'));

        $this->actingAs($user)->from($this->index())
            ->post(route('ext.opencart.listings.bulk_push', ['store' => $this->store->id]), ['product_ids' => [$gone]])->assertRedirect();
        $this->assertArrayNotHasKey('category_ids', $this->bulkRows()[631], 'the next push sends no category');
    }

    public function test_a_blank_category_sends_no_category_key(): void
    {
        $linked = $this->product('Klon', 100);
        $fresh = $this->product('Centaur', 100);
        $this->listing($linked);
        $this->listing($fresh, ['opencart_category_id' => 0]);
        $this->link($linked, 611);

        $this->actingAs($this->user())->from($this->index())
            ->post(route('ext.opencart.listings.bulk_push', ['store' => $this->store->id]), ['product_ids' => [$linked, $fresh]])->assertRedirect();

        $this->assertArrayNotHasKey('category_ids', $this->bulkRows()[611]);
        $created = $this->sentTo('api/erp/product_create');
        $this->assertCount(1, $created);
        $this->assertArrayNotHasKey('category_ids', $created[0]['body']);
        $this->assertArrayNotHasKey('category_names', $created[0]['body']);
        $this->assertArrayNotHasKey('manufacturer_name', $created[0]['body'], 'a product with no brand sends no brand');
    }

    public function test_a_push_never_writes_the_master_catalog_categories_or_brands(): void
    {
        $langId = (int) config('catalog.default_language_id');
        $brand = (int) DB::table('brands')->insertGetId(['name' => 'Electro-Harmonix', 'sort_order' => 0]);
        $catalogCategory = (int) DB::table('categories')->insertGetId(['parent_id' => 0, 'status' => 1, 'date_added' => now(), 'date_modified' => now()]);
        DB::table('category_descriptions')->insert(['category_id' => $catalogCategory, 'language_id' => $langId, 'name' => 'Effects', 'description' => '', 'meta_title' => '', 'meta_description' => '', 'meta_keyword' => '', 'seo_keyword' => '', 'seo_h1' => '', 'seo_h2' => '', 'seo_h3' => '']);
        $linked = $this->product('Memory Man', 100);
        $fresh = $this->product('Holy Grail', 100);
        foreach ([$linked, $fresh] as $pid) {
            DB::table('products')->where('product_id', $pid)->update(['brand_id' => $brand]);
            DB::table('product_categories')->insert(['product_id' => $pid, 'category_id' => $catalogCategory]);
            $this->listing($pid);
        }
        $this->link($linked, 621);
        $count = fn () => array_map(fn ($t) => DB::table($t)->count(), ['categories', 'category_descriptions', 'product_categories', 'brands']);
        $before = $count();

        $this->actingAs($this->user())->from($this->index())
            ->post(route('ext.opencart.listings.bulk_push', ['store' => $this->store->id]), ['product_ids' => [$linked, $fresh]])->assertRedirect();

        $this->assertSame($before, $count(), 'a push leaves the Master Catalog categories and brands as they were');
        $this->assertSame('Electro-Harmonix', $this->bulkRows()[621]['manufacturer_name'] ?? null, 'the update sends the brand by name');
        $created = $this->sentTo('api/erp/product_create');
        $this->assertSame('Electro-Harmonix', $created[0]['body']['manufacturer_name'] ?? null, 'the create sends the brand by name');
        $this->assertArrayNotHasKey('category_names', $created[0]['body'], 'the Master Catalog category is never sent');
        $this->assertArrayNotHasKey('category_ids', $created[0]['body']);
    }

    public function test_the_retired_pulls_are_gone(): void
    {
        $this->assertArrayNotHasKey('opencart:pull-qty', \Illuminate\Support\Facades\Artisan::all());
        foreach (['products', 'categories', 'brands', 'variations', 'all'] as $entity) {
            $this->artisan('opencart:sync', ['entity' => $entity, '--store' => $this->store->id])->assertExitCode(1);
        }
        $this->assertSame([], $this->sent, 'a refused entity never calls the store');

        $group = UserGroup::create(['name' => 'OpenCart settings ' . uniqid()]);
        $group->permissions()->attach(Permission::whereIn('key', ['view_opencart/settings', 'manage_opencart/settings'])->pluck('id')->all());
        $admin = User::factory()->create(['user_group_id' => $group->id]);
        $this->actingAs($admin)->postJson(route('ext.opencart.sync'), ['store_id' => $this->store->id, 'entity' => 'products'])
            ->assertJson(['error' => 'Invalid sync entity.']);
        $this->assertSame([], $this->sent);

        foreach (['opencart:pull-qty', 'opencart:pull-qty --store=1', 'opencart:sync products', 'opencart:sync all --full', 'opencart:sync orders', 'opencart:push-qty'] as $command) {
            DB::table('scheduled_jobs')->insert(['command' => $command, 'display_name' => $command, 'extension' => 'opencart', 'store_id' => $this->store->id, 'created_at' => now(), 'updated_at' => now()]);
        }
        (require base_path('extensions/opencart/migrations/2026_11_25_000005_opencart_retired_scheduled_jobs.php'))->up();
        $left = DB::table('scheduled_jobs')->where('extension', 'opencart')->where('store_id', $this->store->id)->pluck('command')->all();
        $this->assertNotContains('opencart:pull-qty', $left);
        $this->assertNotContains('opencart:pull-qty --store=1', $left);
        $this->assertNotContains('opencart:sync products', $left);
        $this->assertNotContains('opencart:sync all --full', $left);
        $this->assertContains('opencart:sync orders', $left);
        $this->assertContains('opencart:push-qty', $left);
    }
}

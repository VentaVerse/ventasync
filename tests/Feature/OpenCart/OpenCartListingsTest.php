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
            $this->sent[] = ['route' => $route, 'body' => $body];

            return match ($route) {
                'api/erp/ping' => Http::response(['success' => true]),
                'api/erp/product_bulk_update' => Http::response(['success' => true, 'data' => array_map(fn ($p) => ['product_id' => $p['product_id'], 'success' => true], (array) ($body['products'] ?? []))]),
                'api/erp/product_create' => Http::response(['success' => true, 'data' => ['product_id' => ++$this->nextId]]),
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
        $keys = $manage ? ['view_opencart/listing', 'manage_opencart/listing', 'view_opencart/settings', 'view_opencart/product_group', 'manage_opencart/product_group'] : ['view_opencart/listing'];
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
            ->assertDontSee('Fill from template')->assertDontSee('name="opencart_category_id"', false);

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

        $groupPage = $this->actingAs($user)->get(route('ext.opencart.product-groups.products', ['store' => $this->store->id, 'group' => $group]))->assertOk();
        $groupPage->assertDontSee('Push to Gear Shop')->assertDontSee('/push"', false);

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
        $this->assertStringNotContainsString('category', strtolower($edit), 'OpenCart has no category field');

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
}

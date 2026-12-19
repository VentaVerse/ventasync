<?php

namespace Tests\Feature;

use App\Extensions\ExtensionManager;
use App\Models\Admin\Permission;
use App\Models\Admin\UserGroup;
use App\Models\User;
use App\Support\CatalogVariations;
use Extensions\Shopee\Models\ShopeeOrder;
use Extensions\Shopee\ShopeeExtension;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Tests\Support\GrantsFulfillment;
use Tests\TestCase;

class FulfillmentPolishTest extends TestCase
{
    use GrantsFulfillment;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        \Extensions\Shopee\Models\ShopeeStore::create(['mode' => 'live', 'store_name' => 'Main store']);

        $manager = $this->app->make(ExtensionManager::class);
        $manager->install('shopee');
        $manager->enable('shopee');
        $this->app->register(ShopeeExtension::class);
        $this->app['router']->getRoutes()->refreshNameLookups();
        $this->artisan('permissions:sync-catalog');

        DB::table('ch_shopee_stores')->insert([
            'partner_id' => 1, 'partner_key' => encrypt('k'), 'shop_id' => 2,
            'access_token' => encrypt('t'), 'refresh_token' => encrypt('r'), 'mode' => 'production',
            'expires_at' => now()->addHours(2), 'refresh_expires_at' => now()->addDays(25),
            'last_order_sync_at' => now()->subMinutes(10), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_a_combination_sku_resolves_to_every_axis_it_sits_on(): void
    {
        $langId = (int) config('catalog.default_language_id');
        $productId = DB::table('products')->insertGetId([
            'sku' => 'GP200', 'quantity' => 1, 'price' => 100, 'status' => 1, 'image' => '',
            'weight' => 1, 'length' => 1, 'width' => 1, 'height' => 1, 'brand_id' => 0,
            'date_added' => now(), 'date_modified' => now(),
        ]);
        $povIds = [];
        foreach (['Color/Finish' => 'Red', 'Size' => 'M'] as $axis => $value) {
            $variationTypeId = (int) DB::table('variation_types')->insertGetId(['type' => 'select', 'sort_order' => 0]);
            DB::table('variation_type_descriptions')->insert(['variation_type_id' => $variationTypeId, 'language_id' => $langId, 'name' => $axis]);
            $productVariationTypeId = (int) DB::table('product_variation_types')->insertGetId(['product_id' => $productId, 'variation_type_id' => $variationTypeId, 'value' => '', 'required' => 0]);
            $valueId = (int) DB::table('variation_values')->insertGetId(['variation_type_id' => $variationTypeId, 'image' => '', 'sort_order' => 0]);
            DB::table('variation_value_descriptions')->insert(['variation_value_id' => $valueId, 'language_id' => $langId, 'variation_type_id' => $variationTypeId, 'name' => $value]);
            $povIds[] = (int) DB::table('product_variation_values')->insertGetId([
                'product_variation_type_id' => $productVariationTypeId, 'product_id' => $productId, 'variation_type_id' => $variationTypeId, 'variation_value_id' => $valueId,
                'sku' => $axis === 'Size' ? 'GP200-SIZE-M' : '', 'quantity' => 1, 'subtract_stock' => 1, 'price' => 0, 'price_prefix' => '+',
                'points' => 0, 'points_prefix' => '+', 'weight' => 0, 'weight_prefix' => '+',
                'cost' => 0, 'cost_amount' => 0, 'cost_percentage' => 0, 'cost_additional' => 0, 'absolute_cost' => 0, 'cost_prefix' => '+', 'absolute_price' => 0,
            ]);
        }
        $comboId = (int) DB::table('product_variations')->insertGetId([
            'product_id' => $productId, 'sku' => 'GP200-RED-M', 'quantity' => 1, 'absolute_price' => 100, 'image' => null, 'status' => 1, 'sort_order' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach ($povIds as $povId) {
            DB::table('product_variation_parts')->insert(['product_variation_id' => $comboId, 'product_variation_value_id' => $povId]);
        }

        $this->assertSame(
            [['name' => 'Color/Finish', 'value' => 'Red'], ['name' => 'Size', 'value' => 'M']],
            CatalogVariations::pairsFor('GP200-RED-M', 'Red,M'),
            'the catalog names both axes, in option order'
        );
        $this->assertSame([['name' => 'Size', 'value' => 'M']], CatalogVariations::pairsFor('GP200-SIZE-M'), 'a single-axis option value SKU');

        $this->assertSame([['name' => 'Color Family', 'value' => 'Red'], ['name' => 'Size', 'value' => 'M']], CatalogVariations::pairsFor('NOPE', 'Color Family:Red, Size:M'));
        $this->assertSame([['name' => '', 'value' => 'Red']], CatalogVariations::pairsFor('NOPE', 'Red'));
        $this->assertSame([['name' => '', 'value' => 'Graphite, US layout']], CatalogVariations::pairsFor('NOPE', 'Graphite, US layout'), 'a bare string is not split: nothing says where one value ends');
        $this->assertSame([], CatalogVariations::pairsFor('NOPE', ''));

        $html = Blade::render('<x-fulfillment.variation sku="GP200-RED-M" fallback="Red,M" />');
        $this->assertStringContainsString('<span class="fq-var__name">Color/Finish</span><span class="fq-var__value">Red</span>', $html);
        $this->assertStringContainsString('<span class="fq-var__name">Size</span><span class="fq-var__value">M</span>', $html);
        $this->assertSame('', trim(Blade::render('<x-fulfillment.variation sku="" fallback="" />')), 'nothing to say prints nothing');
    }

    public function test_top_products_rank_by_quantity_then_revenue_then_name_and_show_ten_with_the_tail(): void
    {
        $order = ShopeeOrder::create(['region' => 'ph', 'order_sn' => 'TOP-TODAY', 'status' => 'READY_TO_SHIP', 'order_created_at' => now(), 'raw' => []]);
        $rows = [
            ['sku' => 'TIE-CHEAP', 'name' => 'Tie cheap', 'quantity' => 3, 'price' => 100],
            ['sku' => 'TIE-DEAR', 'name' => 'Tie dear', 'quantity' => 3, 'price' => 900, 'variation' => 'Red'],
            ['sku' => 'SAME-B', 'name' => 'Same b', 'quantity' => 2, 'price' => 50],
            ['sku' => 'SAME-A', 'name' => 'Same a', 'quantity' => 2, 'price' => 50],
        ];
        for ($i = 1; $i <= 8; $i++) {
            $rows[] = ['sku' => 'ONE-' . $i, 'name' => 'One ' . $i, 'quantity' => 1, 'price' => 10];
        }
        foreach ($rows as $r) {
            DB::table('ch_shopee_order_products')->insert($r + ['shopee_order_id' => $order->id, 'created_at' => now(), 'updated_at' => now()]);
        }

        $group = UserGroup::create(['name' => 'Polish operators 3']);
        $group->permissions()->attach(Permission::whereIn('key', ['manage_fulfillment', 'view_channel/shopee', 'view_channel/shopee'])->pluck('id')->all());
        $user = $this->fulfillChannelRoots(User::factory()->create(['user_group_id' => $group->id]));

        $html = $this->actingAs($user)->get('/channels/fulfillment')->assertOk()->getContent();

        preg_match_all('/<span class="mono fq-top__sku">([^<]+)<\/span>/', $html, $m);
        $this->assertCount(10, $m[1], 'ten rows, never a blank slot');
        $this->assertSame(['TIE-DEAR', 'TIE-CHEAP', 'SAME-A', 'SAME-B'], array_slice($m[1], 0, 4));
        $this->assertStringContainsString('more products sold today', $html);
        $this->assertMatchesRegularExpression('/fq-top__meta">\s*<span class="fq-var">\s*<span class="fq-var__value">Red<\/span>/', $html);
        $this->assertMatchesRegularExpression('/and <span class="mono">2<\/span> more products sold today/', $html);

        $again = $this->actingAs($user)->get('/channels/fulfillment')->getContent();
        preg_match_all('/<span class="mono fq-top__sku">([^<]+)<\/span>/', $again, $m2);
        $this->assertSame($m[1], $m2[1]);
    }

    public function test_fewer_than_ten_products_list_only_what_sold(): void
    {
        $order = ShopeeOrder::create(['region' => 'ph', 'order_sn' => 'TOP-THREE', 'status' => 'READY_TO_SHIP', 'order_created_at' => now(), 'raw' => []]);
        foreach (['A', 'B', 'C'] as $k) {
            DB::table('ch_shopee_order_products')->insert(['shopee_order_id' => $order->id, 'sku' => 'FEW-' . $k, 'name' => 'Few ' . $k, 'quantity' => 1, 'price' => 10, 'created_at' => now(), 'updated_at' => now()]);
        }
        $group = UserGroup::create(['name' => 'Polish operators 4']);
        $group->permissions()->attach(Permission::whereIn('key', ['manage_fulfillment', 'view_channel/shopee', 'view_channel/shopee'])->pluck('id')->all());
        $user = $this->fulfillChannelRoots(User::factory()->create(['user_group_id' => $group->id]));

        $html = $this->actingAs($user)->get('/channels/fulfillment')->assertOk()->getContent();

        $this->assertSame(3, substr_count($html, '<td class="fq-top__rank">'), 'three sold, three rows, no empty ranks');
        $this->assertStringNotContainsString('more products sold today', $html);
    }

    public function test_shopee_offers_the_ship_by_sort_as_an_option_and_keeps_its_default(): void
    {
        foreach ([['SB-LATE', 3, 200], ['SB-SOON', 1, 100]] as [$sn, $daysLeft, $qty]) {
            ShopeeOrder::create(['region' => 'ph', 'order_sn' => $sn, 'status' => 'READY_TO_SHIP',
                'order_created_at' => now()->subHours($qty), 'raw' => ['ship_by_date' => now()->addDays($daysLeft)->timestamp]]);
        }
        $group = UserGroup::create(['name' => 'Polish operators 5']);
        $group->permissions()->attach(Permission::whereIn('key', ['manage_fulfillment', 'view_channel/shopee', 'view_channel/shopee'])->pluck('id')->all());
        $user = $this->fulfillChannelRoots(User::factory()->create(['user_group_id' => $group->id]));

        $html = $this->actingAs($user)->get('/channels/fulfillment?channel=shopee:' . \Extensions\Shopee\Models\ShopeeStore::query()->value('id') . '&tab=PENDING')->assertOk()->getContent();
        $this->assertStringContainsString('Ship-by time, soonest first', $html);
        $this->assertLessThan(strpos($html, 'SB-SOON'), strpos($html, 'SB-LATE'));

        $sorted = $this->actingAs($user)->get('/channels/fulfillment?channel=shopee:' . \Extensions\Shopee\Models\ShopeeStore::query()->value('id') . '&tab=PENDING&sort=ship_by_asc')->assertOk()->getContent();
        $this->assertLessThan(strpos($sorted, 'SB-LATE'), strpos($sorted, 'SB-SOON'), 'soonest deadline first when asked');
    }

    public function test_the_shopee_card_counts_to_pack_and_to_handover_separately(): void
    {
        foreach (['READY_TO_SHIP', 'READY_TO_SHIP', 'PROCESSED', 'COMPLETED'] as $i => $status) {
            ShopeeOrder::create(['region' => 'ph', 'order_sn' => 'STAGE00' . $i, 'status' => $status, 'raw' => ['order_status' => $status]]);
        }

        $group = UserGroup::create(['name' => 'Polish operators']);
        $group->permissions()->attach(Permission::whereIn('key', ['manage_fulfillment', 'view_channel/shopee', 'view_channel/shopee'])->pluck('id')->all());
        $user = $this->fulfillChannelRoots(User::factory()->create(['user_group_id' => $group->id]));

        $html = $this->actingAs($user)->get('/channels/fulfillment')->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/fqh-store__fig-l">to pack<\/span>\s*<span class="fqh-store__fig-n is-due[^"]*">2</', $html);
        $this->assertMatchesRegularExpression('/fqh-store__fig-l">to handover<\/span>\s*<span class="fqh-store__fig-n[^"]*">1</', $html);
        $this->assertDoesNotMatchRegularExpression('/fqh-store__lead[^"]*">3</', $html, 'the one-number lead is gone from a channel with stages');
        $this->assertStringContainsString('3 orders waiting', $html);
    }

    public function test_the_sidebar_badge_counts_to_pack_only(): void
    {
        foreach (['READY_TO_SHIP', 'READY_TO_SHIP', 'PROCESSED', 'PROCESSED', 'PROCESSED'] as $i => $status) {
            ShopeeOrder::create(['region' => 'ph', 'order_sn' => 'BADGE0' . $i, 'status' => $status, 'raw' => ['order_status' => $status]]);
        }
        $group = UserGroup::create(['name' => 'Badge readers']);
        $group->permissions()->attach(Permission::whereIn('key', ['manage_fulfillment', 'view_channel/shopee', 'view_channel/shopee'])->pluck('id')->all());
        $user = $this->fulfillChannelRoots(User::factory()->create(['user_group_id' => $group->id]));

        \App\Support\FulfillmentBadge::forget($user);
        $this->assertSame(2, \App\Support\FulfillmentBadge::pending($user), 'two to pack; the three awaiting collection are not counted');
    }

    public function test_a_card_with_nothing_to_pack_says_so(): void
    {
        ShopeeOrder::create(['region' => 'ph', 'order_sn' => 'STAGE-HANDOVER', 'status' => 'PROCESSED', 'raw' => ['order_status' => 'PROCESSED']]);
        $group = UserGroup::create(['name' => 'Polish operators 2']);
        $group->permissions()->attach(Permission::whereIn('key', ['manage_fulfillment', 'view_channel/shopee', 'view_channel/shopee'])->pluck('id')->all());
        $user = $this->fulfillChannelRoots(User::factory()->create(['user_group_id' => $group->id]));

        $html = $this->actingAs($user)->get('/channels/fulfillment')->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/fqh-store__fig-l">nothing to pack<\/span>\s*<span class="fqh-store__fig-n is-clear[^"]*">0</', $html);
        $this->assertMatchesRegularExpression('/fqh-store__fig-l">to handover<\/span>\s*<span class="fqh-store__fig-n[^"]*">1</', $html);
    }

    public function test_an_item_picture_is_a_zoom_button_with_the_larger_cached_copy(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        \Illuminate\Support\Facades\Storage::disk('public')->put('catalog/zoom.jpg', \Illuminate\Http\UploadedFile::fake()->image('zoom.jpg', 900, 900)->getContent());
        DB::table('products')->insert([
            'sku' => 'ZOOM-1', 'quantity' => 1, 'price' => 100, 'status' => 1, 'image' => 'catalog/zoom.jpg',
            'weight' => 1, 'length' => 1, 'width' => 1, 'height' => 1, 'brand_id' => 0,
            'date_added' => now(), 'date_modified' => now(),
        ]);

        $html = Blade::render('<table><x-fulfillment.lines :items="$items" /></table>', ['items' => [
            ['sku' => 'ZOOM-1', 'name' => 'Capo <b>gold</b>', 'quantity' => 1, 'price' => 10],
            ['sku' => 'NONE', 'name' => 'Picks', 'quantity' => 1, 'price' => 5, 'image' => 'https://img.example.test/picks.jpg'],
        ]]);

        $preview = \App\Services\Media\ImageCache::side(\App\Services\Media\ImageCache::PREVIEW);
        $this->assertMatchesRegularExpression(
            '/<button type="button" class="thumb-zoom fq-pic" aria-label="Show a larger picture of Capo &lt;b&gt;gold&lt;\/b&gt;" data-zoom-name="Capo &lt;b&gt;gold&lt;\/b&gt;" data-zoom-src="[^"]*cache\/catalog\/zoom-' . $preview . 'x' . $preview . '\.jpg"><img class="thumb" src="[^"]*cache\/catalog\/zoom-\d+x\d+\.jpg"/',
            $html
        );
        $this->assertStringContainsString('aria-label="Show a larger picture of Picks" data-zoom-name="Picks"><img class="thumb" src="https://img.example.test/picks.jpg"', $html,
            'a store\'s own picture zooms itself, with no larger copy to name');
        $this->assertSame(2, substr_count($html, 'class="thumb-zoom fq-pic"'));
    }
}

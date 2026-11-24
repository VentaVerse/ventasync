<?php

namespace Tests\Feature;

use App\Extensions\ExtensionManager;
use App\Models\Admin\Permission;
use App\Models\Admin\UserGroup;
use App\Models\User;
use Extensions\Magento\MagentoExtension;
use Extensions\Magento\Models\MagentoListing;
use Extensions\Magento\Models\MagentoListingLink;
use Extensions\Magento\Models\MagentoProductGroup;
use Extensions\Magento\Models\MagentoProductGroupProduct;
use Extensions\Magento\Models\MagentoStore;
use Extensions\Magento\Services\Magento\MagentoListingStates;
use Extensions\Magento\Services\Magento\MagentoStockPricePush;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\FakesMagento;
use Tests\TestCase;

class MagentoStockPriceTest extends TestCase
{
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
        $this->magentoAnswers['GET store/storeConfigs'] = [['id' => 1, 'code' => 'default', 'website_id' => 1, 'base_currency_code' => 'PHP', 'weight_unit' => 'kgs']];
        $this->magentoAnswers['POST products/base-prices'] = [];
    }

    private function manager(): User
    {
        $group = UserGroup::create(['name' => 'Magento figures group ' . (++$this->groupSeq)]);
        $group->permissions()->attach(Permission::whereIn('key', ['view_magento/listing', 'manage_magento/listing', 'view_magento/product_group', 'manage_magento/product_group', 'view_magento/settings'])->pluck('id')->all());

        return User::factory()->create(['user_group_id' => $group->id]);
    }

    private function seedProduct(string $name, string $sku, int $qty = 10, float $price = 100): int
    {
        $id = DB::table('products')->insertGetId([
            'sku' => $sku, 'quantity' => $qty, 'price' => $price, 'status' => 1, 'image' => '',
            'weight' => 1, 'length' => 1, 'width' => 1, 'height' => 1, 'brand_id' => 0,
            'date_added' => now()->subDay(), 'date_modified' => now()->subDay(),
        ]);
        DB::table('product_descriptions')->insert([
            'product_id' => $id, 'language_id' => (int) config('catalog.default_language_id'), 'name' => $name, 'description' => '',
            'meta_title' => '', 'meta_description' => '', 'meta_keyword' => '', 'tag' => '',
        ]);

        return $id;
    }

    private function link(MagentoStore $store, int $pid, int $magentoId, string $sku): void
    {
        MagentoListingLink::create(['store_id' => $store->id, 'product_id' => $pid, 'product_variation_value_id' => null, 'magento_product_id' => $magentoId, 'magento_variation_id' => null, 'sku' => $sku]);
    }

    private function shirt(MagentoStore $store, array $combos = ['SHIRT-S' => [2, 130], 'SHIRT-M' => [0, 140]], ?array $linked = null): int
    {
        $pid = $this->seedProduct('Shirt', 'SHIRT', 99, 90);
        $this->link($store, $pid, 700, 'SHIRT');
        $i = 0;
        foreach ($combos as $sku => [$qty, $price]) {
            DB::table('product_variations')->insert(['product_id' => $pid, 'sku' => $sku, 'quantity' => $qty, 'absolute_price' => $price, 'status' => 1, 'sort_order' => $i]);
            $i++;
        }
        $i = 0;
        foreach ($linked ?? array_keys($combos) as $sku) {
            MagentoListingLink::create(['store_id' => $store->id, 'product_id' => $pid, 'product_variation_value_id' => 1, 'magento_product_id' => 700, 'magento_variation_id' => 710 + $i, 'sku' => $sku]);
            $i++;
        }

        return $pid;
    }

    private function stockBody(string $sku): ?array
    {
        return $this->magentoCalls('PUT', 'products/' . $sku . '/stockItems/1')[0]['body']['stockItem'] ?? null;
    }

    private function pricesSent(): array
    {
        $prices = [];
        foreach ($this->magentoCalls('POST', 'products/base-prices') as $call) {
            foreach ($call['body']['prices'] as $row) {
                $prices[$row['sku']] = $row['price'];
            }
        }

        return $prices;
    }

    public function test_the_stock_cron_sends_each_sku_and_the_price_cron_the_rule_priced_base_price(): void
    {
        $store = $this->magentoStore();
        $tee = $this->seedProduct('Tee', 'TEE-1', 7, 100);
        $this->link($store, $tee, 501, 'TEE-1');
        $this->shirt($store);
        MagentoListing::create(['store_id' => $store->id, 'product_id' => $tee, 'markup_percent' => 10]);
        foreach (['TEE-1', 'SHIRT-S', 'SHIRT-M'] as $sku) {
            $this->magentoAnswers['PUT products/' . $sku . '/stockItems/1'] = 1;
        }

        $this->artisan('magento:push-stock')->assertSuccessful();

        $this->assertSame(['qty' => 7, 'is_in_stock' => true], $this->stockBody('TEE-1'));
        $this->assertSame(['qty' => 2, 'is_in_stock' => true], $this->stockBody('SHIRT-S'));
        $this->assertSame(['qty' => 0, 'is_in_stock' => false], $this->stockBody('SHIRT-M'));
        $this->assertSame([], $this->magentoCalls('PUT', 'products/SHIRT/stockItems/1'), 'a configurable parent holds no stock');
        $this->assertSame('all', $this->magentoCalls('PUT', 'products/TEE-1/stockItems/1')[0]['scope']);
        $this->assertSame([], $this->magentoCalls('POST', 'products/base-prices'), 'the stock cron sends no price');
        $this->assertNotNull($store->fresh()->last_stock_push_at);

        $this->magentoCalls = [];
        $this->artisan('magento:push-price')->assertSuccessful();

        $call = $this->magentoCalls('POST', 'products/base-prices');
        $this->assertCount(1, $call);
        $this->assertSame('all', $call[0]['scope']);
        $this->assertEqualsCanonicalizing(['TEE-1', 'SHIRT-S', 'SHIRT-M'], array_column($call[0]['body']['prices'], 'sku'));
        $this->assertSame([0, 0, 0], array_column($call[0]['body']['prices'], 'store_id'));
        $this->assertEquals(['TEE-1' => 110.0, 'SHIRT-S' => 130.0, 'SHIRT-M' => 140.0], $this->pricesSent());
        $this->assertSame([], $this->magentoCalls('PUT', 'products/TEE-1/stockItems/1'), 'the price cron sends no stock');
    }

    public function test_the_stock_cron_leaves_a_variation_the_catalog_lacks_alone_and_sends_the_rest(): void
    {
        $store = $this->magentoStore();
        $pid = $this->shirt($store, ['SHIRT-S' => [2, 130]], ['SHIRT-S', 'SHIRT-GONE']);
        $this->magentoAnswers['PUT products/SHIRT-S/stockItems/1'] = 1;

        $out = MagentoStockPricePush::for($store)->push([$pid]);

        $this->assertSame(['ok' => 1, 'failed' => 0, 'skipped' => 0, 'errors' => []], $out);
        $this->assertSame(['qty' => 2, 'is_in_stock' => true], $this->stockBody('SHIRT-S'));
        $this->assertSame([], $this->magentoCalls('PUT', 'products/SHIRT-GONE/stockItems/1'));
        $this->assertSame(['SHIRT-S'], array_keys($this->pricesSent()));
    }

    public function test_a_combination_without_its_own_price_is_sent_at_the_products_price(): void
    {
        $store = $this->magentoStore();
        $pid = $this->shirt($store, ['SHIRT-S' => [2, 130], 'SHIRT-M' => [1, 0]]);

        $out = MagentoStockPricePush::for($store)->push([$pid], false, true);

        $this->assertSame(1, $out['ok']);
        $this->assertEquals(['SHIRT-S' => 130.0, 'SHIRT-M' => 90.0], $this->pricesSent());
    }

    public function test_a_child_of_a_two_type_product_whose_sku_matches_no_combination_gets_nothing(): void
    {
        $store = $this->magentoStore();
        $pid = $this->shirt($store, ['SHIRT-S' => [2, 130]], ['SHIRT-S']);
        $povId = DB::table('product_variation_values')->insertGetId([
            'product_variation_type_id' => 0, 'product_id' => $pid, 'variation_type_id' => 1, 'variation_value_id' => 1,
            'quantity' => 9, 'subtract_stock' => 1, 'price' => 0, 'price_prefix' => '+', 'points' => 0, 'points_prefix' => '+',
            'weight' => 0, 'weight_prefix' => '+', 'sku' => '',
        ]);
        MagentoListingLink::create(['store_id' => $store->id, 'product_id' => $pid, 'product_variation_value_id' => $povId, 'magento_product_id' => 700, 'magento_variation_id' => 719, 'sku' => 'SHIRT-RED-L']);
        $this->magentoAnswers['PUT products/SHIRT-S/stockItems/1'] = 1;

        $out = MagentoStockPricePush::for($store)->push([$pid]);

        $this->assertSame(1, $out['ok']);
        $this->assertSame(['qty' => 2, 'is_in_stock' => true], $this->stockBody('SHIRT-S'));
        $this->assertSame([], $this->magentoCalls('PUT', 'products/SHIRT-RED-L/stockItems/1'));
        $this->assertSame(['SHIRT-S'], array_keys($this->pricesSent()));
    }

    public function test_a_product_with_nothing_to_send_is_skipped_not_counted_ok(): void
    {
        $store = $this->magentoStore();
        $pid = $this->shirt($store, ['SHIRT-S' => [2, 130]], ['SHIRT-GONE']);

        $out = MagentoStockPricePush::for($store)->push([$pid]);

        $this->assertSame(['ok' => 0, 'failed' => 0, 'skipped' => 1, 'errors' => []], $out);
        $this->assertSame([], $this->magentoCalls);
        $this->assertNull($store->fresh()->last_stock_push_at);
    }

    public function test_more_than_a_hundred_prices_go_in_chunks_of_a_hundred(): void
    {
        $store = $this->magentoStore();
        $combos = [];
        for ($i = 1; $i <= 101; $i++) {
            $combos['SHIRT-' . $i] = [1, 100 + $i];
        }
        $pid = $this->shirt($store, $combos);

        $out = MagentoStockPricePush::for($store)->push([$pid], false, true);

        $this->assertSame(1, $out['ok']);
        $calls = $this->magentoCalls('POST', 'products/base-prices');
        $this->assertSame([100, 1], array_map(fn ($c) => count($c['body']['prices']), $calls));
        $this->assertSame('SHIRT-101', $calls[1]['body']['prices'][0]['sku']);
    }

    public function test_a_base_price_failure_is_pinned_to_its_sku(): void
    {
        $store = $this->magentoStore();
        $tee = $this->seedProduct('Tee', 'TEE-1', 7, 100);
        $this->link($store, $tee, 501, 'TEE-1');
        $shirt = $this->shirt($store);
        $this->magentoAnswers['POST products/base-prices'] = [['message' => 'Requested product doesn\'t exist: %sku', 'parameters' => ['sku' => 'SHIRT-M']]];

        $out = MagentoStockPricePush::for($store)->push([$tee, $shirt], false, true);

        $this->assertSame(['ok' => 1, 'failed' => 1, 'skipped' => 0], array_intersect_key($out, array_flip(['ok', 'failed', 'skipped'])));
        $this->assertSame([$shirt], array_keys($out['errors']));
        $this->assertStringContainsString('SHIRT-M', $out['errors'][$shirt]);
        $this->assertStringNotContainsString('%', $out['errors'][$shirt]);
        $states = MagentoListingStates::for((int) $store->id);
        $this->assertStringContainsString('SHIRT-M', (string) $states->errors([$shirt])[$shirt]);
        $this->assertNull($states->errors([$tee])[$tee]);
    }

    public function test_a_base_price_failure_naming_no_sku_fails_the_whole_chunk(): void
    {
        $store = $this->magentoStore();
        $tee = $this->seedProduct('Tee', 'TEE-1', 7, 100);
        $this->link($store, $tee, 501, 'TEE-1');
        $shirt = $this->shirt($store);
        $this->magentoAnswers['POST products/base-prices'] = [['message' => 'Invalid attribute value.']];

        $out = MagentoStockPricePush::for($store)->push([$tee, $shirt], false, true);

        $this->assertSame([0, 2], [$out['ok'], $out['failed']]);
        $this->assertSame('Invalid attribute value.', $out['errors'][$tee]);
        $this->assertSame('Invalid attribute value.', $out['errors'][$shirt]);
        $this->assertNull($store->fresh()->last_stock_push_at);

        $this->magentoAnswers['POST products/base-prices'] = [500, ['message' => 'Server fault']];
        $out = MagentoStockPricePush::for($store)->push([$tee], false, true);
        $this->assertSame(['Server fault'], array_values($out['errors']));
    }

    public function test_a_failed_push_survives_a_refresh_and_a_successful_stock_push_clears_it(): void
    {
        $store = $this->magentoStore();
        $pid = $this->seedProduct('Strap', 'STRAP-1', 9, 100);
        $this->link($store, $pid, 1, 'STRAP-1');
        $this->magentoAnswers['GET products/STRAP-1'] = ['id' => 1, 'sku' => 'STRAP-1', 'type_id' => 'simple', 'status' => 1];
        $this->magentoAnswers['GET products'] = ['items' => [['id' => 1, 'sku' => 'STRAP-1', 'status' => 1, 'type_id' => 'simple']], 'total_count' => 1];
        $this->magentoAnswers['PUT products/STRAP-1/stockItems/1'] = [400, ['message' => 'Stock refused']];
        $states = MagentoListingStates::for((int) $store->id);

        $this->actingAs($this->manager())
            ->post(route('ext.magento.listings.push_stock', ['store' => $store->id, 'productId' => $pid]))
            ->assertRedirect()->assertSessionHas('error');
        $this->assertStringContainsString('Stock refused', (string) $states->errors([$pid])[$pid]);

        $this->actingAs($this->manager())
            ->post(route('ext.magento.listings.refresh_status', ['store' => $store->id]))
            ->assertRedirect();
        $this->assertNotEmpty($this->magentoCalls('GET', 'products'), 'the status mirror ran');
        $this->assertNotEmpty($this->magentoCalls('GET', 'products/STRAP-1'), 'the link check ran');
        $this->assertStringContainsString('Stock refused', (string) $states->errors([$pid])[$pid], 'a read never clears an error');

        $this->magentoAnswers['PUT products/STRAP-1/stockItems/1'] = 1;
        $this->actingAs($this->manager())
            ->post(route('ext.magento.listings.push_stock', ['store' => $store->id, 'productId' => $pid]))
            ->assertRedirect()->assertSessionHas('status');

        $this->assertNull($states->errors([$pid])[$pid], 'the latest outcome was a success');
        $this->assertNull(MagentoListing::query()->where('product_id', $pid)->value('last_push_failed_at'));
    }

    public function test_a_refused_stock_push_shows_and_unlink_clears_every_slot(): void
    {
        $store = $this->magentoStore();
        $pid = $this->seedProduct('Tee', 'TEE-1', 9, 100);
        $this->link($store, $pid, 501, 'TEE-1');
        $group = MagentoProductGroup::create(['store_id' => $store->id, 'name' => 'Tees']);
        MagentoProductGroupProduct::create(['magento_product_group_id' => $group->id, 'product_id' => $pid, 'sync_status' => 'error', 'push_error' => 'Old refusal']);
        $this->magentoAnswers['PUT products/TEE-1/stockItems/1'] = [404, ['message' => 'The Product with the "%1" SKU doesn\'t exist.', 'parameters' => ['TEE-1']]];
        $states = MagentoListingStates::for((int) $store->id);

        $this->artisan('magento:push-stock', ['--store' => $store->id])->assertExitCode(0);
        $this->assertSame('The Product with the "TEE-1" SKU doesn\'t exist.', $states->errors([$pid])[$pid]);

        $this->actingAs($this->manager())
            ->post(route('ext.magento.products.unlink', ['store' => $store->id, 'productId' => $pid]))
            ->assertRedirect();

        $this->assertNull($states->errors([$pid])[$pid]);
        $this->assertDatabaseHas('ch_magento_product_group_products', ['product_id' => $pid, 'sync_status' => 'error', 'push_error' => 'Old refusal']);
        $this->assertSame([], $states->erroredProductIds());
    }

    public function test_the_price_cron_starts_from_the_listings_own_price_and_never_compounds_it(): void
    {
        $store = $this->magentoStore();
        $pid = $this->seedProduct('Tee', 'TEE-1', 7, 100);
        $this->link($store, $pid, 501, 'TEE-1');
        MagentoListing::create(['store_id' => $store->id, 'product_id' => $pid, 'price' => 500, 'markup_percent' => 10]);

        $this->artisan('magento:push-price')->assertSuccessful();
        $this->assertEquals(['TEE-1' => 550.0], $this->pricesSent());

        $this->magentoCalls = [];
        $this->artisan('magento:push-price')->assertSuccessful();
        $this->assertEquals(['TEE-1' => 550.0], $this->pricesSent(), 'the rule is added to the listing\'s price again, not to the last pushed one');

        MagentoListing::query()->where('product_id', $pid)->update(['price' => null]);
        $this->magentoCalls = [];
        $this->artisan('magento:push-price')->assertSuccessful();
        $this->assertEquals(['TEE-1' => 110.0], $this->pricesSent(), 'a blank price starts from the catalog price');
    }

    public function test_no_special_price_call_is_ever_made(): void
    {
        $store = $this->magentoStore();
        $tee = $this->seedProduct('Tee', 'TEE-1', 7, 100);
        $this->link($store, $tee, 501, 'TEE-1');
        $shirt = $this->shirt($store);
        MagentoListing::create(['store_id' => $store->id, 'product_id' => $tee, 'price' => 500, 'markup_percent' => 10]);
        $this->magentoAnswers['PUT products/TEE-1/stockItems/1'] = 1;
        $this->magentoAnswers['PUT products/SHIRT-S/stockItems/1'] = 1;
        $this->magentoAnswers['PUT products/SHIRT-M/stockItems/1'] = 1;

        MagentoStockPricePush::for($store)->push([$tee, $shirt]);

        $this->assertNotEmpty($this->magentoCalls);
        $this->assertSame([], collect($this->magentoCalls)->filter(fn ($c) => str_starts_with($c['path'], 'products/special-price'))->all());
        $this->assertSame([], collect($this->magentoCalls)->filter(fn ($c) => str_starts_with($c['path'], 'wc/'))->all());
    }
}

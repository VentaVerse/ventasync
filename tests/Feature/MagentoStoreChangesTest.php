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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\FakesMagento;
use Tests\TestCase;

class MagentoStoreChangesTest extends TestCase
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
    }

    private function manager(): User
    {
        $group = UserGroup::create(['name' => 'Magento changes group ' . (++$this->groupSeq)]);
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

    private function shirt(MagentoStore $store): int
    {
        $pid = $this->seedProduct('Shirt', 'SHIRT', 99, 90);
        $this->link($store, $pid, 601, 'SHIRT');
        foreach (['SHIRT-S' => 602, 'SHIRT-M' => 603] as $sku => $id) {
            MagentoListingLink::create(['store_id' => $store->id, 'product_id' => $pid, 'product_variation_value_id' => 1, 'magento_product_id' => 601, 'magento_variation_id' => $id, 'sku' => $sku]);
        }

        return $pid;
    }

    private function deleteUrl(MagentoStore $store, int $pid): string
    {
        return route('ext.magento.products.delete', ['store' => $store->id, 'productId' => $pid]);
    }

    public function test_delete_removes_the_parent_then_each_child_and_a_404_counts_as_gone(): void
    {
        $store = $this->magentoStore();
        $pid = $this->shirt($store);
        MagentoListing::create(['store_id' => $store->id, 'product_id' => $pid, 'live_status' => 'enabled']);
        $this->magentoAnswers['DELETE products/SHIRT'] = true;
        $this->magentoAnswers['DELETE products/SHIRT-S'] = true;
        $this->magentoAnswers['DELETE products/SHIRT-M'] = [404, ['message' => 'Das Produkt fehlt']];

        $this->actingAs($this->manager())->post($this->deleteUrl($store, $pid))->assertRedirect()->assertSessionHas('status');

        $this->assertSame(['products/SHIRT', 'products/SHIRT-S', 'products/SHIRT-M'], collect($this->magentoCalls)->where('method', 'DELETE')->pluck('path')->all());
        $this->assertSame('all', $this->magentoCalls('DELETE', 'products/SHIRT')[0]['scope']);
        $this->assertSame(0, MagentoListingLink::query()->count());
        $this->assertNull(MagentoListing::query()->where('product_id', $pid)->value('live_status'));
        $this->assertStringContainsString('1 deleted', session('status'));
    }

    public function test_a_refused_delete_keeps_the_link_and_records_the_error(): void
    {
        $store = $this->magentoStore();
        $pid = $this->seedProduct('Tee', 'TEE-1');
        $this->link($store, $pid, 501, 'TEE-1');
        $this->magentoAnswers['DELETE products/TEE-1'] = [401, ['message' => 'The consumer isn\'t authorized to access %resources.', 'parameters' => ['resources' => 'Magento_Catalog::products']]];

        $this->actingAs($this->manager())->post($this->deleteUrl($store, $pid))->assertRedirect()->assertSessionHas('error');

        $this->assertStringContainsString('0 deleted', session('error'));
        $this->assertStringContainsString('1 failed', session('error'));
        $this->assertSame(1, MagentoListingLink::query()->where('product_id', $pid)->count());
        $this->assertStringContainsString('Delete failed', (string) MagentoListingStates::for((int) $store->id)->errors([$pid])[$pid] ?? '');
    }

    public function test_a_child_refusal_keeps_that_child_and_the_parent_link_for_a_retry(): void
    {
        $store = $this->magentoStore();
        $pid = $this->shirt($store);
        $this->magentoAnswers['DELETE products/SHIRT'] = true;
        $this->magentoAnswers['DELETE products/SHIRT-S'] = [500, ['message' => 'Boom']];
        $this->magentoAnswers['DELETE products/SHIRT-M'] = true;

        $this->actingAs($this->manager())->post($this->deleteUrl($store, $pid))->assertRedirect()->assertSessionHas('error');

        $this->assertSame(['SHIRT', 'SHIRT-S'], MagentoListingLink::query()->where('product_id', $pid)->orderBy('id')->pluck('sku')->all());
    }

    public function test_a_refused_parent_delete_leaves_its_children_on_the_store(): void
    {
        $store = $this->magentoStore();
        $pid = $this->shirt($store);
        $this->magentoAnswers['DELETE products/SHIRT'] = [400, ['message' => 'The product is in use.']];

        $this->actingAs($this->manager())->post($this->deleteUrl($store, $pid))->assertRedirect()->assertSessionHas('error');

        $this->assertSame(['products/SHIRT'], collect($this->magentoCalls)->where('method', 'DELETE')->pluck('path')->all());
        $this->assertSame(['SHIRT', 'SHIRT-S', 'SHIRT-M'], MagentoListingLink::query()->where('product_id', $pid)->orderBy('id')->pluck('sku')->all());
    }

    public function test_a_catalog_sku_rename_reaches_the_linked_store_product_by_its_entity_id(): void
    {
        $store = $this->magentoStore();
        $pid = $this->seedProduct('Tee', 'TEE-2');
        $this->link($store, $pid, 501, 'TEE-1');
        $this->magentoAnswers['POST products'] = ['id' => 501, 'sku' => 'TEE-2'];

        $line = (new MagentoExtension($this->app))->pushSkuChanges($pid, ['product_sku' => ['old' => 'TEE-1', 'new' => 'TEE-2'], 'variation_skus' => []]);

        $post = $this->magentoCalls('POST', 'products')[0];
        $this->assertSame(['product' => ['id' => 501, 'sku' => 'TEE-2']], $post['body']);
        $this->assertSame('all', $post['scope']);
        $this->assertSame([], $this->magentoCalls('PUT', 'products/TEE-1'));
        $this->assertSame('TEE-2', MagentoListingLink::query()->whereNull('product_variation_value_id')->value('sku'));
        $this->assertSame('Magento: Gear Depot: OK', $line);
    }

    public function test_a_variation_sku_rename_uses_the_childs_entity_id(): void
    {
        $store = $this->magentoStore();
        $pid = $this->shirt($store);
        $this->magentoAnswers['POST products'] = ['id' => 603];

        (new MagentoExtension($this->app))->pushSkuChanges($pid, ['product_sku' => null, 'variation_skus' => [1 => ['old' => 'SHIRT-M', 'new' => 'SHIRT-MED']]]);

        $posts = $this->magentoCalls('POST', 'products');
        $this->assertCount(1, $posts, 'the sibling sharing the variation value id is not renamed');
        $this->assertSame(['product' => ['id' => 603, 'sku' => 'SHIRT-MED']], $posts[0]['body']);
        $this->assertSame(['SHIRT', 'SHIRT-S', 'SHIRT-MED'], MagentoListingLink::query()->where('product_id', $pid)->orderBy('id')->pluck('sku')->all());
    }

    public function test_a_refused_rename_keeps_the_link_sku_and_says_failed(): void
    {
        $store = $this->magentoStore();
        $pid = $this->seedProduct('Tee', 'TEE-2');
        $this->link($store, $pid, 501, 'TEE-1');
        $this->magentoAnswers['POST products'] = [400, ['message' => 'The value of the "sku" attribute isn\'t unique.']];

        $line = (new MagentoExtension($this->app))->pushSkuChanges($pid, ['product_sku' => ['old' => 'TEE-1', 'new' => 'TEE-2'], 'variation_skus' => []]);

        $this->assertSame('Magento: Gear Depot: Failed', $line);
        $this->assertSame('TEE-1', MagentoListingLink::query()->value('sku'));
    }

    public function test_a_catalog_delete_forgets_the_product_on_every_store_without_a_call(): void
    {
        $store = $this->magentoStore();
        $other = $this->magentoStore(['store_name' => 'Second', 'base_url' => 'https://two.magento.test']);
        $pid = $this->seedProduct('Strap', 'STRAP-1');
        $this->link($store, $pid, 41, 'STRAP-1');
        $this->link($other, $pid, 42, 'STRAP-1');
        MagentoListing::create(['store_id' => $store->id, 'product_id' => $pid, 'live_status' => 'enabled']);
        $group = MagentoProductGroup::create(['store_id' => $store->id, 'name' => 'Straps']);
        MagentoProductGroupProduct::create(['magento_product_group_id' => $group->id, 'product_id' => $pid]);
        $ext = new MagentoExtension($this->app);

        $presence = $ext->productPresence([$pid]);
        $this->assertCount(2, $presence[$pid]);
        $this->assertTrue($presence[$pid][0]['live']);
        $this->assertSame('Magento', $presence[$pid][0]['channel']);

        $stays = $ext->removeProduct($pid);
        $this->assertEqualsCanonicalizing(['Magento (Gear Depot)', 'Magento (Second)'], $stays);
        $this->assertSame([], $this->magentoCalls);
        $this->assertDatabaseMissing('ch_magento_listing_links', ['product_id' => $pid]);
        $this->assertDatabaseMissing('ch_magento_listings', ['product_id' => $pid]);
        $this->assertDatabaseMissing('ch_magento_product_group_products', ['product_id' => $pid]);

        $this->link($store, 999999, 43, 'GONE');
        $this->assertSame([999999], $ext->strandedProductIds());
    }
}

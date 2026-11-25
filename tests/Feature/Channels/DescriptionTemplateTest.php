<?php

namespace Tests\Feature\Channels;

use App\Extensions\ExtensionManager;
use App\Models\Admin\Permission;
use App\Models\Admin\UserGroup;
use App\Models\DescriptionTemplate;
use App\Models\User;
use Extensions\Shopee\Models\ShopeeListing;
use Extensions\Shopee\Models\ShopeeStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DescriptionTemplateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $manager = $this->app->make(ExtensionManager::class);
        $manager->install('shopee');
        $manager->enable('shopee');
        $this->app->register(\Extensions\Shopee\ShopeeExtension::class);
        $this->app['router']->getRoutes()->refreshNameLookups();
        $this->artisan('permissions:sync-catalog');

        ShopeeStore::query()->create(['mode' => 'live', 'partner_id' => '1', 'partner_key' => 'k', 'shop_id' => '2', 'access_token' => 't', 'refresh_token' => 'r']);
    }

    private function manager(): User
    {
        $group = UserGroup::create(['name' => 'Description templates']);
        $group->permissions()->attach(Permission::whereIn('key', [
            'view_shopee/product', 'manage_shopee/product', 'view_shopee/description_template', 'manage_shopee/description_template',
        ])->pluck('id')->all());

        return User::factory()->create(['user_group_id' => $group->id]);
    }

    private function product(): int
    {
        $pid = DB::table('products')->insertGetId([
            'sku' => 'FUZZ-1', 'quantity' => 5, 'price' => 300,
            'status' => 1, 'image' => '', 'weight' => 1, 'length' => 1, 'width' => 1, 'height' => 1,
            'brand_id' => 0, 'date_added' => now(), 'date_modified' => now(),
        ]);
        DB::table('product_descriptions')->insert([
            'product_id' => $pid, 'language_id' => (int) config('catalog.default_language_id'),
            'name' => 'Fuzz pedal', 'description' => '', 'meta_title' => '', 'meta_description' => '', 'meta_keyword' => '', 'tag' => '',
        ]);

        return $pid;
    }

    public function test_a_description_template_in_use_is_not_deleted(): void
    {
        $store = (int) ShopeeStore::defaultStore()->id;
        $prefix = DescriptionTemplate::create(['channel' => 'shopee', 'store_id' => $store, 'name' => 'Shipping notice', 'body' => 'Ships in 2 days']);
        $suffix = DescriptionTemplate::create(['channel' => 'shopee', 'store_id' => $store, 'name' => 'Warranty', 'body' => '1 year']);
        $spare = DescriptionTemplate::create(['channel' => 'shopee', 'store_id' => $store, 'name' => 'Spare', 'body' => '']);
        ShopeeListing::query()->create(['product_id' => $this->product(), 'description_prefix_id' => $prefix->id, 'description_suffix_id' => $suffix->id]);
        $manager = $this->manager();

        $this->actingAs($manager)->get(route('ext.shopee.description-templates.index'))
            ->assertOk()->assertSee('1 listing')->assertSee('Not used');

        $this->actingAs($manager)->delete(route('ext.shopee.description-templates.destroy', ['template' => $suffix->id]))
            ->assertSessionHas('error', 'Not deleted. "Warranty" is used by 1 listing.');
        $this->assertNotNull($suffix->fresh());

        $this->actingAs($manager)->delete(route('ext.shopee.description-templates.destroy', ['template' => $prefix->id]))
            ->assertSessionHas('error', 'Not deleted. "Shipping notice" is used by 1 listing.');
        $this->assertNotNull($prefix->fresh());

        $this->actingAs($manager)->delete(route('ext.shopee.description-templates.destroy', ['template' => $spare->id]))
            ->assertSessionHas('status');
        $this->assertNull($spare->fresh());
    }
}

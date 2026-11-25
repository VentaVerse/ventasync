<?php

namespace Tests\Feature;

use App\Extensions\ExtensionManager;
use App\Models\Admin\Permission;
use App\Models\Admin\UserGroup;
use App\Models\User;
use Extensions\Shopee\ShopeeExtension;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ReadRouteDoesNotWriteTest extends TestCase
{
    use RefreshDatabase;

    private const PRODUCT = 4242;
    private const ITEM = '778899001';

    protected function setUp(): void
    {
        parent::setUp();

        $manager = $this->app->make(ExtensionManager::class);
        $manager->install('shopee');
        $manager->enable('shopee');
        $this->app->register(ShopeeExtension::class);
        $this->app['router']->getRoutes()->refreshNameLookups();
    }

    private function tierUser(string $label, array $permissions): User
    {
        $group = UserGroup::create(['name' => $label.' '.uniqid('', true)]);
        $group->permissions()->attach(
            Permission::whereIn('key', $permissions)->pluck('id')->all()
        );

        return User::factory()->create(['user_group_id' => $group->id]);
    }

    private function seedAdoptableRow(): void
    {

        DB::table('products')->insert([
            'product_id' => self::PRODUCT,
            'sku' => 'ADOPT-ME',
            'quantity' => 5,
            'price' => 100,
            'status' => 1,
            'date_added' => now(),
            'date_modified' => now(),
        ]);

        DB::table('product_descriptions')->insert([
            'product_id' => self::PRODUCT,
            'language_id' => (int) config('catalog.default_language_id'),
            'name' => 'Adoptable product',
            'description' => '',
            'meta_title' => 'Adoptable product',
            'meta_description' => '',
            'meta_keyword' => '',
        ]);

        DB::table('ch_shopee_listing_links')->insert([
            'store_id' => \Extensions\Shopee\Models\ShopeeStore::query()->orderBy('id')->value('id')
                ?? \Extensions\Shopee\Models\ShopeeStore::create(['mode' => 'live', 'store_name' => 'Main store'])->id,
            'product_id' => self::PRODUCT,
            'shopee_item_id' => self::ITEM,
            'sku' => 'ADOPT-ME',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function rows(): array
    {
        return [
            DB::table('ch_shopee_listing_links')->where('product_id', self::PRODUCT)->get()->map(fn ($r) => (array) $r)->all(),
            DB::table('ch_shopee_listings')->where('product_id', self::PRODUCT)->get()->map(fn ($r) => (array) $r)->all(),
        ];
    }

    public function test_the_read_tier_does_not_mutate_rows_by_loading_the_page(): void
    {
        $this->seedAdoptableRow();
        $before = $this->rows();

        $this->actingAs($this->tierUser('Shopee Viewer', ['view_shopee/settings', 'view_shopee/category', 'view_shopee/category_attribute', 'view_shopee/logistics', 'view_shopee/product', 'view_shopee/dashboard']))
            ->get(route('ext.shopee.products.index', ['group' => 4]))
            ->assertOk();

        $this->assertSame($before, $this->rows(), 'A view-only operator changed a row by loading a read route.');
    }

    public function test_the_manage_tier_does_not_write_on_load_either(): void
    {
        $this->seedAdoptableRow();
        $before = $this->rows();

        $r = $this->actingAs($this->tierUser('Shopee Manager', ['view_shopee/dashboard', 'view_shopee/settings', 'view_shopee/category', 'view_shopee/category_attribute', 'view_shopee/logistics', 'view_shopee/product', 'manage_shopee/settings', 'manage_shopee/category', 'manage_shopee/category_attribute', 'manage_shopee/logistics', 'manage_shopee/product', 'manage_shopee/dashboard']))
            ->get(route('ext.shopee.products.index', ['group' => 4]));

        $r->assertOk();
        $r->assertSee(self::ITEM);

        $this->assertSame($before, $this->rows(), 'Loading the page wrote a row.');
    }
}

<?php

namespace Tests\Feature\Channels;

use App\Models\Admin\Permission;
use App\Models\Admin\UserGroup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\Feature\Support\RegistersAllExtensions;
use Tests\TestCase;

class LookupsLeaveGroupControllersTest extends TestCase
{
    use RefreshDatabase;
    use RegistersAllExtensions;

    private const MOVED = [
        'ext.shopee.categories.search' => ['Extensions\Shopee\Controllers\ShopeeCategoryLookupController', 'shopee/product'],
        'ext.shopee.categories.lookup' => ['Extensions\Shopee\Controllers\ShopeeCategoryLookupController', 'shopee/product'],
        'ext.shopee.brands.search' => ['Extensions\Shopee\Controllers\ShopeeCategoryLookupController', 'shopee/product'],
        'ext.shopee.attributes.fetch' => ['Extensions\Shopee\Controllers\ShopeeCategoryLookupController', 'shopee/product'],
        'ext.shopee.categories.refresh' => ['Extensions\Shopee\Controllers\ShopeeCategoryController', 'shopee/category'],
        'ext.tiktok.categories.index' => ['Extensions\TikTok\Controllers\TikTokCategoryController', 'tiktok/category'],
        'ext.tiktok.categories.sync' => ['Extensions\TikTok\Controllers\TikTokCategoryController', 'tiktok/category'],
        'ext.tiktok.attributes.fetch' => ['Extensions\TikTok\Controllers\TikTokCategoryController', 'tiktok/product'],
        'ext.lazada.categories.refresh' => ['Extensions\Lazada\Controllers\LazadaCategoryController', 'lazada/category'],
        'ext.lazada.attributes.fetch' => ['Extensions\Lazada\Controllers\LazadaCategoryController', 'lazada/product'],
    ];

    private const RETIRED = [
        'ext.shopee.product-groups.brandsForCategory',
        'ext.shopee.product-groups.searchCategories',
        'ext.shopee.product-groups.categoryLookup',
        'ext.shopee.product-groups.refreshCategories',
        'ext.shopee.product-groups.fetchAttributes',
        'ext.shopee.products.searchCategories',
        'ext.shopee.products.categoryLookup',
        'ext.shopee.products.brandsForCategory',
        'ext.shopee.products.fetchAttributes',
        'ext.tiktok.product-groups.fetchAttributes',
        'ext.tiktok.products.fetchAttributes',
        'ext.lazada.product-groups.refreshCategories',
        'ext.lazada.product-groups.fetchAttributes',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->registerAllExtensionsForSweep();
    }

    public function test_the_lookups_are_served_by_their_own_controllers_under_the_keys_they_had(): void
    {
        $catalog = app(\App\Services\PermissionCatalog::class);

        foreach (self::MOVED as $name => [$controller, $key]) {
            $route = Route::getRoutes()->getByName($name);
            $this->assertNotNull($route, "{$name} is not registered");
            [$class] = explode('@', $route->getActionName());
            $this->assertSame($controller, $class, "{$name} is served by the wrong controller");
            $this->assertSame($key, $catalog->keyForRoute($route, $class), "{$name} answers to the wrong permission");
        }
    }

    public function test_the_duplicate_group_and_product_lookup_routes_are_gone(): void
    {
        foreach (self::RETIRED as $name) {
            $this->assertFalse(Route::has($name), "{$name} is still registered");
        }
    }

    public function test_nothing_outside_the_group_pages_reaches_into_a_group_controller(): void
    {
        $offenders = [];

        foreach (['shopee', 'tiktok', 'lazada'] as $id) {
            $files = array_merge(
                glob(base_path("extensions/{$id}/Controllers/*.php")) ?: [],
                glob(base_path("extensions/{$id}/Services/*/*.php")) ?: [],
                glob(base_path("extensions/{$id}/Services/*.php")) ?: [],
                glob(base_path("extensions/{$id}/*.php")) ?: [],
            );
            $this->assertNotSame([], $files, "no {$id} source files were found to scan");

            foreach ($files as $path) {
                if (str_ends_with($path, 'ProductGroupController.php')) {
                    continue;
                }
                if (str_contains((string) file_get_contents($path), 'ProductGroupController')) {
                    $offenders[] = str_replace(base_path() . '/', '', $path);
                }
            }
        }

        $this->assertSame([], $offenders, 'These files still call a group controller: ' . implode(', ', $offenders));
    }

    public function test_the_group_controllers_carry_no_lookup_code(): void
    {
        $methods = [
            'shopee' => ['ensureTemplate', 'attributeListFromSaved', 'normalizedAttributesFor', 'buildBrandPayload', 'searchCategories', 'categoryLookup', 'brandsForCategory', 'refreshCategories', 'fetchAttributesAjax'],
            'tiktok' => ['indexCategories', 'syncCategories', 'fetchAttributesAjax'],
            'lazada' => ['refreshCategories', 'fetchAttributesAjax'],
        ];
        $names = ['shopee' => 'Shopee', 'tiktok' => 'TikTok', 'lazada' => 'Lazada'];

        foreach ($methods as $id => $list) {
            $path = base_path("extensions/{$id}/Controllers/{$names[$id]}ProductGroupController.php");
            $this->assertFileExists($path);
            $source = (string) file_get_contents($path);
            foreach ($list as $method) {
                $this->assertStringNotContainsString("function {$method}(", $source, "{$id} group controller still has {$method}");
            }
        }
    }

    public function test_the_tiktok_category_grant_follows_whoever_could_open_the_categories_page(): void
    {
        $tiers = ['view', 'manage'];
        $holders = [];
        foreach ($tiers as $tier) {
            $holders[$tier] = UserGroup::create(['name' => "Group page {$tier}"]);
            $holders[$tier]->permissions()->attach(Permission::where('key', "{$tier}_tiktok/product_group")->pluck('id')->all());
        }
        $outsider = UserGroup::create(['name' => 'No TikTok']);
        DB::table('permissions')->whereIn('key', ['view_tiktok/category', 'manage_tiktok/category'])->delete();

        $migration = require base_path('extensions/tiktok/migrations/2026_11_24_000001_tiktok_category_permission.php');
        $migration->up();
        $migration->up();

        foreach ($tiers as $tier) {
            $this->assertTrue(
                $holders[$tier]->permissions()->where('key', "{$tier}_tiktok/category")->exists(),
                "a holder of {$tier}_tiktok/product_group lost the Categories page"
            );
        }
        $this->assertFalse($holders['view']->permissions()->where('key', 'manage_tiktok/category')->exists(), 'the read tier was widened to manage');
        $this->assertFalse($outsider->permissions()->where('key', 'like', '%tiktok/category')->exists());
        $this->assertSame(1, DB::table('permissions')->where('key', 'view_tiktok/category')->count());
    }
}

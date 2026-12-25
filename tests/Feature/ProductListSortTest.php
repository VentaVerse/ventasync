<?php

namespace Tests\Feature;

use App\Models\Admin\Permission;
use App\Models\Admin\UserGroup;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ProductListSortTest extends TestCase
{
    use RefreshDatabase;

    private function product(string $name, float $price, int $qty): void
    {
        $id = (int) DB::table('products')->insertGetId([
            'sku' => 'sku-' . strtolower($name), 'price' => $price, 'quantity' => $qty, 'status' => 1,
            'cost_percentage' => 0, 'cost_additional' => 0, 'cost_amount' => 0, 'cost' => 0,
            'date_added' => now(), 'date_modified' => now(),
        ]);
        DB::table('product_descriptions')->insert([
            'product_id' => $id, 'language_id' => (int) config('catalog.default_language_id'),
            'name' => $name, 'description' => '', 'meta_title' => '', 'meta_description' => '', 'meta_keyword' => '', 'tag' => '',
        ]);
    }

    private function viewer(): User
    {
        $group = UserGroup::create(['name' => 'Catalog list']);
        $group->permissions()->attach(Permission::whereIn('key', ['view_catalog/product', 'manage_catalog/product'])->pluck('id')->all());

        return User::factory()->create(['user_group_id' => $group->id]);
    }

    public function test_the_column_headers_sort_the_list_and_a_second_click_flips_it(): void
    {
        $this->product('Banjo', 300, 5);
        $this->product('Accordion', 900, 1);
        $this->product('Cello', 100, 9);
        $user = $this->viewer();

        $page = $this->actingAs($user)->get(route('products.index'))->assertOk();
        foreach (['name', 'quantity', 'price', 'status'] as $col) {
            $page->assertSee('<a class="osort" href="' . e(route('products.index', ['sort' => $col, 'dir' => 'asc'])) . '"', false);
        }

        $page = $this->actingAs($user)->get(route('products.index', ['sort' => 'price', 'dir' => 'asc']))->assertOk();
        $page->assertSee('aria-sort="ascending"', false);
        $page->assertSeeInOrder(['Cello', 'Banjo', 'Accordion']);
        $page->assertSee('href="' . e(route('products.index', ['sort' => 'price', 'dir' => 'desc'])) . '"', false);

        $this->actingAs($user)->get(route('products.index', ['sort' => 'name', 'dir' => 'desc']))->assertOk()
            ->assertSee('aria-sort="descending"', false)
            ->assertSeeInOrder(['Cello', 'Banjo', 'Accordion']);
    }

    public function test_a_header_link_replaces_the_sort_dropdown_choice_and_keeps_the_search(): void
    {
        $this->product('Banjo', 300, 5);

        $this->actingAs($this->viewer())->get(route('products.index', ['q' => 'Ban', 'sort_by' => 'price:desc', 'page' => 2]))->assertOk()
            ->assertSee('href="' . e(route('products.index', ['q' => 'Ban', 'sort' => 'name', 'dir' => 'asc'])) . '"', false);
    }
}

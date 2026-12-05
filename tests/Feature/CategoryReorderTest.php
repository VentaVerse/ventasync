<?php

namespace Tests\Feature;

use App\Extensions\ExtensionManager;
use App\Models\Admin\Permission;
use App\Models\Admin\UserGroup;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CategoryReorderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->make(ExtensionManager::class)->syncPermissions();
    }

    private function userWith(array $keys): User
    {
        $group = UserGroup::create(['name' => 'Reorder '.uniqid()]);
        $group->permissions()->attach(Permission::whereIn('key', $keys)->pluck('id')->all());

        return User::factory()->create(['user_group_id' => $group->id]);
    }

    private function manager(): User
    {
        return $this->userWith(['view_catalog/category', 'manage_catalog/category']);
    }

    private function viewer(): User
    {
        return $this->userWith(['view_catalog/category']);
    }

    private function category(string $name, int $parentId = 0, int $sortOrder = 0): int
    {
        $id = DB::table('categories')->insertGetId([
            'parent_id' => $parentId, 'top' => 0, 'column' => 1, 'sort_order' => $sortOrder, 'status' => 1,
            'date_added' => now(), 'date_modified' => now(),
        ]);
        DB::table('category_descriptions')->insert([
            'category_id' => $id, 'language_id' => (int) config('catalog.default_language_id'), 'name' => $name,
            'description' => '', 'meta_title' => $name, 'meta_description' => '', 'meta_keyword' => '',
            'seo_keyword' => 'reorder-'.$id, 'seo_h1' => '', 'seo_h2' => '', 'seo_h3' => '',
        ]);
        $level = 0;
        if ($parentId > 0) {
            foreach (DB::table('category_paths')->where('category_id', $parentId)->orderBy('level')->get() as $path) {
                DB::table('category_paths')->insert(['category_id' => $id, 'path_id' => $path->path_id, 'level' => $level++]);
            }
        }
        DB::table('category_paths')->insert(['category_id' => $id, 'path_id' => $id, 'level' => $level]);

        return $id;
    }

    private function order(int $parentId): array
    {
        return DB::table('categories')->where('parent_id', $parentId)
            ->orderBy('sort_order')->orderBy('category_id')->pluck('category_id')->map(fn ($v) => (int) $v)->all();
    }

    private function arrange(array $order, ?User $user = null)
    {
        return $this->actingAs($user ?? $this->manager())
            ->post(route('categories.arrange'), ['order' => json_encode($order)]);
    }

    private function paths(int $id): array
    {
        return DB::table('category_paths')->where('category_id', $id)->orderBy('level')
            ->pluck('path_id')->map(fn ($v) => (int) $v)->all();
    }

    public function test_the_whole_tree_is_saved_with_parents_sort_orders_and_paths_rebuilt(): void
    {
        $left = $this->category('Left', 0, 1);
        $right = $this->category('Right', 0, 2);
        $kept = $this->category('Kept', $right, 0);
        $moving = $this->category('Moving', $left, 0);
        $grandchild = $this->category('Grandchild', $moving, 0);

        $this->arrange([[$right, 0], [$moving, 1], [$grandchild, 2], [$kept, 1], [$left, 0]])
            ->assertRedirect(route('categories.index'))
            ->assertSessionHas('status', 'Category order saved.');

        $this->assertSame([$right, $left], $this->order(0));
        $this->assertSame([$moving, $kept], $this->order($right));
        $this->assertSame($moving, (int) DB::table('categories')->where('category_id', $grandchild)->value('parent_id'));
        $this->assertSame([$right, $moving], $this->paths($moving));
        $this->assertSame([$right, $moving, $grandchild], $this->paths($grandchild));
        $this->assertSame([$left], $this->paths($left));
    }

    public function test_a_branch_taken_out_to_the_top_level_loses_its_parent(): void
    {
        $top = $this->category('Top', 0, 0);
        $child = $this->category('Child', $top, 0);

        $this->arrange([[$top, 0], [$child, 0]])->assertSessionHas('status');

        $this->assertSame(0, (int) DB::table('categories')->where('category_id', $child)->value('parent_id'));
        $this->assertSame([$top, $child], $this->order(0));
        $this->assertSame([$child], $this->paths($child));
    }

    public function test_a_list_missing_a_category_is_refused(): void
    {
        $a = $this->category('Alpha', 0, 1);
        $b = $this->category('Bravo', 0, 2);
        $c = $this->category('Charlie', 0, 3);

        $this->arrange([[$c, 0], [$a, 0]])->assertSessionHas('error', 'The categories changed since this page was opened. Reload it and arrange again.');

        $this->assertSame([$a, $b, $c], $this->order(0));
    }

    public function test_a_list_naming_a_category_twice_or_an_unknown_one_is_refused(): void
    {
        $a = $this->category('Alpha', 0, 1);
        $b = $this->category('Bravo', 0, 2);

        $this->arrange([[$b, 0], [$b, 1]])->assertSessionHas('error');
        $this->arrange([[$b, 0], [$a, 0], [999999, 0]])->assertSessionHas('error');

        $this->assertSame([$a, $b], $this->order(0));
    }

    public function test_a_skipped_level_is_refused(): void
    {
        $a = $this->category('Alpha', 0, 1);
        $b = $this->category('Bravo', 0, 2);

        $this->arrange([[$a, 0], [$b, 2]])->assertSessionHas('error', 'That arrangement skips a level. Reload the page and arrange again.');
        $this->arrange([[$a, 1], [$b, 0]])->assertSessionHas('error');

        $this->assertSame(0, (int) DB::table('categories')->where('category_id', $b)->value('parent_id'));
    }

    public function test_an_unreadable_order_is_refused(): void
    {
        $a = $this->category('Alpha', 0, 1);

        foreach (['not json', '[]', '{"a":1}', '[[1]]', '[["1",0]]', '[[1,-1]]'] as $bad) {
            $this->actingAs($this->manager())->post(route('categories.arrange'), ['order' => $bad])
                ->assertSessionHas('error');
        }
        $this->actingAs($this->manager())->post(route('categories.arrange'), [])->assertSessionHasErrors('order');

        $this->assertSame(1, (int) DB::table('categories')->where('category_id', $a)->value('sort_order'));
    }

    public function test_a_view_tier_user_cannot_arrange(): void
    {
        $a = $this->category('Alpha', 0, 1);
        $b = $this->category('Bravo', 0, 2);

        $this->arrange([[$b, 0], [$a, 0]], $this->viewer());

        $this->assertSame([$a, $b], $this->order(0));
    }

    public function test_the_list_is_the_tree_in_order_and_a_search_turns_arranging_off(): void
    {
        $guitars = $this->category('Guitars', 0, 2);
        $amps = $this->category('Amps', 0, 1);
        $strings = $this->category('Strings', $guitars, 0);

        $html = $this->actingAs($this->manager())->get(route('categories.index'))->assertOk()->getContent();

        preg_match_all('/data-category="(\d+)" data-depth="(\d+)"/', $html, $m);
        $this->assertSame([(string) $amps, (string) $guitars, (string) $strings], $m[1]);
        $this->assertSame(['0', '0', '1'], $m[2]);
        $this->assertStringContainsString('Guitars &gt; Strings', $html);
        $this->assertStringContainsString('data-tree="category-order-field"', $html);
        $this->assertStringContainsString('data-tree-id="'.$strings.'"', $html);
        $this->assertStringContainsString('data-tree-handle', $html);
        $this->assertStringNotContainsString('data-tree-move="up"', $html);
        $this->assertStringContainsString('action="'.route('categories.arrange').'" data-save-mode="supplied"', $html);
        $this->assertStringContainsString('value="'.e(json_encode([[$amps, 0], [$guitars, 0], [$strings, 1]])).'"', $html);
        $this->assertMatchesRegularExpression('/<button(?=[^>]*type="submit")(?=[^>]*form="category-order")(?![^>]*data-when-dirty)(?![^>]*\bhidden\b)[^>]*>/', $html);
        $this->assertMatchesRegularExpression('/form="category-order"[^>]*>(?:(?!<\/button>).)*Save order\s*<\/button>/s', $html);

        $filtered = $this->actingAs($this->manager())->get(route('categories.index', ['q' => 'string']))->assertOk()->getContent();

        preg_match_all('/data-category="(\d+)"/', $filtered, $f);
        $this->assertSame([(string) $strings], $f[1]);
        $this->assertStringNotContainsString('data-tree=', $filtered);
        $this->assertStringNotContainsString('data-tree-handle', $filtered);
        $this->assertStringNotContainsString(route('categories.arrange'), $filtered);
        $this->assertStringContainsString('action="'.route('categories.bulk').'"', $filtered);
        $this->assertMatchesRegularExpression('/<input(?=[^>]*name="ids\[\]")(?=[^>]*value="'.$strings.'")(?=[^>]*form="categories-bulk")[^>]*>/', $filtered);
        $this->assertStringContainsString('name="action" value="enable"', $filtered);
        $this->assertStringContainsString('name="action" value="disable"', $filtered);
    }
}

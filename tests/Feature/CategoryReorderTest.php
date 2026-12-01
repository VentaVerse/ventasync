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

    public function test_move_up_swaps_a_category_with_the_sibling_before_it(): void
    {
        $a = $this->category('Alpha', 0, 1);
        $b = $this->category('Bravo', 0, 2);
        $c = $this->category('Charlie', 0, 3);
        $child = $this->category('Child', $a, 5);

        $this->actingAs($this->manager())
            ->post(route('categories.move', $c), ['direction' => 'up'])
            ->assertRedirect(route('categories.index'))
            ->assertSessionHas('status', 'Moved Charlie up.');

        $this->assertSame([$a, $c, $b], $this->order(0));
        $this->assertSame(5, (int) DB::table('categories')->where('category_id', $child)->value('sort_order'));
    }

    public function test_move_down_on_the_last_sibling_changes_nothing(): void
    {
        $a = $this->category('Alpha', 0, 1);
        $b = $this->category('Bravo', 0, 2);

        $this->actingAs($this->manager())
            ->post(route('categories.move', $b), ['direction' => 'down'])
            ->assertRedirect(route('categories.index'));

        $this->assertSame(2, (int) DB::table('categories')->where('category_id', $b)->value('sort_order'));
        $this->assertSame(1, (int) DB::table('categories')->where('category_id', $a)->value('sort_order'));
    }

    public function test_a_view_tier_user_cannot_move_or_reorder(): void
    {
        $a = $this->category('Alpha', 0, 1);
        $b = $this->category('Bravo', 0, 2);
        $viewer = $this->viewer();

        $this->actingAs($viewer)->post(route('categories.move', $b), ['direction' => 'up']);
        $this->actingAs($viewer)->post(route('categories.reorder'), ['parent_id' => '', 'ids' => [$b, $a]]);

        $this->assertSame([$a, $b], $this->order(0));
    }

    public function test_an_unknown_direction_is_refused(): void
    {
        $a = $this->category('Alpha', 0, 1);
        $b = $this->category('Bravo', 0, 2);

        $this->actingAs($this->manager())
            ->post(route('categories.move', $b), ['direction' => 'sideways'])
            ->assertSessionHasErrors('direction');

        $this->assertSame([$a, $b], $this->order(0));
    }

    public function test_a_drop_saves_the_siblings_in_the_order_given(): void
    {
        $parent = $this->category('Parent');
        $a = $this->category('Alpha', $parent, 10);
        $b = $this->category('Bravo', $parent, 20);
        $c = $this->category('Charlie', $parent, 30);

        $this->actingAs($this->manager())
            ->post(route('categories.reorder'), ['parent_id' => (string) $parent, 'ids' => [$c, $a, $b]])
            ->assertRedirect(route('categories.index'))
            ->assertSessionHas('status', 'Saved the new order.');

        $this->assertSame([$c, $a, $b], $this->order($parent));
    }

    public function test_a_drop_under_another_parent_moves_the_category_and_its_paths(): void
    {
        $left = $this->category('Left', 0, 1);
        $right = $this->category('Right', 0, 2);
        $kept = $this->category('Kept', $right, 0);
        $moving = $this->category('Moving', $left, 0);
        $grandchild = $this->category('Grandchild', $moving, 0);

        $this->actingAs($this->manager())
            ->post(route('categories.reorder'), ['parent_id' => (string) $right, 'ids' => [$moving, $kept]])
            ->assertRedirect(route('categories.index'))
            ->assertSessionHas('status', 'Moved Moving.');

        $this->assertSame($right, (int) DB::table('categories')->where('category_id', $moving)->value('parent_id'));
        $this->assertSame([$moving, $kept], $this->order($right));
        $this->assertSame([$right, $moving, $grandchild], DB::table('category_paths')
            ->where('category_id', $grandchild)->orderBy('level')->pluck('path_id')->map(fn ($v) => (int) $v)->all());
    }

    public function test_a_drop_into_its_own_subtree_is_refused(): void
    {
        $top = $this->category('Top', 0, 1);
        $child = $this->category('Child', $top, 0);

        $this->actingAs($this->manager())
            ->post(route('categories.reorder'), ['parent_id' => (string) $child, 'ids' => [$top]])
            ->assertRedirect(route('categories.index'))
            ->assertSessionHas('error');

        $this->assertSame(0, (int) DB::table('categories')->where('category_id', $top)->value('parent_id'));
    }

    public function test_an_order_missing_a_sibling_is_refused(): void
    {
        $a = $this->category('Alpha', 0, 1);
        $b = $this->category('Bravo', 0, 2);
        $c = $this->category('Charlie', 0, 3);

        $this->actingAs($this->manager())
            ->post(route('categories.reorder'), ['parent_id' => '', 'ids' => [$c, $a]])
            ->assertSessionHas('error');

        $this->assertSame([$a, $b, $c], $this->order(0));
    }

    public function test_the_list_is_the_tree_in_order_and_a_search_turns_reordering_off(): void
    {
        $guitars = $this->category('Guitars', 0, 2);
        $amps = $this->category('Amps', 0, 1);
        $strings = $this->category('Strings', $guitars, 0);

        $html = $this->actingAs($this->manager())->get(route('categories.index'))->assertOk()->getContent();

        preg_match_all('/data-category="(\d+)" data-depth="(\d+)"/', $html, $m);
        $this->assertSame([(string) $amps, (string) $guitars, (string) $strings], $m[1]);
        $this->assertSame(['0', '0', '1'], $m[2]);
        $this->assertStringContainsString('Guitars &gt; Strings', $html);
        $this->assertStringContainsString('data-reorder-form', $html);
        $this->assertStringContainsString(route('categories.move', $amps), $html);

        $filtered = $this->actingAs($this->manager())->get(route('categories.index', ['q' => 'string']))->assertOk()->getContent();

        preg_match_all('/data-category="(\d+)"/', $filtered, $f);
        $this->assertSame([(string) $strings], $f[1]);
        $this->assertStringNotContainsString('data-reorder-form', $filtered);
        $this->assertStringNotContainsString('data-grip', $filtered);
        $this->assertStringContainsString('action="'.route('categories.bulk').'"', $filtered);
        $this->assertMatchesRegularExpression('/<input(?=[^>]*name="ids\[\]")(?=[^>]*value="'.$strings.'")(?=[^>]*form="categories-bulk")[^>]*>/', $filtered);
        $this->assertStringContainsString('name="action" value="enable"', $filtered);
        $this->assertStringContainsString('name="action" value="disable"', $filtered);
    }
}

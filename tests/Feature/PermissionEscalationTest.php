<?php

namespace Tests\Feature;

use App\Models\Admin\Permission;
use App\Models\Admin\UserGroup;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PermissionEscalationTest extends TestCase
{
    use RefreshDatabase;

    private const EDITOR_KEYS = ['manage_settings/user_group', 'manage_settings/user', 'view_catalog/product'];

    private UserGroup $editorGroup;
    private User $editor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('permissions:sync-catalog');

        $this->editorGroup = $this->groupWith('Office', self::EDITOR_KEYS);
        $this->editor = User::factory()->create(['user_group_id' => $this->editorGroup->id, 'username' => 'office']);
    }

    private function groupWith(string $name, array $keys): UserGroup
    {
        $group = UserGroup::create(['name' => $name]);
        $group->permissions()->attach($this->ids($keys));

        return $group;
    }

    private function ids(array $keys): array
    {
        return Permission::whereIn('key', $keys)->pluck('id')->all();
    }

    private function keysOf(UserGroup $group): array
    {
        $keys = $group->fresh()->permissions()->pluck('key')->all();
        sort($keys);

        return $keys;
    }

    private function administrator(): User
    {
        $group = UserGroup::firstOrCreate(['name' => 'Administrator']);
        $group->permissions()->sync(Permission::pluck('id')->all());

        return User::factory()->create(['user_group_id' => $group->id, 'username' => 'admin']);
    }

    public function test_an_editor_cannot_grant_a_key_they_do_not_hold(): void
    {
        $this->actingAs($this->editor)
            ->from(route('user_groups.create'))
            ->post(route('user_groups.store'), [
                'name' => 'Sneaky',
                'permissions' => $this->ids(['manage_sales/order', 'view_catalog/product']),
            ])
            ->assertRedirect(route('user_groups.create'))
            ->assertSessionHasErrors(['permissions' => 'You can only grant what your own group holds. Not allowed: Sales Orders (manage_sales/order).']);

        $this->assertNull(UserGroup::where('name', 'Sneaky')->first());
    }

    public function test_an_editor_cannot_grant_a_higher_tier_than_they_hold(): void
    {
        $this->actingAs($this->editor)
            ->post(route('user_groups.store'), [
                'name' => 'Sneaky',
                'permissions' => $this->ids(['manage_catalog/product']),
            ])
            ->assertSessionHasErrors('permissions');

        $this->assertNull(UserGroup::where('name', 'Sneaky')->first());
    }

    public function test_an_editor_cannot_widen_their_own_group(): void
    {
        $before = $this->keysOf($this->editorGroup);

        $this->actingAs($this->editor)
            ->put(route('user_groups.update', $this->editorGroup->id), [
                'name' => 'Office renamed',
                'permissions' => $this->ids([...self::EDITOR_KEYS, 'manage_settings/setting']),
            ])
            ->assertSessionHasErrors('permissions');

        $this->assertSame($before, $this->keysOf($this->editorGroup));
        $this->assertSame('Office', $this->editorGroup->fresh()->name);
    }

    public function test_an_editor_cannot_touch_a_stronger_group(): void
    {
        $stronger = $this->groupWith('Managers', ['manage_sales/order', 'view_catalog/product']);
        $before = $this->keysOf($stronger);

        $this->actingAs($this->editor)->get(route('user_groups.edit', $stronger->id))
            ->assertRedirect(route('user_groups.index'))->assertSessionHas('error');

        $this->actingAs($this->editor)
            ->put(route('user_groups.update', $stronger->id), [
                'name' => 'Managers',
                'permissions' => $this->ids(['view_catalog/product']),
            ])
            ->assertRedirect(route('user_groups.index'))->assertSessionHas('error');
        $this->assertSame($before, $this->keysOf($stronger));

        $this->actingAs($this->editor)->post(route('user_groups.duplicate', $stronger->id))
            ->assertRedirect(route('user_groups.index'))->assertSessionHas('error');
        $this->assertNull(UserGroup::where('name', 'like', 'Managers (copy%')->first());

        $this->actingAs($this->editor)->delete(route('user_groups.destroy', $stronger->id))
            ->assertRedirect(route('user_groups.index'))->assertSessionHas('error');
        $this->assertNotNull($stronger->fresh());
    }

    public function test_an_editor_cannot_put_a_user_in_a_stronger_group(): void
    {
        $stronger = $this->groupWith('Managers', ['manage_sales/order']);

        $this->actingAs($this->editor)
            ->post(route('users.store'), [
                'name' => 'New Hire', 'username' => 'newhire', 'email' => 'newhire@example.test',
                'password' => 'secret123', 'password_confirmation' => 'secret123',
                'user_group_id' => $stronger->id,
            ])
            ->assertSessionHasErrors('user_group_id');
        $this->assertNull(User::where('username', 'newhire')->first());

        $this->actingAs($this->editor)
            ->put(route('users.update', $this->editor->id), [
                'name' => $this->editor->name, 'username' => $this->editor->username, 'email' => $this->editor->email,
                'user_group_id' => $stronger->id,
            ])
            ->assertSessionHasErrors('user_group_id');
        $this->assertSame($this->editorGroup->id, (int) $this->editor->fresh()->user_group_id);

        $this->actingAs($this->editor)->get(route('users.create'))
            ->assertOk()->assertSee('Office')->assertDontSee('Managers');
    }

    public function test_an_editor_cannot_take_over_an_account_in_a_stronger_group(): void
    {
        $admin = $this->administrator();
        $hash = $admin->password;

        $this->actingAs($this->editor)
            ->put(route('users.update', $admin->id), [
                'name' => $admin->name, 'username' => $admin->username, 'email' => 'mine@example.test',
                'user_group_id' => $admin->user_group_id,
                'password' => 'takeover1', 'password_confirmation' => 'takeover1',
            ])
            ->assertRedirect(route('users.index'))->assertSessionHas('error');

        $this->assertSame($hash, $admin->fresh()->password);
        $this->assertNotSame('mine@example.test', $admin->fresh()->email);

        $this->actingAs($this->editor)->get(route('users.edit', $admin->id))
            ->assertRedirect(route('users.index'));
    }

    public function test_granting_within_their_own_rights_still_works(): void
    {
        $this->actingAs($this->editor)
            ->post(route('user_groups.store'), [
                'name' => 'Catalog readers',
                'permissions' => $this->ids(['view_catalog/product', 'view_settings/user']),
            ])
            ->assertSessionHasNoErrors();

        $readers = UserGroup::where('name', 'Catalog readers')->firstOrFail();
        $this->assertSame(['view_catalog/product', 'view_settings/user'], $this->keysOf($readers));

        $this->actingAs($this->editor)
            ->post(route('users.store'), [
                'name' => 'Reader', 'username' => 'reader', 'email' => 'reader@example.test',
                'password' => 'secret123', 'password_confirmation' => 'secret123',
                'user_group_id' => $readers->id,
            ])
            ->assertSessionHasNoErrors();
        $this->assertSame($readers->id, (int) User::where('username', 'reader')->value('user_group_id'));

        $this->actingAs($this->editor)
            ->put(route('user_groups.update', $this->editorGroup->id), [
                'name' => 'Office',
                'permissions' => $this->ids(['manage_settings/user_group', 'manage_settings/user']),
            ])
            ->assertSessionHasNoErrors();
        $this->assertSame(['manage_settings/user', 'manage_settings/user_group'], $this->keysOf($this->editorGroup));
    }

    public function test_the_editor_page_switches_off_the_tiers_the_editor_lacks(): void
    {
        $html = $this->actingAs($this->editor)->get(route('user_groups.create'))->assertOk()->getContent();

        $segments = function (string $base) use ($html): array {
            $id = 'permv2-pill-' . str_replace(['/', '.'], '-', $base);
            $this->assertMatchesRegularExpression('/id="' . preg_quote($id, '/') . '"/', $html);
            $block = substr($html, strpos($html, 'id="' . $id . '"'));
            $block = substr($block, 0, strpos($block, 'name="permissions[]"'));
            preg_match_all('/<button[^>]*data-value="(off|view|manage)"[^>]*>/', $block, $m, PREG_SET_ORDER);

            $out = [];
            foreach ($m as [$tag, $value]) {
                $out[$value] = ! str_contains($tag, 'disabled');
            }

            return $out;
        };

        $this->assertSame(['off' => true, 'view' => false, 'manage' => false], $segments('sales/order'));
        $this->assertSame(['off' => true, 'view' => true, 'manage' => false], $segments('catalog/product'));
        $this->assertSame(['off' => true, 'view' => true, 'manage' => true], $segments('settings/user'));
    }

    public function test_an_administrator_is_unaffected(): void
    {
        $admin = $this->administrator();
        $stronger = $this->groupWith('Managers', ['manage_sales/order']);

        $this->actingAs($admin)
            ->post(route('user_groups.store'), [
                'name' => 'Everything',
                'permissions' => $this->ids(['manage_sales/order', 'manage_settings/setting', 'manage_catalog/product']),
            ])
            ->assertSessionHasNoErrors();
        $this->assertNotNull(UserGroup::where('name', 'Everything')->first());

        $this->actingAs($admin)->get(route('user_groups.edit', $stronger->id))->assertOk();

        $this->actingAs($admin)
            ->put(route('users.update', $this->editor->id), [
                'name' => $this->editor->name, 'username' => $this->editor->username, 'email' => $this->editor->email,
                'user_group_id' => $stronger->id,
            ])
            ->assertSessionHasNoErrors();
        $this->assertSame($stronger->id, (int) $this->editor->fresh()->user_group_id);

        $html = $this->actingAs($admin)->get(route('user_groups.create'))->getContent();
        $this->assertDoesNotMatchRegularExpression('/data-value="(view|manage)"[^>]*disabled/', $html);
    }

    public function test_the_administrator_group_keeps_its_safeguards(): void
    {
        $admin = $this->administrator();
        $group = $admin->userGroup;

        $this->actingAs($admin)
            ->put(route('user_groups.update', $group->id), [
                'name' => 'Administrator',
                'permissions' => $this->ids(['view_catalog/product']),
            ])
            ->assertSessionHasNoErrors();

        $this->assertEqualsCanonicalizing(
            ['manage_settings/setting', 'manage_settings/user', 'manage_settings/user_group', 'view_catalog/product'],
            $this->keysOf($group)
        );

        $this->actingAs($admin)->delete(route('user_groups.destroy', $group->id))->assertSessionHas('error');
        $this->assertNotNull($group->fresh());
    }
}

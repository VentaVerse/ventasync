<?php

namespace Tests\Feature;

use App\Extensions\ExtensionManager;
use App\Models\Admin\Permission;
use App\Models\User;
use App\Models\Admin\UserGroup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ShellChromeTest extends TestCase
{
    use RefreshDatabase;

    private const SHELL_PAGE = '/dashboard';

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->make(ExtensionManager::class)->syncPermissions();
    }

    private function user(array $attributes = []): User
    {
        $group = UserGroup::create(['name' => 'Shell '.uniqid()]);
        $group->permissions()->sync(Permission::pluck('id')->all());

        return User::factory()->create(['user_group_id' => $group->id, ...$attributes]);
    }

    public function test_logout_form_is_post_with_csrf_token(): void
    {
        $user = $this->user();

        $response = $this->actingAs($user)->get(self::SHELL_PAGE);

        $response->assertOk();
        $response->assertSee(
            '<form method="POST" action="'.route('logout').'">',
            false
        );
        $response->assertSee('name="_token"', false);
    }

    public function test_get_to_logout_route_is_rejected(): void
    {
        $response = $this->get(route('logout'));

        $response->assertStatus(405);
    }

    public function test_username_is_escaped_in_the_account_menu(): void
    {
        $payload = 'Review <script>x</script> Tester';
        $user = $this->user(['name' => $payload]);

        $response = $this->actingAs($user)->get(self::SHELL_PAGE);

        $response->assertOk();
        $response->assertSee(e($payload), false);
        $response->assertDontSee($payload, false);
    }

    public function test_account_menu_and_search_trigger_render_for_authenticated_user(): void
    {
        $user = $this->user();

        $response = $this->actingAs($user)->get(self::SHELL_PAGE);

        $response->assertOk();
        $response->assertSee('<span class="avatar" aria-hidden="true">', false);
        $response->assertSee('aria-controls="account-menu"', false);
        $response->assertSee('class="header__search"', false);
        $response->assertSee('action="'.route('password.update').'"', false);
        $response->assertSee('data-theme-set="dark"', false);
    }

    public function test_the_theme_choice_is_kept_under_the_key_the_old_switch_used(): void
    {
        $user = $this->user();

        $this->actingAs($user)->get(self::SHELL_PAGE)
            ->assertOk()
            ->assertSee('var key = "ventasync-theme"', false)
            ->assertDontSee('window.ventasyncTheme', false);
    }

    public function test_guest_is_redirected_instead_of_seeing_shell_chrome(): void
    {
        $response = $this->get(self::SHELL_PAGE);

        $response->assertRedirect(route('login'));
    }

    public function test_a_wrong_password_change_reopens_the_modal_with_its_error(): void
    {
        $user = $this->user();

        $this->actingAs($user)->from(self::SHELL_PAGE)
            ->put(route('password.update'), ['_form' => 'account-password-form', 'current_password' => 'not-it', 'password' => 'new-secret-123', 'password_confirmation' => 'new-secret-123'])
            ->assertRedirect(self::SHELL_PAGE)
            ->assertSessionHasErrors('current_password');

        $this->actingAs($user)->get(self::SHELL_PAGE)
            ->assertOk()
            ->assertSee('id="f-current-password-error"', false);
    }
}

<?php

namespace Tests\Feature;

use App\Models\Admin\Permission;
use App\Models\Admin\UserGroup;
use App\Models\User;
use App\Services\PermissionCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ControllerPermissionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $manager = $this->app->make(\App\Extensions\ExtensionManager::class);
        $manager->install('lazada');
        $manager->enable('lazada');
        $this->app->register(\Extensions\Lazada\LazadaExtension::class);
        $this->app['router']->getRoutes()->refreshNameLookups();

        $this->artisan('permissions:sync-catalog');
    }

    private int $groupSeq = 0;

    private function groupWith(array $keys, string $name = 'Test group'): UserGroup
    {
        $group = UserGroup::create(['name' => $name . ' ' . (++$this->groupSeq)]);
        $group->permissions()->attach(Permission::whereIn('key', $keys)->pluck('id')->all());

        return $group;
    }

    private function userWith(array $keys): User
    {
        return User::factory()->create(['user_group_id' => $this->groupWith($keys)->id]);
    }

    public function test_every_gated_controller_has_a_key_derived_from_its_routes(): void
    {
        $catalog = $this->app->make(PermissionCatalog::class);
        $missing = [];

        foreach (Route::getRoutes() as $route) {
            $action = $route->getActionName();

            if (! str_contains($action, '@')) {
                continue;
            }

            [$class] = explode('@', $action);

            if ($catalog->neverGated($class)) {
                continue;
            }

            if ($catalog->keyForController($class) === null) {
                $missing[] = $class;
            }
        }

        $this->assertSame([], array_unique($missing),
            'a controller with no key is a screen nobody can be granted or denied');
    }

    public function test_every_derived_key_exists_as_a_permission_row(): void
    {
        $catalog = $this->app->make(PermissionCatalog::class);
        $rows = Permission::pluck('key')->flip();

        $missing = array_values(array_filter(
            $catalog->keys(),
            fn ($key) => ! isset($rows[$key])
        ));

        $this->assertSame([], $missing,
            'the migration derives these from the routes; a gap means it did not run or the routes moved');
    }

    public function test_a_read_only_page_has_no_route_that_needs_a_write(): void
    {
        $catalog = $this->app->make(PermissionCatalog::class);
        $readOnly = array_keys(array_filter($catalog->all(), fn ($e) => $e['tiers'] === ['view']));

        $this->assertContains('dashboard', $readOnly);

        foreach (Route::getRoutes() as $route) {
            $class = $catalog->classOf($route);
            $key = $class === null ? null : $catalog->keyForRoute($route, $class);

            if ($key === null || ! in_array($key, $readOnly, true)) {
                continue;
            }

            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                $this->assertSame('view', $catalog->tierFor($route, $method),
                    $route->uri() . ' sits on the read-only page ' . $key . ' but needs Read/Write');
            }
        }
    }

    public function test_a_view_grant_opens_a_read_and_not_a_write(): void
    {
        $user = $this->userWith(['view_catalog/product']);

        $this->actingAs($user)->get(route('products.index'))->assertOk();

        $this->actingAs($user)
            ->delete(route('products.destroy', 1))
            ->assertRedirect()
            ->assertSessionHas('error');
    }

    public function test_a_manage_grant_opens_both(): void
    {
        $user = $this->userWith(['manage_catalog/product']);

        $this->actingAs($user)->get(route('products.index'))->assertOk();
    }

    public function test_a_grant_for_one_area_does_not_open_another(): void
    {
        $user = $this->userWith(['manage_catalog/product']);

        $this->actingAs($user)
            ->get(route('user_groups.index'))
            ->assertStatus(403)
            ->assertSee('You are not allowed to access this page');
    }

    public function test_a_route_that_declares_no_permission_is_still_gated(): void
    {
        Route::middleware('web')->get('/__test_ungated', [
            \App\Http\Controllers\Catalog\ProductController::class, 'index',
        ]);

        $route = Route::getRoutes()->getRoutes();
        $mine = collect($route)->first(fn ($r) => $r->uri() === '__test_ungated');

        $declared = collect($mine->gatherMiddleware())
            ->filter(fn ($m) => is_string($m) && str_starts_with($m, 'perm:'));

        $this->assertTrue($declared->isEmpty(), 'the premise of this test is a route with no perm: argument');

        $stranger = $this->userWith(['view_settings/user_group']);

        $this->actingAs($stranger)
            ->get('/__test_ungated')
            ->assertStatus(403)
            ->assertSee('You are not allowed to access this page');
    }

    public function test_a_route_may_declare_a_read_tier_despite_its_verb(): void
    {
        $route = Route::getRoutes()->getByName('ext.lazada.orders.bulk_awb');

        $this->assertNotNull($route);
        $this->assertSame('view', $route->defaults['permission_tier'] ?? null,
            'bulk AWB is a read; without this declaration the verb puts it behind manage');
    }

    public function test_the_retired_scheme_has_left_the_database(): void
    {
        $pages = $this->app->make(PermissionCatalog::class)->keys();

        $this->assertSame([], array_values(array_diff(Permission::pluck('key')->all(), $pages)),
            'a permission row that is not a page tier survived, or something recreated one');
    }

    public function test_a_view_grant_reaches_the_read_and_is_refused_the_write(): void
    {
        $user = $this->userWith(['view_catalog/product']);

        $this->actingAs($user)->get(route('products.index'))->assertOk();

        $this->actingAs($user)
            ->delete(route('products.destroy', 1))
            ->assertRedirect()
            ->assertSessionHas('error');
    }

    public function test_a_route_with_no_auth_is_left_to_its_own_devices(): void
    {
        $this->get(route('lazada.callback'))->assertOk();
    }

    public function test_a_surface_that_gates_per_item_is_not_gated_at_the_door(): void
    {
        $catalog = $this->app->make(PermissionCatalog::class);

        foreach ([
            \App\Http\Controllers\Channels\ChannelController::class,
            \App\Http\Controllers\AutomationsController::class,
        ] as $class) {
            $this->assertTrue($catalog->neverGated($class),
                $class . ' decides per item and must not also be gated at the door');
        }
    }

    public function test_each_channel_has_its_own_row(): void
    {
        $catalog = $this->app->make(PermissionCatalog::class);

        $this->assertArrayHasKey(
            'channel/lazada',
            $catalog->all(),
            'Lazada has fallen off the permission editor'
        );
    }

    public function test_every_exempt_controller_actually_checks_for_itself(): void
    {
        foreach ([
            'app/Http/Controllers/Channels/ChannelController.php',
            'app/Http/Controllers/AutomationsController.php',
            'app/Http/Controllers/Fulfillment/OrderPrintController.php',
            'app/Http/Controllers/Fulfillment/PackingCheckController.php',
            'app/Http/Controllers/Channels/CredentialRevealController.php',
            'app/Http/Controllers/SearchController.php',
            'app/Http/Controllers/PaletteController.php',
        ] as $file) {
            $source = file_get_contents(base_path($file));

            $this->assertMatchesRegularExpression(
                '/hasPermission|allows\(|abort_unless|Gate::/',
                $source,
                $file . ' is exempt from the door gate and performs no check of its own'
            );
        }
    }
    public function test_every_exemption_from_the_door_is_listed_with_its_reason(): void
    {
        $reasons = [
            'App\\Http\\Controllers\\Auth\\' => 'sign in and password pages, used before anyone holds a group',
            'Laravel\\Sanctum\\' => 'vendor token endpoints with their own auth',
            'Laravel\\Passport\\' => 'vendor OAuth endpoints with their own auth',
            'Laravel\\Mcp\\' => 'vendor MCP endpoints, scoped by the token',
            'App\\Http\\Controllers\\HomeController' => 'redirects to the dashboard, or says the group can open nothing',
            'App\\Http\\Controllers\\SearchController' => 'returns each kind only to holders of its screen view key',
            'App\\Http\\Controllers\\PaletteController' => 'returns each kind only to holders of its screen view key',
            'App\\Http\\Controllers\\Channels\\ChannelController' => 'decides per channel and store',
            'App\\Http\\Controllers\\Channels\\ChannelDashboardController' => 'shows only the channel card the user may see, else 404',
            'App\\Http\\Controllers\\Channels\\CredentialRevealController' => 'checks the channel settings key itself',
            'App\\Http\\Controllers\\Channels\\WebhookController' => 'called by the marketplaces, no user, signature checked',
            'App\\Http\\Controllers\\AutomationsController' => 'decides per channel and store',
        ];

        $exempt = (new \ReflectionClassConstant(PermissionCatalog::class, 'NEVER_GATED'))->getValue();

        $this->assertEqualsCanonicalizing(array_keys($reasons), $exempt,
            'an exemption from the door gate was added or removed; list it here with the reason it is safe');
    }

    public function test_a_denied_page_load_renders_the_not_allowed_page(): void
    {
        $user = $this->userWith(['view_catalog/product']);

        $response = $this->actingAs($user)->get(route('user_groups.index'));

        $response->assertStatus(403);
        $response->assertSee('You are not allowed to access this page');
        $response->assertSee('Contact your administrator');

        $this->actingAs($user)
            ->delete(route('user_groups.destroy', 999))
            ->assertRedirect();
    }
}

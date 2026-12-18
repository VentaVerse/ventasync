<?php

namespace Tests\Feature;

use App\Extensions\ExtensionManager;
use App\Http\Middleware\EnsureControllerPermission;
use App\Models\Admin\Permission;
use App\Models\Admin\UserGroup;
use App\Models\User;
use App\Services\PermissionCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class PagePermissionTest extends TestCase
{
    use RefreshDatabase;

    public const APPROVED = [
        'dashboard',
        'sales/order', 'sales/order_payment',
        'customers/customer', 'customers/customer_group',
        'fulfillment',
        'channel/lazada', 'channel/shopee', 'channel/tiktok', 'channel/ventacart', 'channel/opencart',
        'channel/pedallion', 'channel/magento', 'channel/woocommerce', 'channel/shopify',
        'channels/settings',
        'catalog/product', 'catalog/category', 'catalog/brand', 'catalog/media', 'catalog/review',
        'purchasing/purchase_order', 'purchasing/supplier', 'purchasing/reorder',
        'warehousing/warehouse_transfer', 'warehousing/warehouse_stock', 'warehousing/warehouse',
        'reports/orders', 'reports/products', 'reports/categories', 'reports/fees', 'reports/payouts', 'reports/stock',
        'finance/petty_cash', 'finance/petty_cash_settings',
        'audit/activity_log',
        'mcp/ai_tools',
        'settings/general', 'settings/branding', 'settings/email', 'settings/currency', 'settings/tax',
        'settings/order_status', 'settings/fulfillment', 'settings/invoice',
        'settings/user', 'account/password', 'settings/user_group', 'settings/api_client',
        'settings/scheduled_task', 'settings/error_log', 'settings/extension',
    ];

    private const TOP_ROLE_ONLY = [
        'extensions.install' => 'uploads a package and unpacks its code onto the server',
    ];

    private const EXEMPT_CLOSURES = [
        'admin/ui' => 'the kit specimen, static markup and the viewer\'s own nav',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $manager = $this->app->make(ExtensionManager::class);

        foreach (array_keys($manager->getManifests()) as $id) {
            try {
                $manager->install($id);
                $manager->enable($id);
                if ($class = $manager->getProviderClass($id)) {
                    $this->app->register($class);
                }
            } catch (\Throwable) {
            }
        }

        $this->app['router']->getRoutes()->refreshNameLookups();
        $this->app->forgetInstance(PermissionCatalog::class);
        $this->artisan('permissions:sync-catalog');
    }

    private int $seq = 0;

    private function userWith(array $keys): User
    {
        $group = UserGroup::create(['name' => 'Page group ' . (++$this->seq)]);
        $group->permissions()->attach(Permission::whereIn('key', $keys)->pluck('id')->all());

        return User::factory()->create(['user_group_id' => $group->id]);
    }

    private function catalog(): PermissionCatalog
    {
        return $this->app->make(PermissionCatalog::class);
    }

    public function test_the_catalog_is_exactly_the_approved_rows(): void
    {
        $this->assertCount(52, self::APPROVED);
        $this->assertEqualsCanonicalizing(self::APPROVED, array_keys($this->catalog()->available()));
    }

    public function test_every_door_route_maps_to_an_approved_page_or_is_exempt(): void
    {
        $catalog = $this->catalog();
        $problems = [];

        foreach (Route::getRoutes() as $route) {
            if (! in_array(EnsureControllerPermission::class, Route::gatherRouteMiddleware($route), true)) {
                continue;
            }

            $class = $catalog->classOf($route);

            if ($class === null) {
                $action = $route->getAction('uses');
                $redirect = $route->getAction('controller') === null && isset($route->defaults['destination']);
                if (! isset(self::EXEMPT_CLOSURES[$route->uri()]) && ! $redirect && ! $this->isRedirectClosure($action)) {
                    $problems[] = 'closure ' . $route->uri();
                }
                continue;
            }

            $key = $catalog->keyForRoute($route, $class);

            if ($key === null) {
                $this->assertTrue($catalog->neverGated($class), $class . ' returned no key without being exempt');
                continue;
            }

            if ($key === PermissionCatalog::ADMINISTRATOR_ONLY && isset(self::TOP_ROLE_ONLY[(string) $route->getName()])) {
                continue;
            }

            foreach (explode('|', $key) as $page) {
                if (! in_array($page, self::APPROVED, true)) {
                    $problems[] = ($route->getName() ?: $route->uri()) . ' => ' . $page;
                }
            }
        }

        $this->assertSame([], $problems, 'a route behind the door must map to an approved page, or be exempt with a reason');
    }

    private function isRedirectClosure(mixed $action): bool
    {
        if (! $action instanceof \Closure) {
            return false;
        }

        $fn = new \ReflectionFunction($action);
        $source = implode('', array_slice(file($fn->getFileName()), $fn->getStartLine() - 1, $fn->getEndLine() - $fn->getStartLine() + 1));

        return str_contains($source, 'redirect');
    }

    public function test_an_unmapped_controller_is_for_administrator_only(): void
    {
        Route::middleware('web')->get('/__unmapped', [\App\Http\Controllers\Controller::class, 'missing'])->name('test.unmapped');

        $route = Route::getRoutes()->getByName('test.unmapped') ?? collect(Route::getRoutes()->getRoutes())->first(fn ($r) => $r->uri() === '__unmapped');
        $this->assertSame(PermissionCatalog::ADMINISTRATOR_ONLY, $this->catalog()->keyForRoute($route, \App\Http\Controllers\Controller::class));

        $everything = $this->userWith(Permission::pluck('key')->all());
        $this->assertFalse($everything->hasPermission('view_' . PermissionCatalog::ADMINISTRATOR_ONLY));

        $admin = User::factory()->create(['user_group_id' => UserGroup::firstOrCreate(['name' => 'Administrator'])->id]);
        $this->assertTrue($admin->hasPermission('view_' . PermissionCatalog::ADMINISTRATOR_ONLY));
        $this->assertFalse($everything->hasPermission('manage_some/key_nobody_maps'));
    }

    public function test_uploading_an_extension_is_for_the_top_role_only(): void
    {
        $route = Route::getRoutes()->getByName('extensions.install');
        $this->assertSame(PermissionCatalog::ADMINISTRATOR_ONLY, $this->catalog()->keyForRoute($route, $this->catalog()->classOf($route)));

        $manager = $this->userWith(['manage_settings/extension']);
        $this->actingAs($manager)->from(route('extensions.index'))->post(route('extensions.install'))
            ->assertSessionHas('error', "You don't have permission to change this.");

        $admin = User::factory()->create(['user_group_id' => UserGroup::firstOrCreate(['name' => 'Administrator'])->id]);
        $this->actingAs($admin)->from(route('extensions.index'))->post(route('extensions.install'))
            ->assertSessionMissing('error');
    }

    public function test_a_refused_form_save_returns_with_the_message_and_the_typed_values(): void
    {
        $reader = $this->userWith(['view_catalog/brand']);

        $this->actingAs($reader)
            ->from(route('brands.create'))
            ->post(route('brands.store'), ['name' => 'Typed brand', 'password' => 'never-kept'])
            ->assertRedirect(route('brands.create'))
            ->assertSessionHas('error', "You don't have permission to change this.")
            ->assertSessionHasInput('name', 'Typed brand')
            ->assertSessionMissing('_old_input.password');

        $this->assertDatabaseMissing('brands', ['name' => 'Typed brand']);
    }

    public function test_petty_cash_settings_is_its_own_page(): void
    {
        $staff = $this->userWith(['manage_finance/petty_cash']);

        $this->actingAs($staff)->get(route('ext.finance.petty_cash.index'))->assertOk();
        $this->actingAs($staff)->get(route('ext.finance.petty_cash.settings'))->assertForbidden();
        $this->actingAs($staff)->post(route('ext.finance.petty_cash.settings.roles'), ['roles' => [$staff->id => 'admin']]);
        $this->actingAs($staff)->post(route('ext.finance.petty_cash.settings.categories.store'), ['name' => 'Snacks']);

        $this->assertDatabaseMissing('petty_cash_user_roles', ['user_id' => $staff->id]);
        $this->assertDatabaseMissing('petty_cash_categories', ['name' => 'Snacks']);

        $manager = $this->userWith(['manage_finance/petty_cash_settings']);

        $this->actingAs($manager)->get(route('ext.finance.petty_cash.settings'))->assertOk();
        $this->actingAs($manager)->post(route('ext.finance.petty_cash.settings.roles'), ['roles' => [$staff->id => 'admin', $manager->id => 'admin']])
            ->assertRedirect(route('ext.finance.petty_cash.settings'));

        $this->assertDatabaseHas('petty_cash_user_roles', ['user_id' => $staff->id, 'role' => 'admin']);
        $this->assertDatabaseMissing('petty_cash_user_roles', ['user_id' => $manager->id]);

        $reader = $this->userWith(['view_finance/petty_cash_settings']);

        $this->actingAs($reader)->get(route('ext.finance.petty_cash.settings'))->assertOk();
        $this->actingAs($reader)->post(route('ext.finance.petty_cash.settings.categories.store'), ['name' => 'Snacks']);
        $this->assertDatabaseMissing('petty_cash_categories', ['name' => 'Snacks']);
    }

    public function test_one_channel_row_covers_every_one_of_its_routes(): void
    {
        $catalog = $this->catalog();

        foreach (['lazada', 'shopee', 'tiktok', 'ventacart', 'opencart', 'pedallion', 'magento', 'woocommerce', 'shopify'] as $id) {
            $seen = 0;

            foreach (Route::getRoutes() as $route) {
                $class = $catalog->classOf($route);
                $name = (string) $route->getName();

                if ($class === null || ! str_starts_with($name, 'ext.' . $id . '.')) {
                    continue;
                }

                $seen++;
                $key = $catalog->keyForRoute($route, $class);
                $want = $id === 'opencart' && str_starts_with($name, 'ext.opencart.reviews.') ? 'catalog/review' : 'channel/' . $id;
                $this->assertSame($want, $key, $name . ' must sit on ' . $want);
            }

            $this->assertGreaterThan(5, $seen, $id . ' routes were not found');
        }

        $reader = $this->userWith(['view_channel/lazada']);
        foreach (['view_lazada/order', 'view_lazada/settings', 'view_lazada/product', 'view_lazada/category'] as $old) {
            $this->assertTrue($reader->hasPermission($old), $old . ' is part of the Lazada row');
        }
        $this->assertFalse($reader->hasPermission('manage_lazada/order'));
        $this->assertFalse($reader->hasPermission('view_shopee/order'));

        $key = $this->catalog()->routeKey('ext.lazada.watermarks.index');
        $this->assertSame('channel/lazada', $key);
        $this->assertTrue($this->catalog()->allows($reader, $key, 'view'));
        $this->assertFalse($this->catalog()->allows($reader, $key, 'manage'));
    }

    public function test_every_key_the_code_asks_for_names_a_page(): void
    {
        $catalog = $this->catalog();
        $offenders = [];

        $check = function (string $file, string $key) use ($catalog, &$offenders) {
            if ($catalog->pageFor($key) === null) {
                $offenders[] = str_replace(base_path() . '/', '', $file) . ' :: ' . $key;
            }
        };

        foreach (['app', 'extensions', 'resources/views', 'routes'] as $dir) {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path($dir), \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $file) {
                $path = (string) $file;
                if (str_contains($path, '/Tests/') || str_contains($path, '/migrations/') || ! preg_match('/\.(php|json)$/', $path)) {
                    continue;
                }
                $source = (string) file_get_contents($path);

                preg_match_all("/hasPermission\\('((?:view|manage)_[a-z0-9_]+(?:\\/[a-z0-9_]+)?)'\\)/", $source, $m);
                preg_match_all("/perm:((?:view|manage)_[a-z0-9_\\/|]+)/", $source, $p);
                preg_match_all('/"permission":\s*"([^"]+)"/', $source, $j);

                foreach ([...$m[1], ...$p[1], ...$j[1]] as $list) {
                    foreach (explode('|', $list) as $key) {
                        $check($path, $key);
                    }
                }
            }
        }

        $this->assertSame([], array_values(array_unique($offenders)), 'these keys reach no page, so only Administrator passes them');
    }

    public function test_the_dashboard_is_a_page_and_without_it_the_user_lands_on_the_first_page_they_can_open(): void
    {
        $withDashboard = $this->userWith(['view_dashboard', 'view_catalog/product']);
        $this->actingAs($withDashboard)->get(route('dashboard'))->assertOk();

        $without = $this->userWith(['view_catalog/product']);
        $this->actingAs($without)->get(route('dashboard'))->assertRedirect(route('products.index'));
        $this->actingAs($without)->get(route('root'))->assertRedirect(route('dashboard'));

        $nav = \App\Support\Navigation::groups();
        $this->assertNotContains('Dashboard', array_column($nav, 'label'), 'Dashboard leaves the menu');

        $this->actingAs($withDashboard);
        $this->assertContains('Dashboard', array_column(\App\Support\Navigation::groups(), 'label'));
    }

    public function test_signing_in_lands_on_the_first_readable_page(): void
    {
        $user = $this->userWith(['view_sales/order_payment']);
        $user->forceFill(['username' => 'payments', 'password' => bcrypt('secret-pass')])->save();

        $this->post(route('login'), ['username' => 'payments', 'password' => 'secret-pass'])
            ->assertRedirect('/dashboard');

        $this->get('/dashboard')->assertRedirect(route('orders.payments_report'));
    }

    public function test_a_group_that_can_open_nothing_is_told_so(): void
    {
        $nobody = $this->userWith([]);

        $this->actingAs($nobody)->get(route('dashboard'))->assertRedirect(route('landing.none'));
        $this->actingAs($nobody)->get(route('landing.none'))->assertForbidden()->assertSee('Nothing to open yet');
    }

    public function test_the_settings_hub_opens_for_any_settings_page_only(): void
    {
        $this->actingAs($this->userWith(['view_settings/tax']))->get(route('settings.hub'))->assertOk();
        $this->actingAs($this->userWith(['view_catalog/product']))->get(route('settings.hub'))->assertForbidden();
    }

    public function test_a_settings_save_changes_only_the_pages_the_user_may_write(): void
    {
        $setting = \App\Models\Setting::singleton();
        $setting->update(['company_name' => 'Before Co', 'timezone' => 'Asia/Manila', 'from_email' => 'shop@example.test', 'mail_mailer' => 'smtp', 'activity_log_retention_days' => 90]);

        $user = $this->userWith(['manage_settings/branding', 'view_settings/general']);

        $this->actingAs($user)->post(route('settings.update'), [
            'company_name' => 'Hijacked Co',
            'from_email' => 'shop@example.test',
            'timezone' => 'Asia/Tokyo',
            'activity_log_retention_days' => 90,
            'mail_mailer' => 'sendmail',
            'image_thumb_size' => 240,
        ])->assertSessionHasNoErrors();

        $setting = $setting->fresh();
        $this->assertSame('Before Co', $setting->company_name, 'General is Read only for this user');
        $this->assertSame('Asia/Manila', $setting->timezone, 'the time zone is on General, Read only for this user');
        $this->assertSame('smtp', $setting->mail_mailer, 'Email is not held at all');
        $this->assertSame(240, (int) $setting->image_thumb_size, 'Branding is Read/Write');

        $this->actingAs($this->userWith(['view_settings/branding']))
            ->post(route('settings.update'), ['company_name' => 'X'])
            ->assertRedirect()->assertSessionHas('error');
    }

    public function test_an_email_writer_changes_nothing_outside_email_from_the_body_or_the_query(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        \Illuminate\Support\Facades\Storage::disk('public')->put('company/logo.png', 'x');
        \Illuminate\Support\Facades\Storage::disk('public')->put('company/favicon.png', 'x');

        $setting = \App\Models\Setting::singleton();
        $setting->update([
            'company_name' => 'Before Co', 'timezone' => 'Asia/Manila', 'from_email' => 'shop@example.test',
            'activity_log_retention_days' => 90, 'mail_mailer' => 'smtp', 'mail_host' => 'old.example.test',
            'mail_password' => 'kept-secret', 'logo_path' => 'company/logo.png', 'favicon_path' => 'company/favicon.png',
        ]);
        $before = $setting->fresh()->only(['company_name', 'timezone', 'activity_log_retention_days', 'logo_path', 'favicon_path']);

        $emailOnly = $this->userWith(['manage_settings/email', 'view_settings/general', 'view_settings/branding']);
        $outside = [
            'company_name' => 'Hijacked Co', 'timezone' => 'Asia/Tokyo',
            'activity_log_retention_days' => 7, 'remove' => 'logo', 'image_thumb_size' => 999999,
        ];
        $query = http_build_query($outside + ['mail_host' => 'query.example.test']);

        $this->actingAs($emailOnly)->post(route('settings.update') . '?' . $query, $outside + [
            'mail_mailer' => 'smtp',
            'mail_host' => 'new.example.test',
            'logo' => \Illuminate\Http\UploadedFile::fake()->image('evil.png'),
        ])->assertSessionHasNoErrors();

        $after = $setting->fresh();
        $this->assertSame($before, $after->only(array_keys($before)), 'nothing outside Email may change, from the body or the query');
        $this->assertSame('new.example.test', $after->mail_host, 'Email is Read/Write and reads the body');
        $this->assertSame('kept-secret', $after->mail_password, 'a blank password keeps the stored one');
        \Illuminate\Support\Facades\Storage::disk('public')->assertExists('company/logo.png');

        $this->actingAs($emailOnly)->post(route('settings.update') . '?clear_mail_password=1', [
            'mail_mailer' => 'smtp', 'mail_host' => 'new.example.test',
        ])->assertSessionHasNoErrors();
        $this->assertSame('kept-secret', $setting->fresh()->mail_password, 'an action flag is read from the body only');
    }

    public function test_the_fulfillment_page_lists_only_the_channels_the_group_can_read(): void
    {
        $registry = $this->app->make(\App\Channels\ChannelRegistry::class);
        $ids = fn (User $u) => array_values(array_unique(array_map(
            fn ($tab) => explode(':', $tab->id, 2)[0],
            $registry->visibleOrderTabs($u)
        )));

        $lazadaOnly = $this->userWith(['view_fulfillment', 'view_channel/lazada']);
        $tabs = $ids($lazadaOnly);
        $this->assertNotContains('shopee', $tabs);
        $this->assertNotContains('tiktok', $tabs);
        foreach ($tabs as $id) {
            $this->assertTrue($lazadaOnly->hasPermission('view_channel/' . $id) || ! $this->catalog()->isChannel($id), $id . ' showed without its row');
        }

        $cards = array_map(fn ($c) => $c->id, $registry->visibleCards($lazadaOnly));
        $this->assertNotContains('shopee', $cards);

        $this->actingAs($lazadaOnly)->get(route('channels.fulfillment'))->assertOk();
        $this->actingAs($this->userWith(['view_channel/lazada']))->get(route('channels.fulfillment'))->assertForbidden();
    }

    public function test_search_follows_the_page_keys(): void
    {
        $reader = $this->userWith(['view_sales/order']);
        $this->actingAs($reader)->getJson(route('search', ['q' => 'zz']))->assertOk();

        $this->assertTrue($reader->hasPermission('view_sales/order'));
        $this->assertFalse($reader->hasPermission('view_catalog/product'));
    }

    public function test_the_app_keeps_its_old_order_keys_from_the_channel_rows(): void
    {
        $user = $this->userWith(['manage_channel/lazada', 'view_sales/order']);
        $keys = $user->getEffectivePermissions();

        foreach (['manage_channel/lazada', 'manage_lazada/order', 'manage_lazada_orders', 'view_marketplace_api', 'view_orders'] as $key) {
            $this->assertContains($key, $keys);
        }
    }
}

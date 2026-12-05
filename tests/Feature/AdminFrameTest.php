<?php

namespace Tests\Feature;

use App\Models\Admin\Permission;
use App\Models\Admin\UserGroup;
use App\Models\User;
use App\Support\AdminShell;
use App\Support\Navigation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class AdminFrameTest extends TestCase
{
    use RefreshDatabase;

    private const FRAME = '<div class="shell" data-shell>';

    protected function setUp(): void
    {
        parent::setUp();

        $manager = $this->app->make(\App\Extensions\ExtensionManager::class);

        foreach (['purchasing' => 'Purchasing', 'warehousing' => 'Warehousing', 'reports' => 'Reports', 'finance' => 'Finance', 'audit' => 'Audit', 'mcp' => 'Mcp'] as $id => $name) {
            $manager->install($id);
            $manager->enable($id);
            $this->app->register("Extensions\\{$name}\\{$name}Extension");
        }

        $this->app['router']->getRoutes()->refreshNameLookups();
        $manager->syncPermissions();
    }

    private function userWith(?array $keys = null): User
    {
        $group = UserGroup::create(['name' => 'Frame '.uniqid()]);
        $ids = $keys === null
            ? Permission::pluck('id')->all()
            : Permission::whereIn('key', $keys)->pluck('id')->all();
        $group->permissions()->sync($ids);

        return User::factory()->create(['user_group_id' => $group->id]);
    }

    private function urls(array $entries): array
    {
        $urls = [];

        foreach ($entries as $entry) {
            if (($entry['url'] ?? null) !== null) {
                $urls[] = $entry['url'];
            }
            $urls = array_merge($urls, $this->urls($entry['children'] ?? []));
        }

        return $urls;
    }

    private function navigationUrls(): array
    {
        $urls = [];

        foreach (Navigation::groups() as $entry) {
            foreach ($entry['items'] ?? [$entry] as $item) {
                foreach ($item['children'] ?? [$item] as $leaf) {
                    if (($url = Navigation::urlFor($leaf)) !== null) {
                        $urls[] = $url;
                    }
                }
            }
        }

        return $urls;
    }

    public function test_every_page_in_the_menu_renders_inside_the_admin_frame(): void
    {
        $user = $this->userWith();
        $this->actingAs($user);

        $urls = array_values(array_unique($this->urls(AdminShell::props($user)['nav'])));

        foreach (['dashboard', 'products.index', 'orders.index', 'settings.hub'] as $name) {
            $this->assertContains(route($name), $urls, "{$name} is in the menu of a user who may open everything");
        }

        foreach ($urls as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            $this->assertStringContainsString(self::FRAME, $html, "{$url} sits in the admin frame");
            $this->assertStringContainsString('id="admin-nav"', $html, "{$url} draws the sidebar");
            $this->assertSame(1, substr_count($html, '<main'), "{$url} has one main landmark");
        }
    }

    public function test_the_sidebar_holds_exactly_the_menu_this_user_may_open(): void
    {
        foreach ([null, ['manage_catalog/product'], ['view_sales/order']] as $keys) {
            $user = $this->userWith($keys);
            $this->actingAs($user);

            $navigation = $this->navigationUrls();
            $sidebar = $this->urls(AdminShell::props($user)['nav']);
            sort($navigation);
            sort($sidebar);

            $this->assertSame($navigation, $sidebar, 'the sidebar neither adds nor loses an entry');
        }

        $this->actingAs($this->userWith(['manage_catalog/product']));
        $html = $this->get(route('products.index'))->assertOk()->getContent();
        $this->assertStringContainsString('href="'.route('products.index').'"', $html);
        $this->assertStringNotContainsString('href="'.route('orders.index').'"', $html);
    }

    public function test_the_page_s_own_entry_is_active_and_its_section_open(): void
    {
        $this->actingAs($this->userWith());

        $html = $this->get(route('products.create'))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('#<a href="'.preg_quote(route('products.index'), '#').'" class="nav__link is-active" aria-current="page">#', $html);
        $this->assertSame(1, substr_count($html, 'aria-current="page"'));
        $this->assertMatchesRegularExpression('#aria-expanded="true" aria-controls="(nav-[^"]+)" data-nav-toggle>.{0,400}?Master Catalog#s', $html);
    }

    public function test_the_fulfillment_entry_counts_the_orders_to_pack(): void
    {
        $user = $this->userWith();
        Cache::put('fulfillment.to_pack.'.$user->id, ['shopee' => 3, 'lazada' => 4], 60);

        $html = $this->actingAs($user)->get(route('dashboard'))->assertOk()->getContent();

        $this->assertStringContainsString('<span class="sr-only">7 to pack</span>', $html);
    }

    public function test_a_flashed_message_shows_once_as_the_frame_s_toast(): void
    {
        $this->actingAs($this->userWith());

        foreach (['status' => 'good', 'success' => 'good', 'error' => 'bad', 'info' => 'warn'] as $key => $state) {
            $this->flushSession();
            $html = $this->withSession([$key => "Message {$key} here."])->get(route('brands.index'))->assertOk()->getContent();

            $this->assertSame(1, substr_count($html, "Message {$key} here."), "a {$key} message is shown once");
            $this->assertMatchesRegularExpression('#class="toast toast--'.$state.'"#', $html);
        }
    }

    public function test_the_receivables_report_is_a_kit_page_on_the_kit_confirm(): void
    {
        $this->actingAs($this->userWith());

        $html = $this->get(route('orders.payments_report'))->assertOk()->getContent();

        $this->assertStringContainsString('id="admin-confirm"', $html);
        $this->assertStringNotContainsString('id="x-confirm-modal"', $html, 'the old confirm is gone');
        $this->assertStringNotContainsString('bl-app bl-legacy', $html, 'the page has left the legacy body');
        $this->assertStringContainsString('<h1 class="phead__title">Accounts receivable</h1>', $html);
        $this->assertStringContainsString('<title>Accounts receivable', $html);
    }

    public function test_the_header_search_opens_the_palette_and_the_nav_foot_holds_the_version(): void
    {
        $this->actingAs($this->userWith());

        $html = $this->get(route('dashboard'))->assertOk()->getContent();

        $this->assertStringContainsString('class="header__search" aria-label="Search products, orders, SKUs" data-search>', $html);
        $this->assertStringContainsString('x-on:ui:search.document="openPalette()"', $html);
        $this->assertStringNotContainsString('x-search-trigger', $html);
        $this->assertMatchesRegularExpression('#<div class="nav__foot">\s*<p class="bl-version">#', $html);
    }

    public function test_the_sidebar_shows_the_uploaded_logo_and_the_shipped_logo_without_one(): void
    {
        $user = $this->userWith();

        $plain = $this->actingAs($user)->get(route('dashboard'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('#<img class="nav__logo" src="[^"]*brand/ventasync[^"]*" (?:srcset="[^"]*" )?width="\d+" height="\d+" alt="VentaSync">#', $plain);
        $this->assertStringNotContainsString('class="nav__mark"', $plain);

        \App\Models\Setting::singleton()->update(['logo_path' => 'company/mark.png']);
        $this->assertNotNull(AdminShell::logo());

        $logo = $this->actingAs($user)->get(route('dashboard'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('#<img class="nav__logo" src="[^"]*company/mark[^"]*" (?:srcset="[^"]*company/mark[^"]* [\d.]+x" )?width="\d+" height="\d+" alt="VentaSync">#', $logo);
    }

    public function test_the_sign_in_page_is_the_kit_s_auth_pattern(): void
    {
        User::factory()->create();

        $html = $this->get(route('login'))->assertOk()->getContent();

        $this->assertStringContainsString('<body class="auth">', $html);
        $this->assertStringContainsString('<h1 class="auth__title">Sign in</h1>', $html);
        $this->assertMatchesRegularExpression('#<img class="auth__logo" src="[^"]*brand/ventasync[^"]*"#', $html);
        $this->assertStringContainsString('name="_token"', $html);
        foreach (['username', 'password', 'remember'] as $field) {
            $this->assertStringContainsString('name="'.$field.'"', $html);
        }
        $this->assertStringContainsString('href="'.route('password.request').'"', $html);
    }

    public function test_one_copy_and_one_select_all_serve_every_page(): void
    {
        $this->assertFileDoesNotExist(resource_path('js/invoice-copy.js'));

        $found = [];
        $read = 0;
        foreach (array_merge([resource_path('views'), resource_path('js')], File::glob(base_path('extensions/*/views')) ?: [], File::glob(base_path('extensions/*/assets')) ?: []) as $dir) {
            foreach (File::allFiles($dir) as $file) {
                $source = (string) file_get_contents($file->getPathname());
                $read++;
                if (str_contains($source, 'data-copy-target')) {
                    $found[] = $file->getFilename().' uses data-copy-target';
                }
                if (preg_match('/data-copy="\{\{\s*\$(?!modalId)/', $source) === 1) {
                    $found[] = $file->getFilename().' puts the copied text in data-copy';
                }
                if (preg_match('/<(?!input|textarea)\w+[^>]*\bdata-select-all\b/', $source) === 1) {
                    $found[] = $file->getFilename().' puts data-select-all on an element that cannot select';
                }
            }
        }

        $this->assertGreaterThan(100, $read);
        $this->assertSame([], $found);
    }

    public function test_the_retired_scripts_styles_and_kit_parts_stay_gone(): void
    {
        foreach ([
            'resources/js/confirm-modal.js', 'resources/js/nav-progress.js', 'resources/js/hint-place.js',
            'resources/js/field-a11y.js', 'resources/js/legacy-flash.js', 'resources/js/pages/gap-jump.js',
            'resources/js/ui/sortable.js', 'resources/css/components/nav-progress.css', 'resources/css/components/toolbar.css',
            'resources/css/pages/licenses.css', 'resources/css/pages/channel-common.css',
            'resources/views/components/ui/drawer.blade.php', 'resources/views/components/ui/image-field.blade.php',
            'resources/views/components/ui/image-shown.blade.php', 'resources/views/components/ui/sortable.blade.php',
            'resources/views/components/ui/sortable-item.blade.php',
        ] as $path) {
            $this->assertFileDoesNotExist(base_path($path));
        }

        $app = File::get(resource_path('js/app.js'));
        foreach (['confirm-modal', 'nav-progress', 'hint-place', 'field-a11y', 'legacy-flash', 'gap-jump', 'registerMediaPicker'] as $gone) {
            $this->assertStringNotContainsString($gone, $app);
        }

        $kit = File::get(resource_path('js/ui/admin.js'));
        foreach (['[data-access]', 'data-ext-pick', 'data-secret-change', 'data-reveal-for', 'data-reorder-form', 'mountSortables'] as $gone) {
            $this->assertStringNotContainsString($gone, $kit);
        }

        $guard = File::get(resource_path('js/pages/unsaved-guard.js'));
        $this->assertStringContainsString('[data-guard-stale]', $guard);
        $this->assertStringNotContainsString('beforeunload', $guard);
        $this->assertStringNotContainsString('data-guard-leave', $guard);
        $this->assertStringNotContainsString('confirm:accepted', $guard);

        $this->assertStringNotContainsString('.ak-', File::get(resource_path('css/ui/pages.css')));
    }
}

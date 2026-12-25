<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\File;
use Illuminate\Support\ViewErrorBag;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class UiKitTest extends TestCase
{
    use RefreshDatabase;

    private const KIT_FILES = [
        'resources/css/ui',
        'resources/js/ui',
        'resources/views/components/ui',
        'resources/views/layouts/admin',
        'resources/views/layouts/admin.blade.php',
        'resources/views/ui',
    ];

    public function test_a_guest_is_sent_to_sign_in(): void
    {
        $this->get('/admin/ui')->assertRedirect(route('login'));
    }

    public function test_the_specimen_page_renders_every_part_for_a_signed_in_admin(): void
    {
        $user = User::factory()->create(['name' => 'Kit <b>Tester</b>']);

        $response = $this->actingAs($user)->get(route('ui.specimen'));

        $response->assertOk();
        $html = $response->getContent();
        $this->assertStringContainsString('<h1 class="phead__title">UI kit</h1>', $html);
        $this->assertStringContainsString('class="skip" href="#content"', $html);
        $this->assertStringContainsString('data-theme-set="dark"', $html);
        $this->assertStringContainsString('<section class="specimens__pane" data-theme="dark"', $html);
        $this->assertStringContainsString('data-chart', $html);
        $this->assertStringContainsString('data-chart-data', $html);
        $this->assertStringNotContainsString('data-sortable-list', $html);
        $this->assertStringContainsString('class="stat stat--wide stat--link"', $html);
        $this->assertStringContainsString('Page 1 of 10', $html);
        $this->assertStringContainsString('<form method="POST" action="'.route('logout').'">', $html);
        $this->assertStringContainsString('Kit &lt;b&gt;Tester&lt;/b&gt;', $html);
        $this->assertStringNotContainsString('<x-', $html);
        $this->assertStringNotContainsString('—', $html);
        $this->assertStringContainsString('class="nav__logo"', $html);
        $this->assertStringContainsString('class="nav__mark"', $html);
        $this->assertStringContainsString('<span class="sr-only">12 waiting</span>', $html);
        $this->assertStringContainsString('<span aria-hidden="true">99+</span><span class="sr-only">140 waiting</span>', $html);
    }

    public function test_the_brand_draws_the_logo_when_given_and_the_letter_mark_otherwise(): void
    {
        $withLogo = Blade::render('<x-layouts::admin.nav :items="[]" home="/home" :brand="$brand" :logo="$logo" />', ['brand' => 'Shop "One"', 'logo' => '/images/logo.png?v=1&x=2']);

        $this->assertStringContainsString('<img class="nav__logo" src="/images/logo.png?v=1&amp;x=2" alt="Shop &quot;One&quot;">', $withLogo);
        $this->assertStringNotContainsString('nav__plate', $withLogo);
        $this->assertStringNotContainsString('nav__name', $withLogo);
        $this->assertStringNotContainsString('nav__mark', $withLogo);

        foreach (['', null] as $logo) {
            $plain = Blade::render('<x-layouts::admin.nav :items="[]" home="/home" brand="shop" :logo="$logo" />', ['logo' => $logo]);
            $this->assertStringContainsString('<span class="nav__mark" aria-hidden="true">S</span>', $plain);
            $this->assertStringContainsString('<span class="nav__name">shop</span>', $plain);
            $this->assertStringNotContainsString('<img', $plain);
        }
    }

    public function test_a_nav_count_is_capped_labelled_and_hidden_at_zero(): void
    {
        view()->share('errors', new ViewErrorBag);
        $entry = fn (string $key, array $more = []) => ['key' => $key, 'label' => ucfirst($key), 'url' => '/'.$key, 'icon' => null, 'route' => null, 'children' => [], ...$more];
        $items = [
            $entry('orders', ['badge' => 12]),
            $entry('returns', ['badge' => 140, 'badgeLabel' => 'to look at']),
            $entry('none', ['badge' => 0]),
            $entry('blank', ['badge' => null]),
            $entry('plain'),
            $entry('sales', ['url' => null, 'children' => [$entry('quotes', ['badge' => 3]), $entry('drafts', ['badge' => 4]), $entry('paid')]]),
        ];

        $html = Blade::render('<x-layouts::admin.nav :items="$items" home="/" brand="Shop" />', ['items' => $items]);

        $this->assertStringContainsString('<span class="badge badge--count nav__count"><span aria-hidden="true">12</span><span class="sr-only">12 waiting</span></span>', $html);
        $this->assertStringContainsString('<span aria-hidden="true">99+</span><span class="sr-only">140 to look at</span>', $html);
        $this->assertStringContainsString('<span class="sr-only">3 waiting</span>', $html);
        $this->assertStringContainsString('<span class="sr-only">4 waiting</span>', $html);
        $this->assertStringContainsString('<span class="sr-only">7 waiting</span>', $html);
        $this->assertSame(5, substr_count($html, 'badge--count'));
        $this->assertSame(1, preg_match('~>None</span>\s*</a>~', $html));
        $this->assertSame(1, preg_match('~>Blank</span>\s*</a>~', $html));
    }

    public function test_a_hidden_help_tip_takes_no_room_so_a_help_at_the_edge_never_widens_the_page(): void
    {
        $css = (string) file_get_contents(resource_path('css/ui/components.css'));

        $this->assertMatchesRegularExpression('~\.help::after \{\s*content: none;~', $css);
        $this->assertStringContainsString('.help:hover::after, .help:focus-visible::after { content: attr(data-tip);', $css);
        $this->assertStringContainsString('.help.is-quiet::after { content: none; }', $css);
    }

    public function test_a_tree_is_arranged_in_place_and_saved_whole_through_its_order_field(): void
    {
        $js = (string) file_get_contents(resource_path('js/ui/admin.js'));

        $this->assertStringContainsString("all('[data-tree]').forEach(function (root) {", $js);
        $this->assertStringContainsString("doc.getElementById(root.getAttribute('data-tree'))", $js);
        $this->assertStringContainsString("all('tr[data-tree-id]', host)", $js);
        $this->assertStringContainsString("ev.target.closest('[data-tree-handle]')", $js);
        $this->assertStringContainsString("ev.target.closest('[data-tree-move]')", $js);
        $this->assertStringContainsString("{ ArrowUp: 'up', ArrowDown: 'down', ArrowRight: 'in', ArrowLeft: 'out' }", $js);
        $this->assertStringContainsString("order.push([parseInt(id, 10), d]);", $js);
        $this->assertStringContainsString("field.value = JSON.stringify(sync());", $js);
        $this->assertStringContainsString("field.dispatchEvent(new Event('input', { bubbles: true }));", $js);
        $this->assertStringContainsString("tr.querySelector('[data-tree-path]')", $js);
        $this->assertStringContainsString("tr.querySelector('[data-tree-children]')", $js);
        $this->assertStringNotContainsString('data-reorder-form', $js, 'no page draws a flat list to drag');
        $this->assertStringNotContainsString('data-place', $js, 'the old drop-into-a-parent post is gone');

        $css = (string) file_get_contents(resource_path('css/ui/pages.css'));
        $this->assertStringContainsString('[data-tree] { position: relative; }', $css);
        $this->assertStringContainsString('[data-tree-path][hidden] { display: none; }', $css);
        $this->assertStringContainsString('.tree-handle {', $css);
        $this->assertStringContainsString('touch-action: none;', $css);
        $this->assertStringContainsString('.tree-drop {', $css);
        $this->assertStringContainsString('@media (pointer: coarse) { .tree-handle { width: var(--hit-touch); height: var(--hit-touch); } }', $css);
    }

    public function test_a_nav_group_folds_with_a_slide_and_a_closed_one_is_inert(): void
    {
        view()->share('errors', new ViewErrorBag);
        $entry = fn (string $key, array $more = []) => ['key' => $key, 'label' => ucfirst($key), 'url' => '/'.$key, 'icon' => null, 'route' => null, 'children' => [], ...$more];
        $items = [
            $entry('sales', ['url' => null, 'children' => [$entry('orders')]]),
            $entry('catalog', ['url' => null, 'children' => [$entry('products')]]),
        ];

        $html = Blade::render('<x-layouts::admin.nav-items :items="$items" active="orders" :trail="$trail" />', ['items' => $items, 'trail' => ['sales']]);

        $this->assertMatchesRegularExpression('~aria-controls="nav-sales" data-nav-toggle>.*?</button>\s*<div class="nav__fold" id="nav-sales"><ul class="nav__sub">~s', $html);
        $this->assertMatchesRegularExpression('~aria-controls="nav-catalog" data-nav-toggle>.*?</button>\s*<div class="nav__fold" id="nav-catalog" inert><ul class="nav__sub">~s', $html);
        $this->assertStringNotContainsString(' hidden', $html);

        $shell = (string) file_get_contents(resource_path('css/ui/shell.css'));
        $this->assertStringContainsString('.nav__link[aria-expanded="true"] + .nav__fold { grid-template-rows: 1fr; }', $shell);
        $this->assertStringContainsString('.nav.is-ready .nav__fold { transition: grid-template-rows var(--motion-base) var(--ease); }', $shell);

        $js = (string) file_get_contents(resource_path('js/ui/admin.js'));
        $this->assertStringContainsString("n.classList.add('is-ready')", $js);
        $this->assertStringContainsString('sub.inert = true', $js);
    }

    public function test_the_header_search_dispatches_ui_search_and_stays_on_a_phone(): void
    {
        $user = User::factory()->create();
        $html = $this->actingAs($user)->get(route('ui.specimen'))->assertOk()->getContent();

        $this->assertStringContainsString('<button type="button" class="header__search" aria-label="Search everything" data-search>', $html);
        $this->assertStringContainsString('<kbd class="header__search-hint">Ctrl K</kbd>', $html);
        $this->assertStringContainsString("doc.dispatchEvent(new CustomEvent('ui:search'))", File::get(base_path('resources/js/ui/admin.js')));

        $shell = File::get(base_path('resources/css/ui/shell.css'));
        $this->assertMatchesRegularExpression('/@media \(max-width: 639px\) \{\s*\.header__search \{[^}]*width: var\(--hit-touch\)/', $shell, 'on a phone it is an icon button, never hidden');
        $this->assertStringNotContainsString('.header__search { display: none', $shell);

        $plain = Blade::render('<x-layouts::admin title="T" :nav="[]" :search="null" :user="$user">Body</x-layouts::admin>', ['user' => $user]);
        $this->assertStringNotContainsString('header__search', $plain, 'no search prop, no button');
    }

    public function test_the_nav_foot_is_drawn_only_when_given(): void
    {
        $html = Blade::render('<x-layouts::admin.nav :items="[]" home="/" brand="Shop" :foot="$foot" />', ['foot' => new \Illuminate\Support\HtmlString('<p>Version 1.0.0 <a href="/notes">Notes &amp; more</a></p>')]);
        $this->assertStringContainsString('<div class="nav__foot"><p>Version 1.0.0 <a href="/notes">Notes &amp; more</a></p></div>', $html);

        foreach ([null, ''] as $foot) {
            $this->assertStringNotContainsString('nav__foot', Blade::render('<x-layouts::admin.nav :items="[]" home="/" brand="Shop" :foot="$foot" />', ['foot' => $foot]));
        }

        $page = $this->actingAs(User::factory()->create())->get(route('ui.specimen'))->getContent();
        $this->assertStringContainsString('<div class="nav__foot">', $page);
    }

    public function test_a_page_can_name_the_document_without_a_page_header(): void
    {
        view()->share('errors', new ViewErrorBag);
        $user = User::factory()->create();

        $bare = Blade::render('<x-layouts::admin title="Orders" :header="false" :user="$user">Body</x-layouts::admin>', ['user' => $user]);
        $this->assertStringContainsString('<title>Orders</title>', $bare);
        $this->assertStringNotContainsString('class="phead', $bare);
        $this->assertStringContainsString('Body', $bare);

        $drawn = Blade::render('<x-layouts::admin title="Orders" :user="$user">Body</x-layouts::admin>', ['user' => $user]);
        $this->assertStringContainsString('<h1 class="phead__title">Orders</h1>', $drawn);
    }

    public function test_the_confirm_leaves_an_element_inside_data_confirm_own_alone(): void
    {
        $js = File::get(base_path('resources/js/ui/admin.js'));

        $this->assertStringContainsString("asker.closest('[data-confirm-own]')) return;", $js);
    }

    public function test_the_change_password_form_names_the_account_for_a_password_manager(): void
    {
        view()->share('errors', new ViewErrorBag);
        $user = User::factory()->create(['email' => 'kit@example.com']);

        $html = Blade::render('<x-layouts::admin.account :user="$user" password-url="/password" />', ['user' => $user]);

        $this->assertMatchesRegularExpression('/<input type="text" value="[^"]+" autocomplete="username" aria-hidden="true" tabindex="-1" hidden>/', $html);
        $this->assertStringNotContainsString('name="username"', $html, 'the field is never sent');
    }

    public function test_the_sign_in_brand_row_sits_above_the_card(): void
    {
        $pages = File::get(base_path('resources/css/ui/pages.css'));

        foreach (['.auth__brand {', '.auth__logo {', '.auth__name {'] as $rule) {
            $this->assertStringContainsString($rule, $pages);
        }
        $this->assertMatchesRegularExpression('/\.auth__main \{[^}]*flex-direction: column/', $pages);

        $page = $this->actingAs(User::factory()->create())->get(route('ui.specimen'))->getContent();
        $this->assertStringContainsString('<div class="auth__brand">', $page);
    }

    /** @return array<string, array{0: string}> */
    public static function parts(): array
    {
        return [
            'badge' => ['<x-ui.badge>Draft</x-ui.badge>'],
            'badge, count' => ['<x-ui.badge state="count">12</x-ui.badge>'],
            'banner' => ['<x-ui.banner>Saved.</x-ui.banner>'],
            'bulk-bar' => ['<x-ui.bulk-bar />'],
            'button' => ['<x-ui.button>Save</x-ui.button>'],
            'chart' => ['<x-ui.chart caption="Sales" :labels="[\'Mon\']" :series="[[\'label\' => \'Sales\', \'values\' => [3]]]" />'],
            'chart, empty' => ['<x-ui.chart caption="Sales" />'],
            'checkbox' => ['<x-ui.checkbox label="Pick" />'],
            'chip' => ['<x-ui.chip label="Bea Santos" />'],
            'chip, removable' => ['<x-ui.chip label="Bea Santos" remove="Remove Bea Santos" strong />'],
            'confirm' => ['<x-ui.confirm />'],
            'empty' => ['<x-ui.empty title="Nothing yet" />'],
            'field' => ['<x-ui.field for="f">Control</x-ui.field>'],
            'flash' => ['<x-ui.flash />'],
            'form' => ['<x-ui.form id="f">Fields</x-ui.form>'],
            'icon' => ['<x-ui.icon name="check" />'],
            'input' => ['<x-ui.input name="name" />'],
            'menu-item' => ['<x-ui.menu-item>Edit</x-ui.menu-item>'],
            'modal' => ['<x-ui.modal id="m" title="Title">Body</x-ui.modal>'],
            'permission-matrix' => ['<x-ui.permission-matrix :sections="[[\'id\' => \'s\', \'label\' => \'Sales\', \'rows\' => [[\'key\' => \'orders\', \'label\' => \'Orders\', \'level\' => \'read\', \'writable\' => true]]]]" />'],
            'permission-set-all' => ['<x-ui.permission-set-all target="ug-all" label="Set all" />'],
            'page-size-kept' => ['<x-ui.page-size-kept :default="20" />'],
            'row-menu' => ['<x-ui.row-menu label="Actions" />'],
            'save-actions' => ['<x-ui.save-actions form="f" />'],
            'search-menu' => ['<x-ui.search-menu id="people" />'],
            'select' => ['<x-ui.select name="s" />'],
            'settings-sheet' => ['<x-ui.settings-sheet title="Mail server">Rows</x-ui.settings-sheet>'],
            'settings-shell' => ['<x-ui.settings-shell>Pane</x-ui.settings-shell>'],
            'stat-tile' => ['<x-ui.stat-tile label="Sales" />'],
            'switch' => ['<x-ui.switch name="on" label="On" />'],
            'table' => ['<x-ui.table caption="Rows"><x-slot:head><tr><th>A</th></tr></x-slot:head></x-ui.table>'],
            'toast' => ['<x-ui.toast>Done.</x-ui.toast>'],
        ];
    }

    #[DataProvider('parts')]
    public function test_every_kit_part_renders_with_minimal_props(string $tag): void
    {
        view()->share('errors', new ViewErrorBag);

        $html = Blade::render($tag);

        if (! str_contains($tag, 'page-size-kept')) {
            $this->assertNotSame('', trim($html));
        }
        $this->assertStringNotContainsString('<x-', $html);
    }

    public function test_the_pager_renders_from_a_paginator(): void
    {
        view()->share('errors', new ViewErrorBag);
        $html = Blade::render('<x-ui.pager :paginator="$p" />', ['p' => new LengthAwarePaginator([1, 2], 45, 20, 1, ['path' => '/items'])]);

        $this->assertStringContainsString('Page 1 of 3', $html);
        $this->assertStringContainsString('name="per_page"', $html);
    }

    public function test_a_grouped_table_holds_one_tbody_per_group_and_the_group_checkbox_in_its_head_row(): void
    {
        view()->share('errors', new ViewErrorBag);
        $html = Blade::render(<<<'BLADE'
            <x-ui.table grouped phone="cards" caption="Orders">
                <x-slot:bulk><x-ui.bulk-bar>Print</x-ui.bulk-bar></x-slot:bulk>
                <x-slot:head><tr><th><span class="th-check"><label class="checkcell"><x-ui.checkbox bare label="Select every order" data-all-check /></label><span>Products</span></span></th><th>Total</th></tr></x-slot:head>
                @foreach ([1, 2] as $g)
                    <tbody class="tgroup"><tr class="tgroup__head"><td colspan="2"><div class="tgroup__bar"><div class="tgroup__lead"><label class="checkcell"><x-ui.checkbox bare label="Select" name="ids[]" :value="$g" data-row-check /></label><span class="tgroup__title">G{{ $g }}</span></div></div></td></tr>
                    <tr><td>Line</td><td class="tgroup__span" rowspan="1" data-label="Total">9</td></tr></tbody>
                @endforeach
            </x-ui.table>
            BLADE);

        $this->assertStringContainsString('class="table table--phone-cards table--grouped"', $html);
        $this->assertStringContainsString('data-bulk-scope', $html);
        $this->assertSame(2, substr_count($html, '<tbody class="tgroup">'));
        $this->assertSame(2, substr_count($html, '<tbody'));
        $this->assertSame(1, substr_count($html, 'aria-label="Select every order"'));
        $this->assertSame(2, substr_count($html, 'name="ids[]"'));
        $this->assertMatchesRegularExpression('/<tr class="tgroup__head">.*?data-row-check.*?G1/s', $html);
    }

    public function test_a_grouped_table_works_without_any_checkbox(): void
    {
        view()->share('errors', new ViewErrorBag);
        $html = Blade::render(<<<'BLADE'
            <x-ui.table grouped phone="cards" caption="Orders">
                <x-slot:head><tr><th>Products</th><th>Total</th></tr></x-slot:head>
                <tbody class="tgroup"><tr class="tgroup__head"><td colspan="2"><div class="tgroup__bar"><div class="tgroup__lead"><span class="tgroup__title">G1</span></div></div></td></tr>
                <tr><td>Line</td><td class="tgroup__span" rowspan="1" data-label="Total">9</td></tr></tbody>
            </x-ui.table>
            BLADE);

        $this->assertStringContainsString('class="table table--phone-cards table--grouped"', $html);
        $this->assertStringNotContainsString('data-bulk-scope', $html);
        $this->assertStringNotContainsString('checkbox', $html);
        $this->assertSame(1, substr_count($html, '<tbody'));
        $this->assertStringContainsString('<tr class="tgroup__head">', $html);
    }

    public function test_a_table_that_is_not_grouped_keeps_its_one_tbody_and_row_hover(): void
    {
        view()->share('errors', new ViewErrorBag);
        $html = Blade::render('<x-ui.table caption="Rows"><x-slot:head><tr><th>A</th></tr></x-slot:head><tr><td>1</td></tr></x-ui.table>');

        $this->assertStringContainsString('<table class="table table--rows table--phone-columns">', $html);
        $this->assertStringContainsString('<tbody><tr><td>1</td></tr></tbody>', $html);
    }

    public function test_the_settings_shell_draws_the_groups_and_the_current_row_and_no_row_out(): void
    {
        view()->share('errors', new ViewErrorBag);
        $groups = [
            ['label' => 'Store', 'items' => [
                ['key' => 'general', 'label' => 'General', 'line' => 'Store details.', 'icon' => 'home', 'keywords' => ['name', 'address'], 'url' => '/settings/general', 'current' => true],
                ['key' => 'mail', 'label' => 'Email', 'line' => 'The mail server.', 'icon' => 'inbox', 'keywords' => 'smtp', 'url' => '/settings/mail'],
            ]],
            ['label' => 'Set elsewhere', 'items' => [
                ['key' => 'payments', 'label' => 'Payments', 'line' => 'Methods.', 'icon' => 'wallet', 'keywords' => [], 'url' => '/extensions/payments', 'elsewhere' => 'In Extensions'],
            ]],
        ];

        $html = Blade::render('<x-ui.settings-shell :groups="$groups" list-url="/settings" heading="General" line="Store details.">Pane</x-ui.settings-shell>', ['groups' => $groups]);

        $this->assertStringContainsString('set-shell--pane', $html);
        $this->assertStringContainsString('<a class="set-shell__back" href="/settings">', $html);
        $this->assertStringContainsString('<h1 class="phead__title">General</h1>', $html);
        $this->assertMatchesRegularExpression('~href="/settings/general"\s+class="set-row is-active"\s+aria-current="page"~', $html);
        $this->assertStringContainsString('data-keywords="name address"', $html);
        $this->assertStringContainsString('data-keywords="smtp"', $html);
        $this->assertMatchesRegularExpression('~href="/extensions/payments"\s+class="set-row"~', $html);
        $this->assertStringNotContainsString('set-row--out', $html);
        $this->assertStringNotContainsString('In Extensions', $html);
        $this->assertStringContainsString('data-group="Set elsewhere"', $html);
        $this->assertStringContainsString('role="listbox"', $html);

        $landing = Blade::render('<x-ui.settings-shell :groups="$groups" list-url="/settings" landing>Pane</x-ui.settings-shell>', ['groups' => $groups]);
        $this->assertStringContainsString('set-shell--landing', $landing);
    }

    public function test_every_kit_part_has_a_test(): void
    {
        $tested = array_merge(array_keys(self::parts()), ['pager']);
        foreach (File::files(resource_path('views/components/ui')) as $file) {
            $this->assertContains($file->getBasename('.blade.php'), $tested, $file->getFilename().' has no render test');
        }
    }

    public function test_no_view_or_kit_file_draws_a_save_bar(): void
    {
        $this->assertFileDoesNotExist(resource_path('views/components/ui/savebar.blade.php'));

        $roots = array_merge(self::KIT_FILES, ['resources/views', 'resources/css', 'resources/js'], array_map(
            fn (string $dir) => str_replace(base_path().'/', '', $dir),
            File::glob(base_path('extensions/*/views')) ?: [],
        ));
        $found = [];
        $read = 0;
        foreach (array_unique($roots) as $path) {
            $this->assertFileExists(base_path($path));
            $files = is_dir(base_path($path)) ? File::allFiles(base_path($path)) : [new \SplFileInfo(base_path($path))];
            foreach ($files as $file) {
                $source = (string) file_get_contents($file->getPathname());
                $read++;
                foreach (['/savebar/', '/Unsaved changes/'] as $pattern) {
                    if ($pattern === '/Unsaved changes/' && str_ends_with($file->getPathname(), 'resources/js/pages/unsaved-guard.js')) {
                        continue;
                    }
                    if (preg_match($pattern, $source) === 1) {
                        $found[] = str_replace(base_path().'/', '', $file->getPathname()).' matches '.$pattern;
                    }
                }
            }
        }

        $this->assertGreaterThan(100, $read);
        $this->assertSame([], $found);
    }

    public function test_no_kit_file_names_this_app_or_its_parts(): void
    {
        $found = [];
        foreach (self::KIT_FILES as $path) {
            $files = is_dir(base_path($path)) ? File::allFiles(base_path($path)) : [new \SplFileInfo(base_path($path))];
            $this->assertNotEmpty($files, $path);
            foreach ($files as $file) {
                $name = $file->getPathname();
                if (str_ends_with($name, '/accent.css') || str_ends_with($name, '/accent-ventacart.css')) {
                    continue;
                }
                $source = file_get_contents($name);
                foreach (['/ventasync/i', '/ventacart/i', '/inventory/i', '/(?<![>\w])route\(/', '/config\(\'(?!app\.name)/', '/App\\\\(?!Support\\\\Media)/', '/\x{2014}/u'] as $pattern) {
                    if (preg_match($pattern, $source) === 1) {
                        $found[] = str_replace(base_path().'/', '', $name).' matches '.$pattern;
                    }
                }
            }
        }

        $this->assertSame([], $found);
    }
}

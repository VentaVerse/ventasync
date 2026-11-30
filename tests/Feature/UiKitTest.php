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
        $this->assertStringContainsString('data-sortable-list', $html);
        $this->assertStringContainsString('class="stat stat--wide stat--link"', $html);
        $this->assertStringContainsString('Page 1 of 10', $html);
        $this->assertStringContainsString('<form method="POST" action="'.route('logout').'">', $html);
        $this->assertStringContainsString('Kit &lt;b&gt;Tester&lt;/b&gt;', $html);
        $this->assertStringNotContainsString('<x-', $html);
        $this->assertStringNotContainsString('—', $html);
    }

    /** @return array<string, array{0: string}> */
    public static function parts(): array
    {
        return [
            'badge' => ['<x-ui.badge>Draft</x-ui.badge>'],
            'banner' => ['<x-ui.banner>Saved.</x-ui.banner>'],
            'bulk-bar' => ['<x-ui.bulk-bar />'],
            'button' => ['<x-ui.button>Save</x-ui.button>'],
            'chart' => ['<x-ui.chart caption="Sales" :labels="[\'Mon\']" :series="[[\'label\' => \'Sales\', \'values\' => [3]]]" />'],
            'chart, empty' => ['<x-ui.chart caption="Sales" />'],
            'checkbox' => ['<x-ui.checkbox label="Pick" />'],
            'confirm' => ['<x-ui.confirm />'],
            'drawer' => ['<x-ui.drawer id="d" title="Order">Body</x-ui.drawer>'],
            'empty' => ['<x-ui.empty title="Nothing yet" />'],
            'field' => ['<x-ui.field for="f">Control</x-ui.field>'],
            'flash' => ['<x-ui.flash />'],
            'form' => ['<x-ui.form id="f">Fields</x-ui.form>'],
            'icon' => ['<x-ui.icon name="check" />'],
            'image-field' => ['<x-ui.image-field name="image" label="Image" />'],
            'image-shown' => ['<x-ui.image-shown />'],
            'input' => ['<x-ui.input name="name" />'],
            'menu-item' => ['<x-ui.menu-item>Edit</x-ui.menu-item>'],
            'modal' => ['<x-ui.modal id="m" title="Title">Body</x-ui.modal>'],
            'page-size-kept' => ['<x-ui.page-size-kept :default="20" />'],
            'row-menu' => ['<x-ui.row-menu label="Actions" />'],
            'save-actions' => ['<x-ui.save-actions form="f" />'],
            'savebar' => ['<x-ui.savebar form="f" />'],
            'select' => ['<x-ui.select name="s" />'],
            'sortable' => ['<x-ui.sortable label="Items"><x-ui.sortable-item id="1" name="One">One</x-ui.sortable-item></x-ui.sortable>'],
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

    public function test_every_kit_part_has_a_test(): void
    {
        $tested = array_merge(array_keys(self::parts()), ['pager', 'sortable-item']);
        foreach (File::files(resource_path('views/components/ui')) as $file) {
            $this->assertContains($file->getBasename('.blade.php'), $tested, $file->getFilename().' has no render test');
        }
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
                foreach (['/ventasync/i', '/\bInventory\b/', '/inventory::/', '/(?<![>\w])route\(/', '/config\(\'(?!app\.name)/', '/App\\\\(?!Support\\\\Media)/', '/\x{2014}/u'] as $pattern) {
                    if (preg_match($pattern, $source) === 1) {
                        $found[] = str_replace(base_path().'/', '', $name).' matches '.$pattern;
                    }
                }
            }
        }

        $this->assertSame([], $found);
    }
}

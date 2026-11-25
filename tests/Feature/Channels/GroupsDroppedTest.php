<?php

namespace Tests\Feature\Channels;

use App\Extensions\ExtensionData;
use App\Models\Admin\Permission;
use App\Models\Admin\UserGroup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class GroupsDroppedTest extends TestCase
{
    use RefreshDatabase;

    private const CHANNELS = ['shopee', 'lazada', 'tiktok', 'ventacart', 'pedallion', 'woocommerce', 'magento', 'opencart'];

    private const WITH_ATTRIBUTES = ['shopee', 'lazada', 'tiktok'];

    private const RETIRED_NAMES = [
        'ProductGroup',
        'ListingTemplate',
        'TemplateFields',
        'TemplateApply',
        'TemplateFill',
        'ListingGroup',
        'OneGroupRule',
        'ChannelProductStatus',
        'GroupMove',
        'Listings\\Templates',
    ];

    public function test_group_and_template_tables_are_gone_after_migrate(): void
    {
        $left = [];
        foreach (self::CHANNELS as $ch) {
            $tables = ["ch_{$ch}_product_group_products", "ch_{$ch}_product_groups"];
            if ($ch !== 'opencart') {
                $tables[] = "ch_{$ch}_listing_templates";
            }
            if (in_array($ch, self::WITH_ATTRIBUTES, true)) {
                $tables[] = "ch_{$ch}_listing_template_attributes";
            }
            foreach ($tables as $table) {
                if (Schema::hasTable($table)) {
                    $left[] = $table;
                }
            }
            $this->assertTrue(Schema::hasTable("ch_{$ch}_listings"), "ch_{$ch}_listings is missing, so the channel's migrations did not run");
        }

        $this->assertSame([], $left, 'These tables are still there: ' . implode(', ', $left));
    }

    public function test_each_channel_drops_its_own_tables_in_its_own_file(): void
    {
        foreach (self::CHANNELS as $ch) {
            $path = base_path("extensions/{$ch}/migrations/2026_11_26_000001_{$ch}_drop_product_groups_and_listing_templates.php");
            $this->assertFileExists($path);
            $source = (string) file_get_contents($path);
            foreach (array_diff(self::CHANNELS, [$ch]) as $other) {
                $this->assertStringNotContainsString("ch_{$other}_", $source, "{$ch}'s drop names {$other}'s tables");
            }
            $this->assertStringContainsString('hasTable', $source);
            $this->assertSame($ch !== 'opencart', str_contains($source, 'listing_templates'), "{$ch} drop file and its template tables disagree");
        }

        $this->assertFileDoesNotExist(base_path('database/migrations/2026_11_26_000001_remove_product_group_permission_grants.php'));
        foreach (self::CHANNELS as $ch) {
            $path = base_path("extensions/{$ch}/migrations/2026_11_26_000002_{$ch}_remove_group_and_template_grants.php");
            $this->assertFileExists($path);
            $source = (string) file_get_contents($path);
            foreach (array_diff(self::CHANNELS, [$ch]) as $other) {
                $this->assertStringNotContainsString("_{$other}/", $source, "{$ch}'s grant file names {$other}'s keys");
            }
        }
    }

    public function test_deleting_a_channels_data_runs_its_migrations_back_through_the_drop(): void
    {
        foreach (['tiktok', 'pedallion'] as $ch) {
            try {
                ExtensionData::delete($ch);
                $this->assertFalse(Schema::hasTable("ch_{$ch}_listings"), "{$ch}'s reset did not reach its first migration");
                $this->assertFalse(Schema::hasTable("ch_{$ch}_product_groups"), "{$ch}'s reset left the recreated group table");
                $this->assertSame(0, DB::table('migrations')->where('migration', 'like', "%{$ch}%")->count(), "{$ch} still has migrations recorded");
            } finally {
                ExtensionData::migrate($ch);
            }
            $this->assertTrue(Schema::hasTable("ch_{$ch}_listings"));
            $this->assertFalse(Schema::hasTable("ch_{$ch}_product_groups"));
        }
    }

    public function test_the_group_and_template_grants_are_removed_on_every_channel(): void
    {
        $holder = UserGroup::create(['name' => 'Old grants']);
        $retired = [];
        foreach (self::CHANNELS as $ch) {
            foreach (['view', 'manage'] as $tier) {
                foreach (['product_group', 'listing_template'] as $controller) {
                    $retired[] = "{$tier}_{$ch}/{$controller}";
                }
            }
        }
        foreach ($retired as $key) {
            $holder->permissions()->attach(Permission::firstOrCreate(['key' => $key])->id);
        }
        $kept = Permission::firstOrCreate(['key' => 'manage_shopee/listing']);
        $holder->permissions()->attach($kept->id);
        $lookalike = Permission::firstOrCreate(['key' => 'view_shopee/product_group_report']);
        $holder->permissions()->attach($lookalike->id);

        foreach (self::CHANNELS as $ch) {
            $migration = require base_path("extensions/{$ch}/migrations/2026_11_26_000002_{$ch}_remove_group_and_template_grants.php");
            $migration->up();
            $migration->up();
        }

        $this->assertSame(0, DB::table('permissions')->whereIn('key', $retired)->count(), 'a retired permission row is still there');
        $this->assertSame(0, DB::table('user_group_permissions')->whereNotIn('permission_id', DB::table('permissions')->select('id'))->count(), 'a grant points at a deleted permission');
        $this->assertTrue($holder->permissions()->whereKey($kept->id)->exists(), 'the listing grant was removed too');
        $this->assertTrue($holder->permissions()->whereKey($lookalike->id)->exists(), 'a key that only starts like a retired one was removed');
    }

    public function test_no_class_references_product_group(): void
    {
        $files = [];
        foreach (['app', 'extensions'] as $root) {
            $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path($root), \FilesystemIterator::SKIP_DOTS));
            foreach ($iterator as $file) {
                $path = $file->getPathname();
                if (! str_ends_with($path, '.php') || str_contains($path, '/migrations/')) {
                    continue;
                }
                $files[] = $path;
            }
        }
        $this->assertGreaterThan(500, count($files), 'too few source files were found to scan');

        $offenders = [];
        foreach ($files as $path) {
            $this->assertFileExists($path);
            $source = (string) file_get_contents($path);
            foreach (self::RETIRED_NAMES as $name) {
                if (str_contains($source, $name)) {
                    $offenders[] = str_replace(base_path() . '/', '', $path) . ' names ' . $name;
                }
            }
            if (preg_match('/product-groups[.\/]|listing-templates[.\/]|templates\._fields|listing-group-band|listing-template-fill/', $source)) {
                $offenders[] = str_replace(base_path() . '/', '', $path) . ' names a retired view';
            }
        }

        $this->assertSame([], $offenders, implode("\n", $offenders));
    }

    public function test_the_retired_views_and_styles_are_gone(): void
    {
        $paths = [
            'resources/views/channels/product-groups',
            'resources/views/channels/listing-templates',
            'resources/views/partials/listing-group-band.blade.php',
            'resources/views/partials/listing-template-fill.blade.php',
            'resources/css/components/listing-templates.css',
            'resources/css/components/listing-group-band.css',
            'resources/js/pages/template-apply.js',
        ];
        foreach (self::CHANNELS as $ch) {
            $paths[] = "extensions/{$ch}/views/product-groups";
            $paths[] = "extensions/{$ch}/views/templates";
        }
        foreach ($paths as $path) {
            $this->assertFileDoesNotExist(base_path($path));
        }

        $blotter = base_path('resources/css/blotter.css');
        $this->assertFileExists($blotter);
        $this->assertDoesNotMatchRegularExpression('/listing-templates|listing-group-band/', (string) file_get_contents($blotter));
    }
}

<?php

namespace Tests\Feature;

use App\Extensions\ExtensionManager;
use App\Services\PermissionCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ExtensionPermissionHookTest extends TestCase
{
    use RefreshDatabase;

    private function withManifest(string $id, array $manifest): PermissionCatalog
    {
        $manager = $this->app->make(ExtensionManager::class);
        $manifests = $manager->getManifests();
        $manifests[$id] = ['id' => $id] + $manifest;

        $property = new \ReflectionProperty(ExtensionManager::class, 'manifests');
        $property->setValue($manager, $manifests);

        $this->app['router']->getRoutes()->refreshNameLookups();
        $this->app->forgetInstance(PermissionCatalog::class);

        return $this->app->make(PermissionCatalog::class);
    }

    public function test_core_config_names_no_extension(): void
    {
        foreach (config('permission_pages.pages') as $key => $page) {
            $this->assertArrayNotHasKey('extension', $page, $key . ' belongs in its extension.json');

            foreach ($page['controllers'] ?? [] as $controller) {
                $this->assertStringStartsNotWith('Extensions\\', $controller, $key . ' names an extension controller');
            }
        }
    }

    public function test_an_extension_declares_its_own_roots_sections_and_old_names(): void
    {
        Route::middleware('web')->get('/__hook/things', 'Extensions\\zzhook\\Controllers\\ThingController@index')->name('ext.zzhook.things.index');
        Route::middleware('web')->get('/__hook/settings', 'Extensions\\zzhook\\Controllers\\ThingSettingsController@index')->name('ext.zzhook.settings');
        Route::middleware('web')->get('/__hook/extra', 'Extensions\\zzhook\\Controllers\\ExtraController@index')->name('ext.zzhook.extra');

        $catalog = $this->withManifest('zzhook', [
            'name' => 'Hook demo',
            'permissions' => [
                'sections' => ['zzhook' => ['label' => 'Hook demo', 'priority' => 999]],
                'roots' => [
                    ['key' => 'things', 'label' => 'Things', 'section' => 'zzhook', 'route' => 'ext.zzhook.things.index', 'controllers' => ['ThingController']],
                    ['key' => 'thing_settings', 'label' => 'Thing settings', 'section' => 'zzhook', 'route' => 'ext.zzhook.settings', 'controllers' => ['ThingSettingsController']],
                    ['key' => 'settings/extension', 'controllers' => ['ExtraController']],
                ],
                'aliases' => ['old_things' => 'things'],
            ],
        ]);

        $this->assertSame('Things', $catalog->all()['zzhook/things']['label']);
        $this->assertSame('Hook demo', $catalog->all()['zzhook/thing_settings']['section_label']);
        $this->assertContains('manage_zzhook/thing_settings', $catalog->keys());

        $route = fn (string $name) => Route::getRoutes()->getByName($name);
        $this->assertSame('zzhook/things', $catalog->keyForRoute($route('ext.zzhook.things.index'), 'Extensions\\zzhook\\Controllers\\ThingController'));
        $this->assertSame('zzhook/thing_settings', $catalog->keyForRoute($route('ext.zzhook.settings'), 'Extensions\\zzhook\\Controllers\\ThingSettingsController'));
        $this->assertSame('settings/extension', $catalog->keyForRoute($route('ext.zzhook.extra'), 'Extensions\\zzhook\\Controllers\\ExtraController'));

        $this->assertSame('zzhook/things', $catalog->pageFor('manage_zzhook/old_things'));

        $sections = array_column($catalog->sections(), 'id');
        $this->assertSame('settings', end($sections));
        $this->assertContains('zzhook', $sections);
    }

    public function test_an_extension_that_declares_nothing_gets_one_root_of_its_own(): void
    {
        Route::middleware('web')->get('/__plain', 'Extensions\\zzplain\\Controllers\\PlainController@index')->name('ext.zzplain.index');
        Route::middleware('web')->post('/__plain', 'Extensions\\zzplain\\Controllers\\OtherController@store')->name('ext.zzplain.store');

        $catalog = $this->withManifest('zzplain', ['name' => 'Plain demo']);

        $this->assertSame('Plain demo', $catalog->all()['zzplain/all']['label']);
        $this->assertTrue($catalog->isAvailable('zzplain/all'));
        $this->assertSame('zzplain/all', $catalog->keyForRoute(Route::getRoutes()->getByName('ext.zzplain.store'), 'Extensions\\zzplain\\Controllers\\OtherController'));
        $this->assertNotSame(PermissionCatalog::ADMINISTRATOR_ONLY, $catalog->keyForRoute(Route::getRoutes()->getByName('ext.zzplain.index'), 'Extensions\\zzplain\\Controllers\\PlainController'));
    }
}

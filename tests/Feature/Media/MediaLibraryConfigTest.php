<?php

namespace Tests\Feature\Media;

use App\Support\Media\Http\MediaLibraryConfig;
use App\Support\Media\MediaRules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Media\Fixtures\BuildsMediaAccess;
use Tests\Feature\Media\Fixtures\InteractsWithMedia;
use Tests\TestCase;

/** The settings <x-media-library /> prints for the library's script, on the Media library page and elsewhere. */
class MediaLibraryConfigTest extends TestCase
{
    use BuildsMediaAccess;
    use InteractsWithMedia;
    use RefreshDatabase;

    private const ALL = ['media.view', 'media.upload', 'media.edit', 'media.delete'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpMedia();
        Storage::disk('public')->makeDirectory('catalog/demo');
        $this->withoutVite();
    }

    /** @param  list<string>  $keys */
    private function admin(array $keys, string $group)
    {
        return $this->mediaUser(array_map(fn (string $key): string => str_replace('media.', '', $key), $keys));
    }

    /** @return array<string, mixed> */
    private function configIn(string $html): array
    {
        $this->assertSame(1, substr_count($html, 'id="media-library-config"'), 'The settings print once.');
        $this->assertSame(1, preg_match('~<script type="application/json" id="media-library-config">(.*?)</script>~s', $html, $match));

        return json_decode($match[1], true, flags: JSON_THROW_ON_ERROR);
    }

    public function test_the_config_holds_only_what_a_viewer_holds(): void
    {
        $html = $this->actingAs($this->admin(['media.view'], 'Viewers'))->get($this->mediaUrl())->getContent();
        $config = $this->configIn($html);

        $this->assertSame(1, $config['version']);
        $this->assertSame(['view' => true, 'upload' => false, 'edit' => false, 'delete' => false], $config['can']);
        $this->assertSame(['browse', 'tree', 'usage'], array_keys($config['urls']));
        $this->assertSame(route('media.browse'), $config['urls']['browse']);
        $this->assertSame('catalog', $config['root']);
        $this->assertMatchesRegularExpression('~^[A-Za-z0-9]{40}$~', $config['token']);
    }

    public function test_each_permission_adds_its_own_endpoints_and_nothing_else(): void
    {
        $cases = [
            'Uploaders' => [['media.view', 'media.upload'], ['browse', 'tree', 'usage', 'upload', 'import']],
            'Editors' => [['media.view', 'media.edit'], ['browse', 'tree', 'usage', 'folder', 'rename', 'move']],
            'Deleters' => [['media.view', 'media.delete'], ['browse', 'tree', 'usage', 'delete']],
            'Everyone' => [self::ALL, ['browse', 'tree', 'usage', 'upload', 'import', 'folder', 'rename', 'move', 'delete']],
        ];

        foreach ($cases as $group => [$keys, $endpoints]) {
            $config = $this->configIn($this->actingAs($this->admin($keys, $group))->get($this->mediaUrl())->getContent());

            $this->assertSame($endpoints, array_keys($config['urls']), $group);
            foreach (['upload' => 'media.upload', 'edit' => 'media.edit', 'delete' => 'media.delete'] as $ability => $key) {
                $this->assertSame(in_array($key, $keys, true), $config['can'][$ability], "{$group} {$ability}");
            }
        }
    }

    public function test_without_the_view_permission_no_endpoint_is_listed(): void
    {
        $user = $this->admin(['media.upload', 'media.edit', 'media.delete'], 'No view');

        $config = MediaLibraryConfig::for($user);

        $this->assertFalse($config['can']['view']);
        // Printed as {} rather than [], the same shape the script reads for any admin.
        $this->assertStringContainsString('"urls":{}', json_encode($config));
        $this->assertEquals(new \stdClass, $config['urls']);
    }

    public function test_the_limits_come_from_the_media_rules(): void
    {
        $config = MediaLibraryConfig::for($this->admin(['media.view'], 'Viewers'));

        $this->assertSame([
            'maxBytes' => MediaRules::MAX_BYTES,
            'maxSide' => MediaRules::MAX_SIDE,
            'maxFiles' => MediaRules::MAX_FILES,
            'maxPaths' => MediaRules::MAX_MOVE,
            'perPage' => MediaRules::PER_PAGE,
            'pathMax' => MediaRules::PATH_MAX,
            'folderNameMax' => MediaRules::FOLDER_NAME_MAX,
            'folderDepthMax' => MediaRules::FOLDER_DEPTH_MAX,
            'fileNameMax' => MediaRules::FILE_NAME_MAX,
            'searchMax' => MediaRules::FILE_NAME_MAX,
            'accept' => ['jpg', 'jpeg', 'png', 'gif', 'webp'],
            'uploadAccept' => ['jpg', 'jpeg', 'png', 'webp'],
            'videoAccept' => ['mp4', 'mov', 'webm'],
            'videoMaxBytes' => MediaRules::videoMaxBytes(),
            'videoServerLimited' => MediaRules::videoServerLimited(),
        ], $config['limits']);
    }

    public function test_the_video_limit_says_when_the_server_sets_it(): void
    {
        $admin = $this->admin(['media.view'], 'Viewers');
        config(['media.video.max_bytes' => 1024]);
        $config = MediaLibraryConfig::for($admin);
        $this->assertSame([1024, false], [$config['limits']['videoMaxBytes'], $config['limits']['videoServerLimited']]);

        // A cap far above any upload setting: the server's own limit is the one sent.
        config(['media.video.max_bytes' => PHP_INT_MAX]);
        $config = MediaLibraryConfig::for($admin);
        $this->assertSame(MediaRules::videoMaxBytes(), $config['limits']['videoMaxBytes']);
        $this->assertSame(MediaRules::videoMaxBytes() < PHP_INT_MAX, $config['limits']['videoServerLimited']);
    }

    public function test_the_component_prints_once_and_nothing_for_a_guest_or_with_the_routes_off(): void
    {
        $this->assertSame('', trim(Blade::render('<x-media-library />')));

        $this->actingAs($this->admin(['media.view'], 'Viewers'));
        $html = Blade::render('<x-media-library /><x-media-library />');
        $this->configIn($html);

        config(['media.routes.enabled' => false]);
        $this->assertNull(MediaLibraryConfig::for($this->admin(['media.view'], 'Viewers')));
        $this->assertSame('', trim(Blade::render('<x-media-library />')));
    }

    public function test_each_endpoint_needs_the_permission_its_ability_names(): void
    {
        foreach (MediaLibraryConfig::ENDPOINTS as $endpoint => [$name, $ability]) {
            $this->assertNotNull(Route::getRoutes()->getByName($name), $endpoint);
            // An admin with every ability but this one is not offered the endpoint.
            $others = array_values(array_diff(['view', 'upload', 'edit', 'delete'], [str_replace('media.', '', $ability)]));
            $without = MediaLibraryConfig::for($this->mediaUser($others));
            $this->assertObjectNotHasProperty($endpoint, $without['urls'], $endpoint);
        }

        // A new folder is an edit of the library's arrangement, not an upload.
        $uploader = MediaLibraryConfig::for($this->admin(['media.view', 'media.upload'], 'Uploaders'));
        $editor = MediaLibraryConfig::for($this->admin(['media.view', 'media.edit'], 'Editors'));
        $this->assertObjectNotHasProperty('folder', $uploader['urls']);
        $this->assertSame(route('media.folders'), $editor['urls']->folder);
    }

    public function test_the_settings_block_cannot_close_its_script(): void
    {
        // The root is printed as given, so it carries the payload into the block.
        config(['media.root' => 'cat</script><b>x']);
        $this->actingAs($this->admin(['media.view'], 'Viewers'));

        $html = Blade::render('<x-media-library />');

        // The built script, when there is one, prints before the block; from the block on, its own
        // closing tag is the only one.
        $this->assertSame(1, substr_count(substr($html, (int) strpos($html, 'id="media-library-config"')), '</script>'));
        $this->assertStringNotContainsString('<b>', $html);
        $this->assertStringContainsString('"root":"cat\\u003C\\/script\\u003E\\u003Cb\\u003Ex"', $html);
        $this->assertSame('cat</script><b>x', $this->configIn($html)['root']);
    }

    public function test_the_page_says_when_the_script_is_not_built_rather_than_loading_for_good(): void
    {
        $public = sys_get_temp_dir().'/media-page-'.bin2hex(random_bytes(4));
        mkdir($public.'/build', 0777, true);
        $this->app->usePublicPath($public);
        $viewer = $this->admin(['media.view'], 'Viewers');

        try {
            file_put_contents($public.'/build/manifest.json', '{}');
            $html = $this->actingAs($viewer)->get($this->mediaUrl())->assertOk()->getContent();
            $this->assertStringContainsString('data-media-unbuilt>The media library\'s script is not built. Run the asset build (npm run build), then reload this page.</p>', $html);
            $this->assertStringNotContainsString('Loading the media library.', $html);

            $entries = [];
            foreach (MediaLibraryConfig::ASSETS as $entry) {
                $entries[$entry] = ['file' => 'assets/'.basename($entry), 'src' => $entry, 'isEntry' => true];
            }
            file_put_contents($public.'/build/manifest.json', json_encode($entries));
            $html = $this->actingAs($viewer)->get($this->mediaUrl())->assertOk()->getContent();
            $this->assertStringContainsString('data-media-status>Loading the media library.</p>', $html);
            $this->assertStringContainsString('<noscript><p class="media-host__status">The media library needs JavaScript.', $html);
            $this->assertStringNotContainsString('data-media-unbuilt', $html);
        } finally {
            @unlink($public.'/build/manifest.json');
            @rmdir($public.'/build');
            @rmdir($public);
        }
    }

    public function test_an_asset_prints_only_once_the_dev_server_or_the_build_serves_it(): void
    {
        // A public folder of its own, so the checkout's real build does not decide the answer.
        $public = sys_get_temp_dir().'/media-assets-'.bin2hex(random_bytes(4));
        mkdir($public.'/build', 0777, true);
        $this->app->usePublicPath($public);

        try {
            // The sources exist, but the build has no entry for them yet: nothing prints.
            file_put_contents($public.'/build/manifest.json', '{}');
            $this->assertSame([], MediaLibraryConfig::assets());

            // The build has them: both print.
            $entries = [];
            foreach (MediaLibraryConfig::ASSETS as $entry) {
                $entries[$entry] = ['file' => 'assets/'.basename($entry), 'src' => $entry, 'isEntry' => true];
            }
            file_put_contents($public.'/build/manifest.json', json_encode($entries));
            $this->assertSame(MediaLibraryConfig::ASSETS, MediaLibraryConfig::assets());

            // The dev server is running: both print, whatever the manifest says.
            file_put_contents($public.'/build/manifest.json', '{}');
            touch($public.'/hot');
            $this->assertSame(MediaLibraryConfig::ASSETS, MediaLibraryConfig::assets());
        } finally {
            @unlink($public.'/hot');
            @unlink($public.'/build/manifest.json');
            @rmdir($public.'/build');
            @rmdir($public);
        }
    }
}

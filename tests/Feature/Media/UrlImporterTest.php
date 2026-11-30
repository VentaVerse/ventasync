<?php

namespace Tests\Feature\Media;

use App\Support\AdminPermissions;
use App\Support\Media\Events\MediaUploaded;
use App\Support\Media\MediaRules;
use App\Models\MediaFile;
use App\Support\Media\Import\PinnedFetcher;
use App\Support\Media\Import\UrlImporter;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Media\Fixtures\BuildsMediaAccess;
use Tests\Feature\Media\Fixtures\Images;
use Tests\Feature\Media\Fixtures\InteractsWithMedia;
use Tests\Feature\Media\Fixtures\MediaUser;
use Tests\Feature\Media\Fixtures\FakeFetcher;
use Tests\TestCase;

class UrlImporterTest extends TestCase
{
    use BuildsMediaAccess;
    use InteractsWithMedia;
    use RefreshDatabase;

    private FakeFetcher $fetcher;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpMedia();
        Storage::disk('public')->makeDirectory('catalog/demo');

        config(['media.routes.enabled' => true]);
        Route::getRoutes()->refreshNameLookups();

        $this->fetcher = new FakeFetcher;
        $this->app->instance(PinnedFetcher::class, $this->fetcher);
        $this->app->forgetInstance(UrlImporter::class);
    }

    private function importer(): UrlImporter
    {
        return app(UrlImporter::class);
    }

    /** @return array<string, list<string>> the refusal's messages, keyed by field */
    private function refusal(Closure $call): array
    {
        try {
            $call();
        } catch (ValidationException $e) {
            return $e->errors();
        }

        $this->fail('The import was not refused.');
    }

    private function assertRefusedOnUrl(string $url): void
    {
        $errors = $this->refusal(fn () => $this->importer()->import($url, 'catalog/demo'));

        $this->assertArrayHasKey('url', $errors, "{$url} was refused on another field.");
        $this->assertSame([], $this->fetcher->pinnedTo, "{$url} reached the transfer.");
        $this->assertSame(0, MediaFile::query()->count());
    }

    /** @return array<string, array{string, string}> [address as answered, address as written in a URL] */
    public static function forbiddenAddresses(): array
    {
        return [
            'loopback' => ['127.0.0.1', '127.0.0.1'],
            'private' => ['10.0.0.5', '10.0.0.5'],
            'private 172' => ['172.16.0.1', '172.16.0.1'],
            'private 192' => ['192.168.1.1', '192.168.1.1'],
            'cloud metadata' => ['169.254.169.254', '169.254.169.254'],
            'shared address space' => ['100.64.0.1', '100.64.0.1'],
            'unspecified' => ['0.0.0.0', '0.0.0.0'],
            'multicast' => ['224.0.0.1', '224.0.0.1'],
            'reserved' => ['240.0.0.1', '240.0.0.1'],
            'broadcast' => ['255.255.255.255', '255.255.255.255'],
            'ipv6 loopback' => ['::1', '[::1]'],
            'ipv6 unspecified' => ['::', '[::]'],
            'ipv4-mapped loopback' => ['::ffff:127.0.0.1', '[::ffff:127.0.0.1]'],
            'ipv4-mapped loopback in hex' => ['::ffff:7f00:1', '[::ffff:7f00:1]'],
            'ipv4-mapped cloud metadata' => ['::ffff:169.254.169.254', '[::ffff:169.254.169.254]'],
            'ipv4-mapped shared address space' => ['::ffff:100.64.0.1', '[::ffff:100.64.0.1]'],
            'ipv4-compatible loopback' => ['::127.0.0.1', '[::127.0.0.1]'],
            'nat64 loopback' => ['64:ff9b::7f00:1', '[64:ff9b::7f00:1]'],
            'unique local' => ['fd00::1', '[fd00::1]'],
            'ipv6 link-local' => ['fe80::1', '[fe80::1]'],
            'ipv6 multicast' => ['ff02::1', '[ff02::1]'],
            'documentation' => ['2001:db8::1', '[2001:db8::1]'],
            'ipv4-translated loopback' => ['::ffff:0:7f00:1', '[::ffff:0:7f00:1]'],
            'ipv4-translated private' => ['::ffff:0:a00:5', '[::ffff:0:a00:5]'],
            'local-use nat64' => ['64:ff9b:1::7f00:1', '[64:ff9b:1::7f00:1]'],
            '6to4 relay anycast' => ['192.88.99.1', '192.88.99.1'],
            'ipv6 site-local' => ['fec0::1', '[fec0::1]'],
            'ipv6 documentation 3fff' => ['3fff::1', '[3fff::1]'],
            'segment routing' => ['5f00::1', '[5f00::1]'],
        ];
    }

    #[DataProvider('forbiddenAddresses')]
    public function test_private_and_special_addresses_are_refused(string $address, string $literal): void
    {
        $this->fetcher->answers = [[$address]];
        $this->assertRefusedOnUrl('https://images.example.com/photo.png');
        $this->assertSame(1, $this->fetcher->resolves);

        $this->assertRefusedOnUrl("http://{$literal}/photo.png");
    }

    public function test_every_answer_is_checked_not_only_the_first(): void
    {
        $this->fetcher->answers = [['93.184.216.34', '10.0.0.5']];

        $this->assertRefusedOnUrl('https://images.example.com/photo.png');
    }

    public function test_a_host_with_no_answer_is_refused(): void
    {
        $this->fetcher->answers = [[]];

        $this->assertRefusedOnUrl('https://images.example.com/photo.png');
    }

    public function test_numeric_ipv4_forms_are_refused_without_a_lookup(): void
    {
        foreach (['http://2130706433/', 'http://0x7f.1/', 'http://0x7f000001/', 'http://0177.0.0.1/', 'http://127.1/', 'http://017700000001/', 'http://0.0.0.0/'] as $url) {
            $this->assertRefusedOnUrl($url);
        }

        $this->assertSame(1, $this->fetcher->resolves, 'Only the canonical 0.0.0.0 is a literal to look at.');
    }

    public function test_hosts_curl_could_read_differently_are_refused(): void
    {
        foreach (['http://images.example.com./a.png', 'http://café.example.com/a.png', 'http://images%2eexample.com/a.png', 'http://[fe80::1%25eth0]/a.png'] as $url) {
            $this->assertRefusedOnUrl($url);
        }

        $this->assertSame(0, $this->fetcher->resolves);
    }

    public function test_port_8080_is_refused(): void
    {
        $this->fetcher->answers = [['93.184.216.34']];

        $this->assertRefusedOnUrl('http://images.example.com:8080/photo.png');
        $this->assertRefusedOnUrl('https://images.example.com:22/photo.png');
        $this->assertSame(0, $this->fetcher->resolves);
    }

    public function test_other_schemes_and_user_info_are_refused(): void
    {
        foreach ([
            'ftp://images.example.com/photo.png',
            'file:///etc/passwd',
            'gopher://images.example.com/',
            'dict://images.example.com:11211/',
            '//images.example.com/photo.png',
            'images.example.com/photo.png',
            'https://user@images.example.com/photo.png',
            'https://user:secret@images.example.com/photo.png',
            'https://:secret@images.example.com/photo.png',
            'http://127.0.0.1:80\@93.184.216.34/photo.png',
            "http://images.example.com/photo.png\r\nHost: 127.0.0.1",
        ] as $url) {
            $this->assertRefusedOnUrl($url);
        }

        $this->assertSame(0, $this->fetcher->resolves);
    }

    public function test_a_redirect_is_refused(): void
    {
        $this->fetcher->answers = [['93.184.216.34']];
        $this->fetcher->status = 302;
        $this->fetcher->body = Images::png(4, 4);

        $errors = $this->refusal(fn () => $this->importer()->import('https://images.example.com/photo.png', 'catalog/demo'));

        $this->assertArrayHasKey('url', $errors);
        $this->assertSame(0, MediaFile::query()->count());
    }

    public function test_a_status_other_than_200_is_refused(): void
    {
        foreach ([204, 304, 404, 500] as $status) {
            $this->fetcher->answers = [['93.184.216.34']];
            $this->fetcher->status = $status;
            $this->fetcher->body = Images::png(4, 4);

            $errors = $this->refusal(fn () => $this->importer()->import('https://images.example.com/photo.png', 'catalog/demo'));
            $this->assertArrayHasKey('url', $errors, "Status {$status} was not refused.");
        }

        $this->assertSame(0, MediaFile::query()->count());
    }

    public function test_rebinding_never_reaches_the_second_answer(): void
    {
        $this->fetcher->answers = [['93.184.216.34'], ['127.0.0.1']];
        $this->fetcher->body = Images::png(4, 4);

        $this->importer()->import('https://images.example.com/photo.png', 'catalog/demo');

        $this->assertSame(1, $this->fetcher->resolves);
        $this->assertSame(['93.184.216.34'], $this->fetcher->pinnedTo);
    }

    public function test_the_transfer_is_pinned_to_the_first_checked_address(): void
    {
        $this->fetcher->answers = [['93.184.216.34', '2606:4700::1']];
        $this->fetcher->body = Images::png(4, 4);

        $this->importer()->import('https://images.example.com/photo.png', 'catalog/demo');

        $this->assertSame(['93.184.216.34'], $this->fetcher->pinnedTo);
    }

    public function test_a_6_mb_stream_is_cut_and_refused(): void
    {
        $this->fetcher->answers = [['93.184.216.34']];
        $this->fetcher->body = Images::png(4, 4).str_repeat("\0", 6 * 1024 * 1024);

        $errors = $this->refusal(fn () => $this->importer()->import('https://images.example.com/photo.png', 'catalog/demo'));

        $this->assertArrayHasKey('url', $errors);
        $this->assertLessThan(intdiv(strlen($this->fetcher->body), 65536), $this->fetcher->chunksSent, 'The stream was read to the end.');
        $this->assertLessThanOrEqual(MediaRules::MAX_BYTES + 1, $this->fetcher->bufferedBytes);
        $this->assertSame(0, MediaFile::query()->count());
    }

    public function test_a_body_of_exactly_5_mb_is_read_whole(): void
    {
        $this->fetcher->answers = [['93.184.216.34']];
        $this->fetcher->body = str_repeat("\0", MediaRules::MAX_BYTES);

        $errors = $this->refusal(fn () => $this->importer()->import('https://images.example.com/photo.png', 'catalog/demo'));

        // Not cut: it reaches the content check, which refuses it as not a picture.
        $this->assertSame(['That address did not return a JPG, PNG or WebP image.'], $errors['url']);
        $this->assertSame(MediaRules::MAX_BYTES, $this->fetcher->bufferedBytes);
    }

    public function test_html_sent_as_image_png_is_refused(): void
    {
        $this->fetcher->answers = [['93.184.216.34']];
        $this->fetcher->contentType = 'image/png';
        $this->fetcher->body = '<html><body><script>alert(1)</script></body></html>';

        $errors = $this->refusal(fn () => $this->importer()->import('https://images.example.com/photo.png', 'catalog/demo'));

        $this->assertSame(['url' => ['That address did not return a JPG, PNG or WebP image.']], $errors);
        $this->assertSame([], Storage::disk('public')->files('catalog/demo'));
    }

    public function test_a_gif_is_refused_with_the_same_message(): void
    {
        $image = imagecreatetruecolor(4, 4);
        ob_start();
        imagegif($image);
        $this->fetcher->answers = [['93.184.216.34']];
        $this->fetcher->body = (string) ob_get_clean();
        $this->fetcher->contentType = 'image/gif';

        $errors = $this->refusal(fn () => $this->importer()->import('https://images.example.com/photo.gif', 'catalog/demo'));

        $this->assertSame(['That address did not return a JPG, PNG or WebP image.'], $errors['url']);
    }

    public function test_a_png_sent_as_text_plain_is_stored_as_png(): void
    {
        $seen = [];
        Event::listen(MediaUploaded::class, function (MediaUploaded $event) use (&$seen) {
            $seen[] = [$event->paths, $event->source, $event->userName];
        });
        $this->fetcher->answers = [['93.184.216.34']];
        $this->fetcher->contentType = 'text/plain';
        $this->fetcher->body = Images::png(8, 6);

        $path = $this->importer()->import('https://images.example.com/files/photo.php?x=1', 'catalog/demo', MediaUser::make());

        $this->assertSame('catalog/demo/photo.png', $path);
        Storage::disk('public')->assertExists('catalog/demo/photo.png');
        $this->assertSame([[['catalog/demo/photo.png'], 'import', 'Juan Dela Cruz']], $seen);
        $row = MediaFile::query()->where('path', $path)->firstOrFail();
        $this->assertSame([8, 6, 'image/png'], [$row->width, $row->height, $row->mime]);
    }

    public function test_an_imported_jpeg_loses_its_location_but_keeps_its_orientation(): void
    {
        $this->fetcher->answers = [['93.184.216.34']];
        $this->fetcher->body = Images::jpegWithMetadata();

        $path = $this->importer()->import('https://images.example.com/phone.jpg', 'catalog/demo');

        $exif = exif_read_data(Storage::disk('public')->path($path));
        $this->assertSame(6, $exif['Orientation'] ?? null);
        $this->assertArrayNotHasKey('GPSLatitudeRef', $exif);
        $this->assertStringNotContainsString('DemoCam', Storage::disk('public')->get($path));
    }

    public function test_a_url_without_a_file_name_is_stored_as_image(): void
    {
        $this->fetcher->answers = [['93.184.216.34']];
        $this->fetcher->body = Images::jpeg(4, 4);

        $this->assertSame('catalog/demo/image.jpg', $this->importer()->import('https://images.example.com/', 'catalog/demo'));
    }

    public function test_a_picture_too_large_on_a_side_is_refused_on_the_url(): void
    {
        $this->fetcher->answers = [['93.184.216.34']];
        $this->fetcher->body = Images::png(6001, 1);

        $errors = $this->refusal(fn () => $this->importer()->import('https://images.example.com/wide.png', 'catalog/demo'));

        $this->assertSame(['url' => ['wide is larger than 6,000 pixels on a side.']], $errors);
    }

    public function test_the_curl_request_is_pinned_and_never_reads_headers(): void
    {
        $fetcher = new class extends PinnedFetcher
        {
            /** @return array<int, mixed> */
            public function optionsFor(string $url, string $host, int $port, string $ip): array
            {
                return $this->options($url, $host, $port, $ip);
            }

            public function feed(string $chunk): bool
            {
                return $this->receive($chunk);
            }
        };

        $options = $fetcher->optionsFor('https://images.example.com/photo.png', 'images.example.com', 443, '93.184.216.34');
        $this->assertSame(['images.example.com:443:93.184.216.34'], $options[CURLOPT_RESOLVE]);
        $this->assertFalse($options[CURLOPT_FOLLOWLOCATION]);
        $this->assertSame(0, $options[CURLOPT_MAXREDIRS]);
        $this->assertSame(CURLPROTO_HTTP | CURLPROTO_HTTPS, $options[CURLOPT_REDIR_PROTOCOLS]);
        $this->assertSame(CURLPROTO_HTTP | CURLPROTO_HTTPS, $options[CURLOPT_PROTOCOLS]);
        $this->assertSame(10, $options[CURLOPT_TIMEOUT]);
        $this->assertLessThanOrEqual(10, $options[CURLOPT_CONNECTTIMEOUT]);
        $this->assertSame('', $options[CURLOPT_PROXY]);
        $this->assertArrayNotHasKey(CURLOPT_HEADERFUNCTION, $options);
        $this->assertArrayNotHasKey(CURLOPT_HEADER, $options);

        $v6 = $fetcher->optionsFor('https://images.example.com/photo.png', 'images.example.com', 443, '2606:4700::1');
        $this->assertSame(['images.example.com:443:[2606:4700::1]'], $v6[CURLOPT_RESOLVE]);

        // The write callback reports a short write once the cap is passed, which makes curl stop.
        $write = $options[CURLOPT_WRITEFUNCTION];
        $handle = curl_init();
        $this->assertSame(4, $write($handle, 'abcd'));
        $this->assertNotSame(MediaRules::MAX_BYTES, $write($handle, str_repeat('x', MediaRules::MAX_BYTES)));
        $this->assertFalse($fetcher->feed('more'));
    }

    public function test_a_literal_resolves_to_itself_without_a_lookup(): void
    {
        $fetcher = new class extends PinnedFetcher
        {
            /** @return list<string> */
            public function lookUp(string $host): array
            {
                return $this->resolve($host);
            }
        };

        $this->assertSame(['93.184.216.34'], $fetcher->lookUp('93.184.216.34'));
        $this->assertSame(['2606:4700::1'], $fetcher->lookUp('[2606:4700::1]'));
    }

    public function test_the_route_imports_into_a_folder(): void
    {
        $this->actingAs($this->userWithKeys(['media.upload']));
        $this->fetcher->answers = [['93.184.216.34']];
        $this->fetcher->body = Images::webp(5, 5);

        $this->postJson('/admin/media/import', ['url' => 'https://images.example.com/a/Front.webp', 'folder' => 'catalog/demo'])
            ->assertOk()
            ->assertJsonPath('path', 'catalog/demo/Front.webp')
            ->assertJsonPath('files.0.path', 'catalog/demo/Front.webp')
            ->assertJsonPath('files.0.usedBy', ['total' => 0, 'label' => null]);

        $this->fetcher->answers = [['10.0.0.5']];
        $this->postJson('/admin/media/import', ['url' => 'https://images.example.com/b.png', 'folder' => 'catalog/demo'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('url');

        $this->fetcher->answers = [['93.184.216.34']];
        $this->postJson('/admin/media/import', ['url' => 'https://images.example.com/c.png', 'folder' => 'catalog/missing'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('folder');
    }

    public function test_the_route_needs_a_user_the_upload_key_and_the_limiter(): void
    {
        $this->postJson('/admin/media/import', ['url' => 'https://images.example.com/a.png', 'folder' => 'catalog/demo'])
            ->assertUnauthorized();

        $route = Route::getRoutes()->getByName('media.import');
        $this->assertNotNull($route);
        $this->assertSame('admin/media/import', $route->uri());
        $this->assertSame(['POST'], $route->methods());
        $this->assertContains('throttle:media-imports', $route->gatherMiddleware());
        $this->assertContains('admin.session.cap', $route->gatherMiddleware());
        $this->assertSame('media.upload', $this->app->make(AdminPermissions::class)->requirementFor('media.import', 'POST'));
        $this->assertSame(0, $this->fetcher->resolves);
    }

    public function test_a_user_without_the_key_is_refused_with_403(): void
    {
        $this->fetcher->answers = [['93.184.216.34']];
        $this->fetcher->body = Images::png(4, 4);

        foreach ([$this->userWithKeys([], 'Pedro Reyes'), $this->userWithKeys(['media.view', 'media.edit', 'media.delete'])] as $user) {
            $this->actingAs($user)
                ->postJson('/admin/media/import', ['url' => 'https://images.example.com/a.png', 'folder' => 'catalog/demo'])
                ->assertForbidden()
                ->assertJsonPath('message', 'You do not have permission to do this. Ask a super admin for access.');
        }

        $this->assertSame(0, $this->fetcher->resolves);
        $this->assertSame(0, MediaFile::query()->count());
    }

    public function test_the_import_is_always_bound(): void
    {
        $this->assertTrue($this->app->bound(UrlImporter::class));
        $this->assertTrue($this->app->bound(PinnedFetcher::class));
        $this->assertTrue(Route::has('media.import'));
    }
}

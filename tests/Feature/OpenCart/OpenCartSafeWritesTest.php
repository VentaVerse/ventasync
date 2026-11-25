<?php

namespace Tests\Feature\OpenCart;

use App\Extensions\ExtensionManager;
use App\Models\Admin\Permission;
use App\Models\Admin\UserGroup;
use App\Models\MarketplaceReview;
use App\Models\User;
use Extensions\OpenCart\Models\OpenCartListingLink;
use Extensions\OpenCart\Models\OpenCartStore;
use Extensions\OpenCart\Services\OpenCart\OpenCartClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OpenCartSafeWritesTest extends TestCase
{
    use RefreshDatabase;

    private const MODULE = 'extensions/opencart/upload-this-to-opencart/catalog';

    private OpenCartStore $store;

    private array $sent = [];

    private array $answers = [];

    protected function setUp(): void
    {
        parent::setUp();
        $manager = $this->app->make(ExtensionManager::class);
        $manager->install('opencart');
        $manager->enable('opencart');
        $this->app->register(\Extensions\OpenCart\OpenCartExtension::class);
        $this->app['router']->getRoutes()->refreshNameLookups();
        $this->artisan('permissions:sync-catalog');
        $this->store = OpenCartStore::query()->create(['store_name' => 'Gear Shop', 'enabled' => true, 'base_url' => 'https://oc.test', 'api_key' => 'k']);

        Http::preventStrayRequests();
        Http::fake(function (HttpRequest $request) {
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
            $this->sent[] = ['route' => (string) ($query['route'] ?? ''), 'body' => $request->data()];

            if (isset($this->answers[$query['route'] ?? ''])) {
                return Http::response($this->answers[$query['route']]);
            }

            return match ($query['route'] ?? '') {
                'api/erp/review_create' => Http::response(['success' => true, 'data' => ['review_id' => 77]]),
                default => Http::response(['error' => 'Gateway timeout'], 504),
            };
        });
    }

    private function routes(string $route): array
    {
        return array_values(array_filter($this->sent, fn ($s) => $s['route'] === $route));
    }

    public function test_a_product_create_is_sent_once_even_when_it_fails(): void
    {
        $client = new OpenCartClient($this->store);

        $this->assertFalse($client->createProduct(['name' => 'Strap', 'sku' => 'S-1'])['ok']);
        $this->assertCount(1, $this->routes('api/erp/product_create'), 'a create that timed out may have landed, so it is never sent again');

        $client->updateProduct(5, ['quantity' => 1]);
        $this->assertCount(2, $this->routes('api/erp/product_update'), 'an update is safe to repeat and keeps its retries');
    }

    public function test_an_error_that_arrives_as_a_list_is_recorded_as_its_text(): void
    {
        $this->assertSame('Name is too long', OpenCartClient::errorText(['name' => ['', 'Name is too long']], 'x'));
        $this->assertSame('x', OpenCartClient::errorText([], 'x'));
        $this->assertSame('Plain', OpenCartClient::errorText(' Plain ', 'x'));

        $pid = (int) DB::table('products')->insertGetId([
            'sku' => 'ER-1', 'quantity' => 4, 'price' => 10, 'status' => 1, 'image' => '',
            'weight' => 0, 'length' => 0, 'width' => 0, 'height' => 0, 'date_added' => now(), 'date_modified' => now(),
        ]);
        OpenCartListingLink::create(['store_id' => $this->store->id, 'opencart_product_id' => 55, 'product_id' => $pid]);
        \Extensions\OpenCart\Models\OpenCartListing::query()->create(['store_id' => $this->store->id, 'product_id' => $pid]);
        $this->answers['api/erp/product_bulk_update'] = ['success' => true, 'data' => [['product_id' => 55, 'success' => false, 'error' => ['quantity' => ['Quantity is locked']]]]];

        (new \Extensions\OpenCart\Services\OpenCart\OpenCartProductPush(new OpenCartClient($this->store), $this->store))->pushQuantities([$pid]);

        $this->assertStringContainsString('Quantity is locked', (string) \Extensions\OpenCart\Models\OpenCartListing::query()->where('product_id', $pid)->value('last_push_error'));
    }

    public function test_a_review_goes_to_opencart_as_plain_text(): void
    {
        $group = UserGroup::create(['name' => 'Review desk']);
        $group->permissions()->attach(Permission::whereIn('key', ['view_opencart/review', 'manage_opencart/review'])->pluck('id')->all());
        $user = User::factory()->create(['user_group_id' => $group->id]);
        $pid = (int) DB::table('products')->insertGetId([
            'sku' => 'RV-1', 'quantity' => 1, 'price' => 10, 'status' => 1, 'image' => '',
            'weight' => 0, 'length' => 0, 'width' => 0, 'height' => 0, 'date_added' => now(), 'date_modified' => now(),
        ]);
        OpenCartListingLink::create(['store_id' => $this->store->id, 'opencart_product_id' => 55, 'product_id' => $pid]);
        $review = MarketplaceReview::create([
            'channel' => 'shopee', 'channel_review_id' => 'RV-9', 'product_id' => $pid, 'rating' => 5,
            'author' => '<b>Ana</b> &lt;script&gt;', 'comment' => 'Great <img src=x onerror=alert(1)>strap &lt;script&gt;alert(1)&lt;/script&gt;',
            'reviewed_at' => now(), 'opencart_sync_status' => 'pending', 'ventacart_sync_status' => 'pending',
        ]);

        $this->actingAs($user)->post(route('ext.opencart.reviews.push', $review->id))->assertSessionHas('status');

        $body = $this->routes('api/erp/review_create')[0]['body'];
        $this->assertSame('Ana', $body['author']);
        $this->assertSame('Great strap alert(1)', $body['text']);
        $this->assertStringNotContainsString('<', $body['author'] . $body['text']);
    }

    public function test_the_module_escapes_plain_text_and_the_review_lookup(): void
    {
        $db = $this->runModel(function ($model) {
            $model->createReview([
                'product_id' => 5, 'rating' => 4, 'author' => '<b>Ana</b>', 'text' => 'Nice "strap" <script>',
                'platform' => 'tiktok_shop', 'platform_review_id' => '12%3--><b>',
            ]);
        });

        $lookup = collect($db->queries)->first(fn ($q) => str_contains($q, 'LIKE'));
        $this->assertStringContainsString('tiktok\\\\_shop:123--b]', $lookup, 'an underscore in the marker is matched as itself');
        $this->assertStringNotContainsString('%3', $lookup);
        $insert = collect($db->queries)->first(fn ($q) => str_contains($q, 'INSERT INTO oc_review'));
        $this->assertStringContainsString('&lt;b&gt;Ana&lt;/b&gt;', $insert);
        $this->assertStringContainsString('<!--[tiktok_shop:123--b]--> Nice &quot;strap&quot; &lt;script&gt;', $insert, 'the marker carries no tag and the text is escaped');
        $this->assertStringNotContainsString('<script>', $insert);

        $db = $this->runModel(fn ($model) => $model->updateProduct(9, [
            'name' => 'Tom & Jerry <i>', 'description' => '<p>Bold</p>', 'meta_title' => '"T"', 'meta_description' => "<a href='x'>", 'tag' => '<tag>',
        ]));
        $update = collect($db->queries)->first(fn ($q) => str_contains($q, 'product_description SET'));
        $this->assertStringContainsString("name = 'Tom &amp; Jerry &lt;i&gt;'", $update);
        $this->assertStringContainsString("description = '<p>Bold</p>'", $update, 'the description stays HTML');
        $this->assertStringContainsString("meta_title = '&quot;T&quot;'", $update);
        $this->assertStringContainsString("meta_description = '&lt;a href=&#039;x&#039;&gt;'", $update);
        $this->assertStringContainsString("tag = '&lt;tag&gt;'", $update);
    }

    public function test_the_module_trusts_only_the_connecting_address_and_never_echoes_an_exception(): void
    {
        $path = base_path(self::MODULE . '/controller/api/erp.php');
        $this->assertFileExists($path);
        $source = (string) file_get_contents($path);

        $this->assertStringNotContainsString('HTTP_X_FORWARDED_FOR', $source);
        $this->assertStringContainsString("'HTTP/1.1 403 Forbidden'", $source);
        $this->assertDoesNotMatchRegularExpression('/sendJson\([^;]*getMessage\(\)/', $source);
        $this->assertStringContainsString("const ERP_MODULE_VERSION = '2.0.0';", $source);
    }

    private function runModel(callable $run): object
    {
        if (! class_exists('Model', false)) {
            require base_path('tests/fixtures/opencart/model-stub.php');
        }
        if (! defined('DB_PREFIX')) {
            define('DB_PREFIX', 'oc_');
        }
        if (! class_exists('ModelApiErp', false)) {
            $path = base_path(self::MODULE . '/model/api/erp.php');
            $this->assertFileExists($path);
            require $path;
        }

        $db = new class
        {
            public array $queries = [];

            public function escape($value): string
            {
                return addslashes((string) $value);
            }

            public function query($sql): object
            {
                $this->queries[] = $sql;
                $found = str_contains($sql, 'SELECT product_id FROM') || str_contains($sql, 'SELECT product_id, ');

                return (object) ['num_rows' => $found ? 1 : 0, 'row' => $found ? ['product_id' => 5] : [], 'rows' => []];
            }

            public function getLastId(): int
            {
                return 1;
            }

            public function countAffected(): int
            {
                return 1;
            }
        };
        $model = new \ModelApiErp();
        $model->db = $db;
        $model->config = new class
        {
            public function get($key)
            {
                return 1;
            }
        };
        $run($model);

        return $db;
    }
}

<?php

namespace Tests\Feature;

use App\Support\SecretMask;
use Extensions\Lazada\Controllers\LazadaController;
use Extensions\Lazada\Models\LazadaStore;
use Extensions\Lazada\Services\Lazada\LazadaClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ChannelCallbackSecretsTest extends TestCase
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
    }

    public function test_the_mask_hides_tokens_secrets_and_signatures_at_any_depth(): void
    {
        $masked = SecretMask::redact([
            'ok' => true,
            'body' => [
                'access_token' => 'at-1',
                'refresh_token' => 'rt-1',
                'data' => ['app_secret' => 's', 'sign' => 'x', 'expires_in' => 60],
                'code' => '0',
                'message' => 'fine',
            ],
        ]);

        $this->assertSame(SecretMask::HIDDEN, $masked['body']['access_token']);
        $this->assertSame(SecretMask::HIDDEN, $masked['body']['refresh_token']);
        $this->assertSame(SecretMask::HIDDEN, $masked['body']['data']['app_secret']);
        $this->assertSame(SecretMask::HIDDEN, $masked['body']['data']['sign']);
        $this->assertSame(60, $masked['body']['data']['expires_in']);
        $this->assertSame('0', $masked['body']['code'], "Lazada's own error code stays readable");
        $this->assertSame('fine', $masked['body']['message']);
        $this->assertSame('abcd…', SecretMask::code('abcdefgh'));
        $this->assertNull(SecretMask::code(''));
    }

    public function test_the_lazada_connect_page_never_prints_the_tokens_or_the_whole_code(): void
    {
        $store = LazadaStore::create([
            'mode' => 'live',
            'store_name' => 'Gearshipper',
            'region' => 'ph',
            'app_key' => 'ak',
            'app_secret' => 'as',
        ]);

        $this->app->instance(LazadaClient::class, new class extends LazadaClient {
            public function __construct() {}
            public function sign(string $apiPath, array $params, string $appSecret): string { return 'sig'; }
            public function post(string $region, string $apiPath, array $params, string $mode = 'live'): array
            {
                return ['ok' => true, 'status' => 200, 'body' => [
                    'access_token' => 'granted-access-token-value',
                    'refresh_token' => 'granted-refresh-token-value',
                    'expires_in' => 172800,
                    'refresh_expires_in' => 12960000,
                ]];
            }
        });

        $state = LazadaController::oauthStateToken($store->id, false);
        $page = $this->get(route('lazada.callback', ['code' => 'one-time-code-value', 'state' => $state]))->assertOk();

        $page->assertDontSee('granted-access-token-value');
        $page->assertDontSee('granted-refresh-token-value');
        $page->assertDontSee('one-time-code-value');
        $page->assertSee(SecretMask::HIDDEN);
        $this->assertSame('granted-access-token-value', decrypt($store->fresh()->access_token), 'the tokens are still saved');
    }
}

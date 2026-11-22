<?php

namespace Tests\Feature;

use App\Channels\ChannelRegistry;
use App\Channels\Listings\CategoryTree;
use App\Extensions\ExtensionManager;
use App\Models\Admin\Permission;
use App\Models\Admin\UserGroup;
use App\Models\User;
use Extensions\Magento\MagentoExtension;
use Extensions\Magento\Models\MagentoCategory;
use Extensions\Magento\Models\MagentoStore;
use Extensions\Magento\Services\Magento\MagentoCategorySync;
use Extensions\Magento\Services\Magento\MagentoClient;
use Extensions\Magento\Services\Magento\MagentoOAuth;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MagentoConnectionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $manager = $this->app->make(ExtensionManager::class);
        $manager->install('magento');
        $manager->enable('magento');
        $this->app->register(MagentoExtension::class);
        $this->app['router']->getRoutes()->refreshNameLookups();
    }

    private function store(array $overrides = []): MagentoStore
    {
        $store = MagentoStore::create(array_merge([
            'store_name' => 'Gear Depot',
            'base_url' => 'https://shop.magento.test',
            'store_code' => 'default',
            'consumer_key' => 'ck-one',
            'enabled' => true,
        ], $overrides));
        $store->consumer_secret = 'cs-one';
        $store->access_token = 'at-one';
        $store->access_token_secret = 'ats-one';
        $store->save();

        return $store->fresh();
    }

    private function manager(): User
    {
        $group = UserGroup::create(['name' => 'Magento Managers']);
        $group->permissions()->attach(Permission::whereIn('key', ['view_magento/settings', 'manage_magento/settings', 'view_magento/dashboard'])->pluck('id')->all());

        return User::factory()->create(['user_group_id' => $group->id]);
    }

    public function test_the_three_secrets_are_encrypted_at_rest_and_all_four_values_are_needed(): void
    {
        $store = $this->store();
        $raw = DB::table('ch_magento_stores')->find($store->id);

        foreach (['consumer_secret' => 'cs-one', 'access_token' => 'at-one', 'access_token_secret' => 'ats-one'] as $column => $plain) {
            $this->assertNotSame($plain, $raw->{$column}, "{$column} must not be stored in the clear");
            $this->assertSame($plain, $store->{$column});
        }
        $this->assertTrue($store->isConnected());

        $store->access_token_secret = null;
        $this->assertFalse($store->isConnected(), 'a store missing the token secret cannot sign a request');
    }

    public function test_every_request_is_signed_with_oauth_and_search_keys_are_signed_flat(): void
    {
        Http::fake(['*' => Http::response(['items' => [], 'total_count' => 0])]);
        $store = $this->store();

        MagentoClient::forStore($store)->get('products', MagentoClient::search([['updated_at', '2026-11-01 00:00:00', 'gteq']], 2));

        Http::assertSent(function (Request $request) {
            $auth = $request->header('Authorization')[0] ?? '';
            $this->assertStringStartsWith('OAuth ', $auth);
            $this->assertStringContainsString('oauth_signature_method="HMAC-SHA256"', $auth);
            $this->assertStringContainsString('oauth_token="at-one"', $auth);
            $this->assertStringStartsWith('https://shop.magento.test/rest/default/V1/products?', $request->url());
            $this->assertStringContainsString(rawurlencode('searchCriteria[currentPage]') . '=2', $request->url());

            return true;
        });
    }

    public function test_the_signature_matches_a_hand_built_base_string(): void
    {
        $url = 'https://shop.magento.test/rest/default/V1/products';
        $query = ['searchCriteria' => ['pageSize' => 5]];
        $header = MagentoOAuth::header('GET', $url, $query, 'ck', 'cs', 'tok', 'tsec', 'nonce1', 1700000000);

        $base = 'GET&' . rawurlencode($url) . '&' . rawurlencode(implode('&', [
            'oauth_consumer_key=ck', 'oauth_nonce=nonce1', 'oauth_signature_method=HMAC-SHA256',
            'oauth_timestamp=1700000000', 'oauth_token=tok', 'oauth_version=1.0',
            rawurlencode('searchCriteria[pageSize]') . '=5',
        ]));
        $expected = base64_encode(hash_hmac('sha256', $base, 'cs&tsec', true));

        $this->assertStringContainsString('oauth_signature="' . rawurlencode($expected) . '"', $header);
    }

    public function test_check_connection_reads_the_store_view_and_currency(): void
    {
        Http::fake([
            '*/rest/default/V1/store/storeConfigs' => Http::response([['id' => 1, 'code' => 'default', 'website_id' => 1, 'base_currency_code' => 'PHP']]),
            '*/magento_version' => Http::response('Magento/2.4 (Community)'),
        ]);
        $store = $this->store();

        $this->actingAs($this->manager())
            ->postJson(route('ext.magento.test', ['store' => $store->id]))
            ->assertOk()
            ->assertJson(['ok' => true, 'currency' => 'PHP', 'website_id' => 1]);

        $store->refresh();
        $this->assertSame('PHP', $store->currency);
        $this->assertSame(1, $store->website_id);
        $this->assertSame('Magento/2.4 (Community)', $store->magento_version);
    }

    public function test_check_connection_forgets_the_kept_weight_unit(): void
    {
        Http::fake([
            '*/rest/default/V1/store/storeConfigs' => Http::response([['id' => 1, 'code' => 'default', 'website_id' => 1, 'base_currency_code' => 'PHP', 'weight_unit' => 'lbs']]),
            '*/magento_version' => Http::response('Magento/2.4 (Community)'),
        ]);
        $store = $this->store();
        \Illuminate\Support\Facades\Cache::put('magento.weight_unit.' . $store->id, 'kgs', now()->addDay());

        $this->actingAs($this->manager())->postJson(route('ext.magento.test', ['store' => $store->id]))->assertOk();

        $this->assertSame('lbs', $store->fresh()->weightUnit());
    }

    public function test_the_check_connection_step_and_facts_are_marked_for_the_page_to_update(): void
    {
        $store = $this->store();

        $page = $this->actingAs($this->manager())->get(route('ext.magento.settings.show', ['store' => $store->id]))->assertOk();

        $page->assertSee('data-flow-step="connected"', false)
            ->assertSee('data-flow-state="connected"', false)
            ->assertSee('data-test-fact="magento_version"', false)
            ->assertSee('data-test-fact="currency"', false);
        $script = (string) file_get_contents(resource_path('js/pages/store-settings.js'));
        $this->assertStringContainsString("querySelectorAll('[data-test-fact]')", $script);
    }

    public function test_refused_keys_are_said_in_words(): void
    {
        Http::fake(['*' => Http::response(['message' => 'The signature is invalid. Verify and try again.'], 401)]);

        $r = MagentoClient::forStore($this->store())->ping();

        $this->assertFalse($r['ok']);
        $this->assertStringContainsString('refuses the keys', $r['message']);
        $this->assertStringContainsString('Integration is active', $r['message']);
    }

    public function test_categories_are_read_under_the_store_views_root_at_any_level(): void
    {
        Http::fake([
            '*/V1/store/storeViews' => Http::response([['id' => 1, 'code' => 'default', 'store_group_id' => 1]]),
            '*/V1/store/storeGroups' => Http::response([['id' => 1, 'root_category_id' => 2]]),
            '*/V1/categories/list*' => Http::response(['total_count' => 5, 'items' => [
                ['id' => 1, 'parent_id' => 0, 'name' => 'Root Catalog', 'path' => '1'],
                ['id' => 2, 'parent_id' => 1, 'name' => 'Default Category', 'path' => '1/2'],
                ['id' => 3, 'parent_id' => 2, 'name' => 'Guitars', 'path' => '1/2/3'],
                ['id' => 4, 'parent_id' => 3, 'name' => 'Guitar Effects', 'path' => '1/2/3/4', 'custom_attributes' => [['attribute_code' => 'url_key', 'value' => 'guitar-effects']]],
                ['id' => 5, 'parent_id' => 4, 'name' => 'Delay', 'path' => '1/2/3/4/5'],
                ['id' => 10, 'parent_id' => 9, 'name' => 'Another Store Root Child', 'path' => '1/9/10'],
            ]]),
        ]);
        $store = $this->store();

        $r = app(MagentoCategorySync::class)->run($store);

        $this->assertSame(3, $r['fetched']);
        $rows = MagentoCategory::query()->withoutGlobalScopes()->where('store_id', $store->id)->pluck('parent_id', 'magento_category_id')->all();
        $this->assertSame([3 => 0, 4 => 3, 5 => 4], $rows, 'only this store view root\'s categories, with its children at the top');
        $this->assertSame(['Guitars', 'Guitar Effects', 'Delay'], array_column(CategoryTree::path('magento', $store->id, 5), 'name'));
        $this->assertTrue(CategoryTree::anyLevel('magento'), 'Magento accepts a product in a parent category');
    }

    public function test_the_channel_card_offers_add_store_and_is_a_community_extension(): void
    {
        $card = collect($this->app->make(ChannelRegistry::class)->all())->flatMap(fn ($p) => $p->channelCards())->firstWhere('id', 'magento');

        $this->assertNotNull($card);
        $this->assertSame('ext.magento.stores.store', $card->addStore->route);
        $this->assertSame('community', json_decode((string) file_get_contents(base_path('extensions/magento/extension.json')), true)['tier']);
        $this->assertFileExists(base_path('extensions/magento/images/logo.png'));
    }

    public function test_magento_has_no_review_push_and_no_webhooks(): void
    {
        $this->assertFalse($this->app['router']->has('ext.magento.reviews.push'));
        $this->assertNotContains('magento:push-reviews', array_column(\Extensions\Magento\Support\MagentoScheduledJobs::JOBS, 0));
        $this->assertNotInstanceOf(\App\Channels\Contracts\WebhookReceiver::class, $this->app->make(MagentoExtension::class, ['app' => $this->app]));
    }
}

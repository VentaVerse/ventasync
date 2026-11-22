<?php

namespace Tests\Feature;

use App\Extensions\ExtensionManager;
use Extensions\Magento\MagentoExtension;
use Extensions\Magento\Services\Magento\MagentoAnswer;
use Extensions\Magento\Services\Magento\MagentoClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\Support\FakesMagento;
use Tests\TestCase;

class MagentoAnswerTest extends TestCase
{
    use FakesMagento;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $manager = $this->app->make(ExtensionManager::class);
        $manager->install('magento');
        $manager->enable('magento');
        $this->app->register(MagentoExtension::class);
        $this->app['router']->getRoutes()->refreshNameLookups();
        Cache::flush();
    }

    public function test_the_weight_unit_is_read_from_the_store_view_once_and_kept(): void
    {
        $this->fakeMagento();
        $store = $this->magentoStore();
        $this->magentoAnswers['GET store/storeConfigs'] = [['id' => 1, 'code' => 'default', 'website_id' => 1, 'weight_unit' => 'lbs']];

        $this->assertSame('lbs', $store->weightUnit());
        $this->assertSame('lbs', $store->weightUnit());
        $this->assertCount(1, $this->magentoCalls('GET', 'store/storeConfigs'));
    }

    public function test_a_failed_weight_unit_read_says_kilograms_and_is_not_kept(): void
    {
        $this->fakeMagento();
        $store = $this->magentoStore();

        $this->assertSame('kgs', $store->weightUnit());
        $this->magentoAnswers['GET store/storeConfigs'] = [['id' => 1, 'code' => 'default', 'website_id' => 1, 'weight_unit' => 'lbs']];
        $this->assertSame('lbs', $store->weightUnit());
        $this->assertCount(2, $this->magentoCalls('GET', 'store/storeConfigs'));
    }

    public function test_placeholders_are_filled_from_a_list_and_from_named_parameters(): void
    {
        $this->assertSame('The Product with the "TEE-1" SKU doesn\'t exist.', MagentoAnswer::text(['ok' => false, 'status' => 404,
            'body' => ['message' => 'The Product with the "%1" SKU doesn\'t exist.', 'parameters' => ['TEE-1']]]));
        $this->assertSame('Invalid attribute SKU = X.', MagentoAnswer::text(['ok' => false, 'status' => 400,
            'body' => ['message' => 'Invalid attribute %fieldName = %fieldValue.', 'parameters' => ['fieldName' => 'SKU', 'fieldValue' => 'X']]]));
    }

    public function test_every_listed_error_is_said_after_the_message(): void
    {
        $text = MagentoAnswer::text(['ok' => false, 'status' => 400, 'body' => ['message' => 'Bad data.', 'errors' => [['message' => 'Field %1 is required.', 'parameters' => ['name']]]]]);
        $this->assertSame('Bad data.; Field name is required.', $text);
    }

    public function test_a_resource_the_integration_lacks_is_named(): void
    {
        $text = MagentoAnswer::text(['ok' => false, 'status' => 401, 'body' => ['message' => 'The consumer isn\'t authorized to access %resources.', 'parameters' => ['resources' => 'Magento_Catalog::sets']]]);
        $this->assertStringStartsWith('The Integration is not allowed to do this:', $text);
        $this->assertStringContainsString('Magento_Catalog::sets', $text);
        $this->assertStringContainsString('System > Integrations', $text);
    }

    public function test_a_taken_url_key_is_said_in_words(): void
    {
        $text = MagentoAnswer::text(['ok' => false, 'status' => 400, 'body' => ['message' => 'URL key for specified store already exists.']]);
        $this->assertStringContainsString('another product at this web address (URL key)', $text);
    }

    public function test_a_transport_failure_says_its_own_words(): void
    {
        $this->assertSame('Magento could not be reached.', MagentoAnswer::text(['ok' => false, 'status' => 0, 'body' => ['code' => 'transport', 'message' => 'Magento could not be reached.']]));
    }

    public function test_a_404_is_missing_and_a_500_is_not(): void
    {
        $this->assertTrue(MagentoAnswer::isMissing(['ok' => false, 'status' => 404, 'body' => []]));
        $this->assertFalse(MagentoAnswer::isMissing(['ok' => false, 'status' => 500, 'body' => []]));
    }

    public function test_a_missing_website_id_is_read_from_the_store_view_and_saved(): void
    {
        $this->fakeMagento();
        $store = $this->magentoStore(['website_id' => null]);
        $this->magentoAnswers['GET store/storeConfigs'] = [['id' => 1, 'code' => 'default', 'website_id' => 3]];
        $this->assertSame(3, $store->websiteId());
        $this->assertSame(3, $store->fresh()->website_id);
        $this->assertSame(3, $store->websiteId());
        $this->assertCount(1, $this->magentoCalls('GET', 'store/storeConfigs'), 'read once, then the column answers');
    }

    public function test_a_store_view_that_is_not_listed_leaves_the_website_unknown(): void
    {
        $this->fakeMagento();
        $store = $this->magentoStore(['website_id' => null, 'store_code' => 'ph']);
        $this->magentoAnswers['GET store/storeConfigs'] = [['id' => 1, 'code' => 'default', 'website_id' => 1]];
        $this->assertNull($store->websiteId());
    }

    public function test_the_fake_records_scope_path_and_body_and_refuses_strays_with_418(): void
    {
        $this->fakeMagento();
        $store = $this->magentoStore();
        $r = MagentoClient::forStore($store)->put('products/' . MagentoClient::sku('TEE/1'), ['product' => ['sku' => 'TEE/1']], MagentoClient::ALL);
        $this->assertSame(418, $r['status']);
        $this->assertSame('all', $this->magentoCalls('PUT', 'products/TEE%2F1')[0]['scope']);
        $this->assertSame('TEE/1', $this->magentoCalls('PUT', 'products/TEE%2F1')[0]['body']['product']['sku']);
    }

    public function test_a_placeholder_magento_did_not_fill_is_never_shown(): void
    {
        $this->assertSame('Invalid product data.', MagentoAnswer::text(['ok' => false, 'status' => 400, 'body' => ['message' => 'Invalid product data: %1']]));
        $this->assertSame('The attribute value is empty.', MagentoAnswer::text(['ok' => false, 'status' => 400, 'body' => ['message' => 'The "%1" attribute value is empty.']]));
        $this->assertSame('No such entity with sku = TEE-1', MagentoAnswer::text(['ok' => false, 'status' => 400, 'body' => ['message' => 'No such entity with %fieldName = %fieldValue%2', 'parameters' => ['fieldName' => 'sku', 'fieldValue' => 'TEE-1']]]));
        $this->assertSame('Bad data.; Field is required.', MagentoAnswer::text(['ok' => false, 'status' => 400, 'body' => ['message' => 'Bad data.', 'errors' => [['message' => 'Field %1 is required.']]]]));
        $this->assertSame('Take 50% off.', MagentoAnswer::text(['ok' => false, 'status' => 400, 'body' => ['message' => 'Take 50% off.']]));
    }
}

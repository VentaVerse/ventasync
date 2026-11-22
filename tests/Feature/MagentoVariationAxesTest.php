<?php

namespace Tests\Feature;

use App\Extensions\ExtensionManager;
use Extensions\Magento\MagentoExtension;
use Extensions\Magento\Models\MagentoStore;
use Extensions\Magento\Services\Magento\MagentoClient;
use Extensions\Magento\Services\Magento\MagentoVariationAxes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\Support\FakesMagento;
use Tests\TestCase;

class MagentoVariationAxesTest extends TestCase
{
    use FakesMagento;
    use RefreshDatabase;

    private MagentoStore $store;

    protected function setUp(): void
    {
        parent::setUp();

        $manager = $this->app->make(ExtensionManager::class);
        $manager->install('magento');
        $manager->enable('magento');
        $this->app->register(MagentoExtension::class);
        $this->app['router']->getRoutes()->refreshNameLookups();
        Cache::flush();
        $this->fakeMagento();
        $this->store = $this->magentoStore();
        $this->magentoAnswers['GET products/attribute-sets/sets/list'] = ['items' => [
            ['attribute_set_id' => 9, 'attribute_set_name' => 'Other'],
            ['attribute_set_id' => 4, 'attribute_set_name' => 'Default'],
        ]];
        $this->magentoAnswers['GET products/attribute-sets/4/attributes'] = [['attribute_code' => 'name'], ['attribute_code' => 'sku']];
        $this->magentoAnswers['GET products/attribute-sets/groups/list'] = ['items' => [
            ['attribute_group_id' => 13, 'attribute_group_name' => 'Content'],
            ['attribute_group_id' => 7, 'attribute_group_name' => 'Product Details'],
        ]];
        $this->magentoAnswers['POST products/attribute-sets/attributes'] = 99;
    }

    private function resolve(array $axes): array
    {
        return MagentoVariationAxes::for($this->store, MagentoClient::forStore($this->store))->resolve($axes);
    }

    private function dropdown(string $code, int $id, array $extra = []): array
    {
        return array_merge([
            'attribute_id' => $id, 'attribute_code' => $code, 'frontend_input' => 'select', 'scope' => 'global',
            'is_user_defined' => true, 'default_frontend_label' => ucfirst($code), 'apply_to' => [],
        ], $extra);
    }

    private function writes(): array
    {
        return array_values(array_filter($this->magentoCalls, fn ($c) => $c['method'] !== 'GET'));
    }

    public function test_a_type_name_becomes_a_magento_attribute_code(): void
    {
        $this->assertSame('size', MagentoVariationAxes::code('Size'));
        $this->assertSame('shoe_size', MagentoVariationAxes::code('Shoe Size'));
        $this->assertSame('v_2nd_color', MagentoVariationAxes::code('2nd Color'));
        $this->assertSame('cafe_color', MagentoVariationAxes::code('Café Color'));
        $this->assertNull(MagentoVariationAxes::code(' - '));
        $this->assertSame(60, strlen(MagentoVariationAxes::code(str_repeat('a', 80))));
    }

    public function test_an_existing_dropdown_is_used_its_set_membership_added_and_a_missing_value_created(): void
    {
        $this->magentoAnswers['GET products/attributes/color'] = $this->dropdown('color', 93);
        $created = false;
        $this->magentoAnswers['GET products/attributes/color/options'] = function () use (&$created) {
            $rows = [['label' => ' ', 'value' => ''], ['label' => 'Red', 'value' => '5']];
            if ($created) {
                $rows[] = ['label' => 'Blue', 'value' => '6'];
            }

            return $rows;
        };
        $this->magentoAnswers['POST products/attributes/color/options'] = function () use (&$created) {
            $created = true;

            return 'id_6';
        };

        $out = $this->resolve(['Color' => ['Red', 'Blue']]);

        $this->assertNull($out['error']);
        $this->assertSame(['red' => 5, 'blue' => 6], $out['axes']['Color']['options']);
        $this->assertSame(93, $out['axes']['Color']['attribute_id']);
        $this->assertSame('color', $out['axes']['Color']['code']);
        $this->assertSame(4, $out['attribute_set_id']);
        $this->assertSame([], $out['created']);
        $assign = $this->magentoCalls('POST', 'products/attribute-sets/attributes');
        $this->assertCount(1, $assign);
        $this->assertSame(['attributeSetId' => 4, 'attributeGroupId' => 7, 'attributeCode' => 'color', 'sortOrder' => 0], $assign[0]['body']);
        $this->assertSame('all', $assign[0]['scope']);
        $option = $this->magentoCalls('POST', 'products/attributes/color/options');
        $this->assertCount(1, $option, 'only the missing value is created');
        $this->assertSame('Blue', $option[0]['body']['option']['label']);
        $this->assertSame('all', $option[0]['scope']);
    }

    public function test_an_attribute_already_in_the_set_is_not_assigned_again_and_a_complete_list_writes_nothing(): void
    {
        $this->magentoAnswers['GET products/attribute-sets/4/attributes'] = [['attribute_code' => 'color']];
        $this->magentoAnswers['GET products/attributes/color'] = $this->dropdown('color', 93);
        $this->magentoAnswers['GET products/attributes/color/options'] = [['label' => 'Red', 'value' => '5']];

        $out = $this->resolve(['Color' => [' red ']]);

        $this->assertNull($out['error']);
        $this->assertSame(['red' => 5], $out['axes']['Color']['options']);
        $this->assertSame([], $this->writes());
        $this->assertCount(1, $this->magentoCalls('GET', 'products/attribute-sets/4/attributes'));
    }

    public function test_a_missing_attribute_is_found_by_its_label_before_it_is_created(): void
    {
        $this->magentoAnswers['GET products/attributes/size'] = [404, ['message' => 'Attribute with attributeCode "size" does not exist.']];
        $this->magentoAnswers['GET products/attributes'] = fn (array $q) => ['items' => [$this->dropdown('shirt_size', 150)], 'total_count' => 1];
        $this->magentoAnswers['GET products/attributes/shirt_size/options'] = [['label' => 'M', 'value' => '21']];

        $out = $this->resolve(['Size' => ['M']]);

        $this->assertNull($out['error']);
        $this->assertSame('shirt_size', $out['axes']['Size']['code']);
        $this->assertSame(['m' => 21], $out['axes']['Size']['options']);
        $this->assertSame([], $this->magentoCalls('POST', 'products/attributes'));
        $search = $this->magentoCalls('GET', 'products/attributes')[0]['query']['searchCriteria']['filter_groups'][0]['filters'][0];
        $this->assertSame(['frontend_label', 'Size', 'eq'], [$search['field'], $search['value'], $search['condition_type']]);
        $this->assertSame('shirt_size', $this->magentoCalls('POST', 'products/attribute-sets/attributes')[0]['body']['attributeCode']);
    }

    public function test_a_missing_attribute_is_created_as_a_global_dropdown_and_named_in_created(): void
    {
        $this->magentoAnswers['GET products/attributes/size'] = [404, ['message' => 'does not exist']];
        $this->magentoAnswers['GET products/attributes'] = ['items' => [], 'total_count' => 0];
        $this->magentoAnswers['POST products/attributes'] = $this->dropdown('size', 140);
        $made = false;
        $this->magentoAnswers['POST products/attributes/size/options'] = function () use (&$made) {
            $made = true;

            return 'id_x';
        };
        $this->magentoAnswers['GET products/attributes/size/options'] = function () use (&$made) {
            return $made ? [['label' => 'S', 'value' => '7'], ['label' => 'M', 'value' => '8']] : [];
        };

        $out = $this->resolve(['Size' => ['S', 'M']]);

        $this->assertNull($out['error']);
        $post = $this->magentoCalls('POST', 'products/attributes')[0];
        $body = $post['body']['attribute'];
        $this->assertSame(['size', 'select', 'Size', 'global', true], [$body['attribute_code'], $body['frontend_input'], $body['default_frontend_label'], $body['scope'], $body['is_user_defined']]);
        $this->assertSame('all', $post['scope']);
        $this->assertSame(['Size'], $out['created']);
        $this->assertSame(140, $out['axes']['Size']['attribute_id']);
        $this->assertSame(['s' => 7, 'm' => 8], $out['axes']['Size']['options']);
        $this->assertCount(1, $this->magentoCalls('POST', 'products/attribute-sets/attributes'));
        $this->assertCount(2, $this->magentoCalls('POST', 'products/attributes/size/options'));
    }

    public function test_an_attribute_that_is_not_a_global_dropdown_refuses_and_sends_nothing(): void
    {
        $this->magentoAnswers['GET products/attributes/material'] = $this->dropdown('material', 55, ['frontend_input' => 'text']);

        $out = $this->resolve(['Material' => ['Cotton']]);

        $this->assertSame('Magento already has an attribute "material" that is not a dropdown shared by every store view, so the Material variations cannot use it.', $out['error']);
        $this->assertSame([], $this->writes());
    }

    public function test_each_part_of_the_usable_test_can_refuse(): void
    {
        $cases = [
            'store view scope' => ['scope' => 'store'],
            'built in' => ['is_user_defined' => false],
            'bundle only' => ['apply_to' => ['bundle']],
        ];
        foreach ($cases as $name => $extra) {
            $this->magentoCalls = [];
            $this->magentoAnswers['GET products/attributes/color'] = $this->dropdown('color', 93, $extra);
            $out = $this->resolve(['Color' => ['Red']]);
            $this->assertNotNull($out['error'], $name);
            $this->assertSame([], $this->writes(), $name);
        }

        $this->magentoAnswers['GET products/attributes/color'] = $this->dropdown('color', 93, ['apply_to' => ['simple', 'configurable']]);
        $this->magentoAnswers['GET products/attributes/color/options'] = [['label' => 'Red', 'value' => '5']];
        $this->assertNull($this->resolve(['Color' => ['Red']])['error']);
    }

    public function test_a_refusal_on_a_later_axis_means_nothing_was_written_for_the_earlier_one(): void
    {
        $this->magentoAnswers['GET products/attributes/color'] = $this->dropdown('color', 93);
        $this->magentoAnswers['GET products/attributes/color/options'] = [['label' => 'Red', 'value' => '5']];
        $this->magentoAnswers['GET products/attributes/material'] = $this->dropdown('material', 55, ['frontend_input' => 'text']);

        $out = $this->resolve(['Color' => ['Red', 'Blue'], 'Material' => ['Cotton']]);

        $this->assertStringContainsString('"material"', $out['error']);
        $this->assertSame([], $out['axes']);
        $this->assertSame([], $this->writes(), 'no POST or PUT reached the store');
    }

    public function test_a_type_without_letters_or_digits_refuses_before_any_call(): void
    {
        $out = $this->resolve(['Size' => ['S'], ' - ' => ['x']]);

        $this->assertNotNull($out['error']);
        $this->assertSame([], $this->writes());
    }

    public function test_the_lowest_set_is_used_when_none_is_named_default(): void
    {
        $this->magentoAnswers['GET products/attribute-sets/sets/list'] = ['items' => [
            ['attribute_set_id' => 12, 'attribute_set_name' => 'Gear'],
            ['attribute_set_id' => 10, 'attribute_set_name' => 'Tools'],
        ]];
        $this->magentoAnswers['GET products/attribute-sets/10/attributes'] = [['attribute_code' => 'color']];
        $this->magentoAnswers['GET products/attributes/color'] = $this->dropdown('color', 93);
        $this->magentoAnswers['GET products/attributes/color/options'] = [['label' => 'Red', 'value' => '5']];

        $out = $this->resolve(['Color' => ['Red']]);

        $this->assertSame(10, $out['attribute_set_id']);
    }

    public function test_a_value_magento_did_not_keep_is_named(): void
    {
        $this->magentoAnswers['GET products/attributes/color'] = $this->dropdown('color', 93);
        $this->magentoAnswers['GET products/attributes/color/options'] = [['label' => 'Red', 'value' => '5']];
        $this->magentoAnswers['POST products/attributes/color/options'] = 'id_6';

        $out = $this->resolve(['Color' => ['Green']]);

        $this->assertSame('Magento did not keep the Color value "Green".', $out['error']);
    }

    public function test_a_refused_value_create_stops_with_magentos_words(): void
    {
        $this->magentoAnswers['GET products/attributes/color'] = $this->dropdown('color', 93);
        $this->magentoAnswers['GET products/attributes/color/options'] = [['label' => 'Red', 'value' => '5']];
        $this->magentoAnswers['POST products/attributes/color/options'] = [401, ['message' => "The consumer isn't authorized to access %resources.", 'parameters' => ['resources' => 'Magento_Catalog::attributes_attributes']]];

        $out = $this->resolve(['Color' => ['Green']]);

        $this->assertStringContainsString('Magento_Catalog::attributes_attributes', $out['error']);
    }
}

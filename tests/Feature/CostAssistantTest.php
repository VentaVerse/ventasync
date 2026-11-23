<?php

namespace Tests\Feature;

use App\Models\ApiClient;
use App\Services\Catalog\VariationWriter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Tests\Feature\Support\UsesTheMcpServer;

class CostAssistantTest extends TestCase
{
    use UsesTheMcpServer, RefreshDatabase;

    private function product(string $sku, ?array $wire, array $cost = []): int
    {
        $id = (int) DB::table('products')->insertGetId(array_merge([
            'sku' => $sku, 'quantity' => 0, 'price' => 200, 'status' => 1, 'image' => 'catalog/x.jpg',
            'cost_amount' => 100, 'cost_percentage' => 10, 'cost_additional' => 5, 'cost' => 125,
            'date_added' => now(), 'date_modified' => now(),
        ], $cost));
        DB::table('product_descriptions')->insert([
            'product_id' => $id, 'language_id' => (int) config('catalog.default_language_id'), 'name' => ucfirst($sku),
            'description' => '', 'tag' => '', 'meta_title' => '', 'meta_description' => '', 'meta_keyword' => '',
        ]);
        if ($wire !== null) {
            app(VariationWriter::class)->save($id, $wire + ['cost_percentage' => 10, 'cost_additional' => 5]);
        }

        return $id;
    }

    private function cable(): int
    {
        return $this->product('patch-cable', [
            'variation_type_name' => 'Length',
            'values' => [
                ['name' => '15cm', 'sku' => 'patch-cable-15', 'quantity' => 3, 'absolute_price' => 120, 'cost_amount' => 30, 'cost_additional' => 2, 'image' => '', 'status' => 1],
                ['name' => '30cm', 'sku' => 'patch-cable-30', 'quantity' => 4, 'absolute_price' => 180, 'cost_amount' => 40, 'cost_additional' => 2, 'image' => '', 'status' => 1],
            ],
        ]);
    }

    private function setCost(array $arguments, array $scopes = ['products:read', 'products:write'])
    {
        $this->app['auth']->forgetGuards();
        $client = ApiClient::create(['name' => 'Claude, office PC', 'enabled' => true, 'mcp_enabled' => true]);
        $token = $client->createToken('assistant', $scopes)->plainTextToken;

        return $this->withHeaders(['Authorization' => 'Bearer ' . $token, 'Accept' => 'application/json, text/event-stream'])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'products_set_cost',
                'arguments' => ['reason' => 'Supplier raised the price this week.'] + $arguments]]);
    }

    private function valueRow(int $productId, string $sku): object
    {
        return DB::table('product_variation_values')->where('product_id', $productId)->where('sku', $sku)->first();
    }

    private function comboRow(int $productId, string $sku): object
    {
        return DB::table('product_variations')->where('product_id', $productId)->where('sku', $sku)->first();
    }

    public function test_a_product_cost_saves_the_parts_given_and_the_unit_cost(): void
    {
        $id = $this->product('boss-ds-1', null);

        $response = $this->setCost(['product_id' => $id, 'cost_amount' => 150]);
        $response->assertOk();
        $out = $response->json('result.structuredContent');
        $this->assertFalse((bool) $response->json('result.isError'), json_encode($out));

        $this->assertSame(125.0, (float) $out['before']['unit_cost']);
        $this->assertSame(175.0, (float) $out['after']['unit_cost']);
        $this->assertSame(10.0, (float) $out['after']['cost_percentage'], 'A part not given stays as it was.');

        $row = DB::table('products')->where('product_id', $id)->first();
        $this->assertSame(150.0, (float) $row->cost_amount);
        $this->assertSame(10.0, (float) $row->cost_percentage);
        $this->assertSame(5.0, (float) $row->cost_additional);
        $this->assertSame(175.0, (float) $row->cost);

        $log = DB::table('activity_logs')->where('subject_id', $id)->latest('id')->first();
        $this->assertNotNull($log, 'A cost the assistant changed must be auditable.');
        $this->assertSame('api', (string) $log->source);
        $this->assertStringContainsString('Claude, office PC set the cost of Boss-ds-1 (SKU: boss-ds-1) from 125.00 to 175.00', (string) $log->subject_label);
        $this->assertStringContainsString('Supplier raised the price', (string) $log->subject_label);
        $this->assertSame([100, 150], json_decode((string) $log->changes, true)['cost_amount']);
    }

    public function test_a_variation_cost_updates_the_value_and_its_variation(): void
    {
        $id = $this->cable();

        $response = $this->setCost(['product_id' => $id, 'variation_sku' => 'PATCH-CABLE-30', 'cost_amount' => 55, 'cost_additional' => 3]);
        $response->assertOk();
        $out = $response->json('result.structuredContent');
        $this->assertFalse((bool) $response->json('result.isError'), json_encode($out));

        $this->assertSame(76.0, (float) $out['after']['unit_cost'], '55 + 10% of 180 + 3.');

        $value = $this->valueRow($id, 'patch-cable-30');
        $this->assertSame(55.0, (float) $value->cost_amount);
        $this->assertSame(3.0, (float) $value->cost_additional);
        $this->assertSame(76.0, (float) $value->absolute_cost);

        $combo = $this->comboRow($id, 'patch-cable-30');
        $this->assertSame(55.0, (float) $combo->cost_amount);
        $this->assertSame(76.0, (float) $combo->absolute_cost);

        $this->assertSame(30.0, (float) $this->valueRow($id, 'patch-cable-15')->cost_amount, 'The other variation is untouched.');
        $this->assertSame(76.0, \App\Support\LineCost::resolve($id, (int) $value->product_variation_value_id),
            'New orders read the new cost.');
    }

    public function test_a_product_percentage_recalculates_every_variation(): void
    {
        $id = $this->cable();

        $this->setCost(['product_id' => $id, 'cost_percentage' => 20])->assertOk();

        $value = $this->valueRow($id, 'patch-cable-15');
        $this->assertSame(20.0, (float) $value->cost_percentage);
        $this->assertSame(56.0, (float) $value->absolute_cost, '30 + 20% of 120 + 2.');
        $this->assertSame(56.0, (float) $this->comboRow($id, 'patch-cable-15')->absolute_cost);
        $this->assertSame(78.0, (float) $this->comboRow($id, 'patch-cable-30')->absolute_cost, '40 + 20% of 180 + 2.');
    }

    public function test_refusals_change_nothing(): void
    {
        $id = $this->cable();
        $before = DB::table('product_variation_values')->where('product_id', $id)->orderBy('sku')->get()->toArray();

        foreach ([
            ['product_id' => $id, 'variation_sku' => 'patch-cable-15', 'cost_percentage' => 5],
            ['product_id' => $id, 'variation_sku' => 'no-such-sku', 'cost_amount' => 10],
            ['product_id' => $id],
            ['product_id' => $id, 'cost_amount' => -1],
        ] as $arguments) {
            $response = $this->setCost($arguments);
            $this->assertTrue((bool) $response->json('result.isError'), json_encode($arguments));
        }

        $this->assertEquals($before, DB::table('product_variation_values')->where('product_id', $id)->orderBy('sku')->get()->toArray());
        $this->assertSame(125.0, (float) DB::table('products')->where('product_id', $id)->value('cost'));
    }

    private function setPrice(array $arguments)
    {
        $this->app['auth']->forgetGuards();
        $client = ApiClient::create(['name' => 'Claude, office PC', 'enabled' => true, 'mcp_enabled' => true]);
        $token = $client->createToken('assistant', ['products:read', 'products:write'])->plainTextToken;

        return $this->withHeaders(['Authorization' => 'Bearer ' . $token, 'Accept' => 'application/json, text/event-stream'])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'products_set_price',
                'arguments' => ['reason' => 'Matching the competitor.'] + $arguments]]);
    }

    public function test_a_product_price_change_recalculates_its_percentage_cost(): void
    {
        $id = $this->product('boss-ds-1', null);

        $this->setPrice(['product_id' => $id, 'new_price' => 300])->assertOk();

        $this->assertSame(135.0, (float) DB::table('products')->where('product_id', $id)->value('cost'), '100 + 10% of 300 + 5.');
    }

    public function test_a_variation_price_change_recalculates_only_that_variation(): void
    {
        $id = $this->cable();
        $other = $this->valueRow($id, 'patch-cable-15')->absolute_cost;

        $this->setPrice(['product_id' => $id, 'variation_sku' => 'patch-cable-30', 'new_price' => 250])->assertOk();

        $this->assertSame(67.0, (float) $this->valueRow($id, 'patch-cable-30')->absolute_cost, '40 + 10% of 250 + 2.');
        $this->assertSame(67.0, (float) $this->comboRow($id, 'patch-cable-30')->absolute_cost);
        $this->assertEquals($other, $this->valueRow($id, 'patch-cable-15')->absolute_cost);
        $this->assertSame(125.0, (float) DB::table('products')->where('product_id', $id)->value('cost'), 'The product cost is untouched.');
    }

    public function test_a_variation_without_its_own_cost_amount_is_never_recalculated(): void
    {
        $id = $this->cable();
        DB::table('product_variation_values')->where('product_id', $id)->where('sku', 'patch-cable-15')
            ->update(['cost_amount' => 0, 'absolute_cost' => 44]);

        $this->setCost(['product_id' => $id, 'cost_percentage' => 20])->assertOk();
        $this->setPrice(['product_id' => $id, 'variation_sku' => 'patch-cable-15', 'new_price' => 150])->assertOk();

        $this->assertSame(44.0, (float) $this->valueRow($id, 'patch-cable-15')->absolute_cost);
    }

    public function test_a_read_only_application_cannot_set_a_cost(): void
    {
        $id = $this->product('boss-ds-1', null);

        $this->setCost(['product_id' => $id, 'cost_amount' => 1], ['products:read']);

        $this->assertSame(100.0, (float) DB::table('products')->where('product_id', $id)->value('cost_amount'));
    }
}

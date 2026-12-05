<?php

namespace Tests\Feature\Catalog;

use App\Models\Admin\Permission;
use App\Models\User;
use App\Models\Admin\UserGroup;
use App\Services\Catalog\VariationEditor;
use App\Services\Catalog\VariationWriter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class VariationsKeptOnSaveTest extends TestCase
{
    use RefreshDatabase;

    private function product(string $sku, array $wire): int
    {
        $id = (int) DB::table('products')->insertGetId([
            'sku' => $sku, 'quantity' => 0, 'price' => 500, 'status' => 1, 'image' => 'catalog/x.jpg',
            'cost_amount' => 0, 'cost_percentage' => 2, 'cost_additional' => 5, 'cost' => 0,
            'date_added' => now(), 'date_modified' => now(),
        ]);
        DB::table('product_descriptions')->insert([
            'product_id' => $id, 'language_id' => (int) config('catalog.default_language_id'), 'name' => ucfirst($sku),
            'description' => '', 'tag' => '', 'meta_title' => '', 'meta_description' => '', 'meta_keyword' => '',
        ]);
        $this->save($id, $wire);

        return $id;
    }

    private function save(int $id, array $wire): array
    {
        $skuChanges = ['product_sku' => null, 'variation_skus' => []];
        app(VariationWriter::class)->save($id, $wire, $skuChanges);

        return $skuChanges;
    }

    private function oneType(): array
    {
        return [
            'variation_type_name' => 'Length',
            'values' => [
                ['name' => '15cm', 'sku' => 'trs-15', 'quantity' => 7, 'absolute_price' => 120, 'cost_amount' => 36.5, 'cost_additional' => 2, 'image' => 'catalog/trs-15.jpg', 'status' => 1],
                ['name' => '30cm', 'sku' => 'trs-30', 'quantity' => -2, 'absolute_price' => 180, 'cost_amount' => 39.75, 'cost_additional' => '', 'image' => '', 'status' => 0],
                ['name' => '45cm', 'sku' => '', 'quantity' => 4, 'absolute_price' => 210, 'cost_amount' => 41, 'cost_additional' => 3, 'image' => 'catalog/trs-45.jpg', 'status' => 1],
            ],
        ];
    }

    private function twoTypes(): array
    {
        $combos = [];
        foreach (['Red', 'Blue'] as $c) {
            foreach (['S', 'M'] as $s) {
                $combos[] = [
                    'opt1' => $c, 'opt2' => $s, 'sku' => $c === 'Blue' && $s === 'M' ? '' : "tee-{$c}-{$s}",
                    'quantity' => strlen($c) + strlen($s), 'absolute_price' => 300 + strlen($c), 'cost_amount' => 90,
                    'cost_additional' => 1, 'image' => "catalog/{$c}.jpg", 'status' => $s === 'M' ? 0 : 1,
                ];
            }
        }

        return ['type1_name' => 'Color', 'type2_name' => 'Size', 'type1_values' => ['Red', 'Blue'], 'type2_values' => ['S', 'M'], 'combinations' => $combos];
    }

    private function rows(int $id): array
    {
        $lang = (int) config('catalog.default_language_id');
        $names = DB::table('product_variation_parts as pp')
            ->join('product_variation_values as pvv', 'pvv.product_variation_value_id', '=', 'pp.product_variation_value_id')
            ->join('variation_value_descriptions as d', fn ($j) => $j->on('d.variation_value_id', '=', 'pvv.variation_value_id')->where('d.language_id', '=', $lang))
            ->join('product_variations as pv', 'pv.id', '=', 'pp.product_variation_id')
            ->where('pv.product_id', $id)
            ->orderBy('pvv.variation_type_id')
            ->get(['pp.product_variation_id', 'd.name'])
            ->groupBy('product_variation_id');

        $out = [];
        foreach (DB::table('product_variations')->where('product_id', $id)->get() as $r) {
            $label = ($names[$r->id] ?? collect())->pluck('name')->implode('/');
            $out[$label] = [
                'id' => (int) $r->id, 'sku' => (string) $r->sku, 'quantity' => (int) $r->quantity,
                'price' => round((float) $r->absolute_price, 4), 'image' => (string) $r->image, 'status' => (int) $r->status,
                'cost_amount' => round((float) $r->cost_amount, 4), 'cost_additional' => round((float) $r->cost_additional, 4),
                'cost' => round((float) $r->absolute_cost, 4),
            ];
        }
        ksort($out);

        return $out;
    }

    private function ids(int $id): array
    {
        return array_map(fn ($r) => $r['id'], $this->rows($id));
    }

    private function valueIds(int $id): array
    {
        return DB::table('product_variation_values')->where('product_id', $id)->orderBy('product_variation_value_id')
            ->pluck('product_variation_value_id')->map(fn ($v) => (int) $v)->all();
    }

    public function test_a_save_without_changes_renumbers_nothing_one_type(): void
    {
        $id = $this->product('trs', $this->oneType());
        $before = $this->rows($id);
        $values = $this->valueIds($id);

        $this->save($id, $this->oneType());

        $this->assertSame($before, $this->rows($id));
        $this->assertSame($values, $this->valueIds($id));
        $this->assertCount(3, $before);
    }

    public function test_a_save_without_changes_renumbers_nothing_two_types(): void
    {
        $id = $this->product('tee', $this->twoTypes());
        $before = $this->rows($id);
        $values = $this->valueIds($id);

        $this->save($id, $this->twoTypes());

        $this->assertSame($before, $this->rows($id));
        $this->assertSame($values, $this->valueIds($id));
        $this->assertSame(['Blue/M', 'Blue/S', 'Red/M', 'Red/S'], array_keys($before));
    }

    public function test_every_field_of_a_variation_survives_a_save(): void
    {
        $id = $this->product('trs', $this->oneType());
        $rows = $this->rows($id);

        $this->assertSame(['id' => $rows['30cm']['id'], 'sku' => 'trs-30', 'quantity' => -2, 'price' => 180.0, 'image' => '', 'status' => 0,
            'cost_amount' => 39.75, 'cost_additional' => 5.0, 'cost' => 48.35], $rows['30cm']);
        $this->assertSame('catalog/trs-15.jpg', $rows['15cm']['image']);

        $wire = $this->oneType();
        $wire['values'][1]['sku'] = 'trs-30cm';
        $wire['values'][1]['quantity'] = 9;
        $wire['values'][1]['absolute_price'] = 190;
        $wire['values'][1]['image'] = 'catalog/trs-30.jpg';
        $wire['values'][1]['status'] = 1;
        $wire['values'][1]['cost_amount'] = 40;
        $wire['values'][1]['cost_additional'] = 4;
        $skuChanges = $this->save($id, $wire);

        $after = $this->rows($id);
        $this->assertSame(['id' => $rows['30cm']['id'], 'sku' => 'trs-30cm', 'quantity' => 9, 'price' => 190.0, 'image' => 'catalog/trs-30.jpg', 'status' => 1,
            'cost_amount' => 40.0, 'cost_additional' => 4.0, 'cost' => 47.8], $after['30cm']);
        $this->assertSame($rows['15cm'], $after['15cm']);
        $this->assertSame($rows['45cm'], $after['45cm']);

        $pov = (int) DB::table('product_variation_parts')->where('product_variation_id', $rows['30cm']['id'])->value('product_variation_value_id');
        $this->assertSame([$pov => ['old' => 'trs-30', 'new' => 'trs-30cm']], $skuChanges['variation_skus']);
        $this->assertSame(['sku' => 'trs-30cm', 'quantity' => 9],
            (array) DB::table('product_variation_values')->where('product_variation_value_id', $pov)->first(['sku', 'quantity']));
    }

    public function test_every_field_of_a_combination_survives_a_save(): void
    {
        $id = $this->product('tee', $this->twoTypes());
        $rows = $this->rows($id);

        $wire = $this->twoTypes();
        $wire['combinations'][0] = array_merge($wire['combinations'][0], ['quantity' => 50, 'absolute_price' => 333, 'image' => 'catalog/new.jpg', 'status' => 0, 'cost_amount' => 100, 'cost_additional' => 7]);
        $this->save($id, $wire);

        $after = $this->rows($id);
        $this->assertSame(['id' => $rows['Red/S']['id'], 'sku' => 'tee-Red-S', 'quantity' => 50, 'price' => 333.0, 'image' => 'catalog/new.jpg', 'status' => 0,
            'cost_amount' => 100.0, 'cost_additional' => 7.0, 'cost' => 113.66], $after['Red/S']);
        foreach (['Red/M', 'Blue/S', 'Blue/M'] as $kept) {
            $this->assertSame($rows[$kept], $after[$kept]);
        }
    }

    public function test_a_variation_without_a_sku_keeps_its_id_across_two_saves(): void
    {
        $id = $this->product('trs', $this->oneType());
        $first = $this->ids($id)['45cm'];

        $this->save($id, $this->oneType());
        $this->save($id, $this->oneType());
        $this->assertSame($first, $this->ids($id)['45cm']);

        $tee = $this->product('tee', $this->twoTypes());
        $combo = $this->ids($tee)['Blue/M'];
        $this->save($tee, $this->twoTypes());
        $this->save($tee, $this->twoTypes());
        $this->assertSame($combo, $this->ids($tee)['Blue/M']);
    }

    public function test_removing_one_variation_deletes_only_that_one(): void
    {
        $id = $this->product('trs', $this->oneType());
        $before = $this->ids($id);

        $wire = $this->oneType();
        unset($wire['values'][1]);
        $this->save($id, $wire);

        $this->assertSame(['15cm' => $before['15cm'], '45cm' => $before['45cm']], $this->ids($id));
        $this->assertSame(0, DB::table('product_variation_parts')->where('product_variation_id', $before['30cm'])->count());

        $tee = $this->product('tee', $this->twoTypes());
        $before = $this->ids($tee);
        $wire = $this->twoTypes();
        unset($wire['combinations'][1]);
        $this->save($tee, $wire);

        unset($before['Red/M']);
        $this->assertSame($before, $this->ids($tee));
    }

    public function test_a_new_value_creates_a_variation_and_the_others_keep_theirs(): void
    {
        $id = $this->product('trs', $this->oneType());
        $before = $this->ids($id);

        $wire = $this->oneType();
        $wire['values'][] = ['name' => '60cm', 'sku' => 'trs-60', 'quantity' => 1, 'absolute_price' => 240, 'cost_amount' => 50, 'status' => 1];
        $this->save($id, $wire);

        $after = $this->ids($id);
        $this->assertSame($before, array_diff_key($after, ['60cm' => 1]));
        $this->assertGreaterThan(max($before), $after['60cm']);

        $tee = $this->product('tee', $this->twoTypes());
        $before = $this->ids($tee);
        $wire = $this->twoTypes();
        $wire['type2_values'][] = 'L';
        $wire['combinations'][] = ['opt1' => 'Red', 'opt2' => 'L', 'sku' => 'tee-Red-L', 'quantity' => 1, 'absolute_price' => 310, 'status' => 1];
        $wire['combinations'][] = ['opt1' => 'Blue', 'opt2' => 'L', 'sku' => 'tee-Blue-L', 'quantity' => 1, 'absolute_price' => 310, 'status' => 1];
        $this->save($tee, $wire);

        $after = $this->ids($tee);
        $this->assertSame($before, array_diff_key($after, ['Red/L' => 1, 'Blue/L' => 1]));
        $this->assertCount(6, $after);
    }

    public function test_the_edit_form_posts_each_id_and_a_foreign_id_takes_nothing(): void
    {
        $id = $this->product('trs', $this->oneType());
        $other = $this->product('tee', $this->twoTypes());
        $mine = $this->ids($id);
        $theirs = $this->rows($other);

        $operator = $this->operator();
        $this->actingAs($operator)->get("/catalog/products/{$id}/edit")->assertOk()
            ->assertSee('"id":' . $mine['15cm'], false)
            ->assertSee("addHidden('values[' + idx + '][id]'", false);
        $this->actingAs($operator)->get("/catalog/products/{$other}/edit")->assertOk()
            ->assertSee('"id":' . $theirs['Red/S']['id'], false);

        $wire = $this->oneType();
        $wire['values'][0]['id'] = $mine['15cm'];
        $wire['values'][1]['id'] = $theirs['Red/S']['id'];
        $wire['values'][2]['id'] = $mine['45cm'];
        $wire['values'][] = ['name' => '90cm', 'sku' => 'trs-90', 'quantity' => 0, 'absolute_price' => 300, 'id' => $theirs['Red/M']['id']];

        $this->actingAs($operator)->put("/catalog/products/{$id}", $this->payload($wire))
            ->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame($theirs, $this->rows($other), 'the other product is untouched');
        $after = $this->ids($id);
        $this->assertSame($mine, array_diff_key($after, ['90cm' => 1]), '30cm matched by its own SKU, not by the foreign id');
        $this->assertNotContains($theirs['Red/M']['id'], $after);
        $this->assertSame(9, (int) DB::table('products')->where('product_id', $id)->value('quantity'));
    }

    public function test_the_edit_form_matches_by_id_when_the_sku_changes_too(): void
    {
        $id = $this->product('trs', $this->oneType());
        $mine = $this->ids($id);

        $wire = $this->oneType();
        foreach ($wire['values'] as $i => $v) {
            $wire['values'][$i]['id'] = $mine[$v['name']];
        }
        $wire['values'][0]['name'] = '16cm';
        $wire['values'][0]['sku'] = 'trs-16';

        $this->actingAs($this->operator())->put("/catalog/products/{$id}", $this->payload($wire))
            ->assertSessionHasNoErrors()->assertRedirect();

        $after = $this->ids($id);
        $this->assertSame($mine['15cm'], $after['16cm']);
        $this->assertSame($mine['30cm'], $after['30cm']);
        $this->assertSame($mine['45cm'], $after['45cm']);
    }

    public function test_the_assistant_edit_path_keeps_ids(): void
    {
        $id = $this->product('trs', $this->oneType());
        $before = $this->rows($id);

        app(VariationEditor::class)->edit($id, [['sku' => 'trs-15', 'new_sku' => 'trs-15cm', 'enabled' => false]],
            [['values' => ['60cm'], 'sku' => 'trs-60', 'price' => 240]], ['actor' => 'Test']);

        $after = $this->rows($id);
        $this->assertSame($before['15cm']['id'], $after['15cm']['id']);
        $this->assertSame('trs-15cm', $after['15cm']['sku']);
        $this->assertSame(0, $after['15cm']['status']);
        $this->assertSame($before['30cm'], $after['30cm']);
        $this->assertSame($before['45cm'], $after['45cm']);
        $this->assertArrayHasKey('60cm', $after);

        $tee = $this->product('tee', $this->twoTypes());
        $before = $this->rows($tee);
        app(VariationEditor::class)->edit($tee, [['sku' => 'tee-Red-S', 'new_sku' => 'tee-Red-Small']], [], ['actor' => 'Test']);
        $after = $this->rows($tee);
        $this->assertSame(array_map(fn ($r) => $r['id'], $before), array_map(fn ($r) => $r['id'], $after));
        $this->assertSame('tee-Red-Small', $after['Red/S']['sku']);
    }

    private function operator(): User
    {
        $group = UserGroup::create(['name' => 'Catalog']);
        $group->permissions()->attach(
            Permission::whereIn('key', ['manage_catalog/brand', 'manage_catalog/category', 'manage_catalog/product', 'manage_catalog/media', 'view_catalog/brand', 'view_catalog/category', 'view_catalog/product', 'view_catalog/media'])->pluck('id')->all()
        );

        return User::factory()->create(['user_group_id' => $group->id]);
    }

    private function payload(array $wire): array
    {
        return array_merge([
            'name' => 'Trs',
            'sku' => 'trs',
            'price' => 500,
            'quantity' => 0,
            'status' => 1,
            'cost_amount' => 0,
            'cost_percentage' => 2,
            'cost_additional' => 5,
            'weight' => '0.5', 'length' => '10', 'width' => '5', 'height' => '3',
            'description' => 'A dependable test product description that comfortably clears the eighty character floor the marketplaces set.',
            'images_json' => '["catalog/demo.jpg"]',
            '_variations_format' => 'absolute',
        ], $wire);
    }
}

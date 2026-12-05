<?php

namespace App\Services\Catalog;

use App\Rules\UniqueSku;
use App\Services\StockHistoryLogger;
use App\Support\Catalog\VariationMatcher;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class VariationWriter
{
    public function totalQuantity(array $input): ?int
    {
        $values = $input['values'] ?? [];
        if (is_array($values) && ! empty($values)) {
            return array_sum(array_map(fn ($v) => (int) ($v['quantity'] ?? 0), $values));
        }

        $combos = $input['combinations'] ?? [];
        if (is_array($combos) && ! empty($combos)) {
            return array_sum(array_map(fn ($c) => (int) ($c['quantity'] ?? 0), $combos));
        }

        return null;
    }

    public function validateSkus(int $productId, array $input): void
    {
        $skuRule = new UniqueSku($productId);
        $errors = [];
        $seenSkus = [];
        $parentSku = strtolower(trim((string) ($input['sku'] ?? '')));
        if ($parentSku !== '') {
            $seenSkus[$parentSku] = true;
        }

        $valueSources = $input['values'] ?? [];
        $comboSources = $input['combinations'] ?? [];

        foreach ((is_array($valueSources) ? $valueSources : []) as $v) {
            $sku = trim((string) ($v['sku'] ?? ''));
            if ($sku === '') continue;
            $skuLower = strtolower($sku);
            if ($skuLower === $parentSku) {
                $errors[] = "The SKU \"{$sku}\" is already used as this product's parent SKU.";
                continue;
            }
            if (isset($seenSkus[$skuLower])) {
                $errors[] = "Duplicate SKU \"{$sku}\" within this product's variations.";
                continue;
            }
            $seenSkus[$skuLower] = true;
            $skuRule->validate('sku', $sku, function (string $msg) use (&$errors) {
                $errors[] = $msg;
            });
        }
        foreach ((is_array($comboSources) ? $comboSources : []) as $c) {
            $sku = trim((string) ($c['sku'] ?? ''));
            if ($sku === '') continue;
            $skuLower = strtolower($sku);
            if ($skuLower === $parentSku) {
                $errors[] = "The SKU \"{$sku}\" is already used as this product's parent SKU.";
                continue;
            }
            if (isset($seenSkus[$skuLower])) {
                $errors[] = "Duplicate SKU \"{$sku}\" within this product's combinations.";
                continue;
            }
            $seenSkus[$skuLower] = true;
            $skuRule->validate('sku', $sku, function (string $msg) use (&$errors) {
                $errors[] = $msg;
            });
        }

        if (! empty($errors)) {
            throw ValidationException::withMessages(['variation_sku' => $errors]);
        }
    }

    public function save(int $productId, array $input, array &$skuChanges = []): void
    {
        $variationTypeName = trim($input['variation_type_name'] ?? '');
        $type1Name = trim($input['type1_name'] ?? '');

        DB::transaction(function () use ($productId, $input, $variationTypeName, $type1Name, &$skuChanges) {
            DB::table('products')->where('product_id', $productId)->lockForUpdate()->value('product_id');

            if ($variationTypeName === '' && $type1Name === '') {
                $this->clearProductVariationTypes($productId);
                return;
            }

            $this->validateSkus($productId, $input);

            $stored = $this->storedVariations($productId);

            if ($type1Name !== '') {
                $this->saveTwoTypes($productId, $input, $stored);
            } else {
                $this->saveOneType($productId, $input, $stored, $skuChanges);
            }
        });
    }

    private function storedVariations(int $productId): array
    {
        $stored = [];
        foreach (DB::table('product_variations as pv')
            ->leftJoin('product_variation_parts as pp', 'pp.product_variation_id', '=', 'pv.id')
            ->leftJoin('product_variation_values as pvv', 'pvv.product_variation_value_id', '=', 'pp.product_variation_value_id')
            ->where('pv.product_id', $productId)
            ->orderBy('pv.id')
            ->get(['pv.id', 'pv.sku', 'pvv.variation_value_id']) as $r) {
            $id = (int) $r->id;
            $stored[$id] ??= ['id' => $id, 'sku' => (string) ($r->sku ?? ''), 'values' => []];
            if ($r->variation_value_id !== null) {
                $stored[$id]['values'][] = (int) $r->variation_value_id;
            }
        }

        return array_values($stored);
    }

    private function applyVariations(int $productId, array $stored, array $rows): void
    {
        $match = VariationMatcher::match($stored, array_map(fn ($r) => $r['match'], $rows));

        if ($match->unmatched !== []) {
            DB::table('product_variation_parts')->whereIn('product_variation_id', $match->unmatched)->delete();
            DB::table('product_variations')
                ->where('product_id', $productId)
                ->whereIn('id', $match->unmatched)
                ->delete();
        }

        $linkedById = DB::table('product_variation_parts')
            ->whereIn('product_variation_id', $match->kept() ?: [0])
            ->get(['product_variation_id', 'product_variation_value_id'])
            ->groupBy('product_variation_id');

        $now = now();
        $sort = 0;
        foreach ($rows as $key => $row) {
            $data = $row['data'] + ['sort_order' => $sort++, 'updated_at' => $now];
            $id = $match->idFor($key);

            if ($id !== null) {
                DB::table('product_variations')->where('id', $id)->where('product_id', $productId)->update($data);
                $linked = ($linkedById[$id] ?? collect())->pluck('product_variation_value_id')
                    ->map(fn ($v) => (int) $v)->sort()->values()->all();
                $wanted = $row['parts'];
                sort($wanted);
                if ($linked === $wanted) {
                    continue;
                }
                DB::table('product_variation_parts')->where('product_variation_id', $id)->delete();
            } else {
                $id = DB::table('product_variations')->insertGetId($data + [
                    'product_id' => $productId,
                    'subtract_stock' => 1,
                    'created_at' => $now,
                ]);
            }

            DB::table('product_variation_parts')->insert(array_map(fn ($povId) => [
                'product_variation_id' => $id,
                'product_variation_value_id' => $povId,
            ], $row['parts']));
        }
    }

    private function findOrCreateVariationType(string $name): int
    {
        $langId = (int) config('catalog.default_language_id');

        $existing = DB::table('variation_type_descriptions')
            ->where('language_id', $langId)
            ->whereRaw('LOWER(name) = ?', [strtolower($name)])
            ->first();

        if ($existing) return (int) $existing->variation_type_id;

        $variationTypeId = DB::table('variation_types')->insertGetId([
            'type' => 'select',
            'sort_order' => 0,
        ]);

        DB::table('variation_type_descriptions')->insert([
            'variation_type_id' => $variationTypeId,
            'language_id' => $langId,
            'name' => $name,
        ]);

        return (int) $variationTypeId;
    }

    private function findOrCreateVariationValue(int $variationTypeId, string $name): int
    {
        $langId = (int) config('catalog.default_language_id');

        $existing = DB::table('variation_value_descriptions')
            ->where('variation_type_id', $variationTypeId)
            ->where('language_id', $langId)
            ->whereRaw('LOWER(name) = ?', [strtolower($name)])
            ->first();

        if ($existing) return (int) $existing->variation_value_id;

        $variationValueId = DB::table('variation_values')->insertGetId([
            'variation_type_id' => $variationTypeId,
            'image' => '',
            'sort_order' => 0,
        ]);

        DB::table('variation_value_descriptions')->insert([
            'variation_value_id' => $variationValueId,
            'variation_type_id' => $variationTypeId,
            'language_id' => $langId,
            'name' => $name,
        ]);

        return (int) $variationValueId;
    }

    private function ensureProductVariationType(int $productId, int $variationTypeId): int
    {

        $existing = DB::table('product_variation_types')
            ->where('product_id', $productId)
            ->where('variation_type_id', $variationTypeId)
            ->first();

        if ($existing) return (int) $existing->product_variation_type_id;

        return DB::table('product_variation_types')->insertGetId([
            'product_id' => $productId,
            'variation_type_id' => $variationTypeId,
            'value' => '',
            'required' => 1,
        ]);
    }

    private function clearProductVariationTypes(int $productId): void
    {

        DB::table('product_variation_parts')
            ->whereIn('product_variation_id', function ($q) use ($productId) {
                $q->select('id')->from('product_variations')->where('product_id', $productId);
            })->delete();
        DB::table('product_variations')->where('product_id', $productId)->delete();

        $deletedPovIds = DB::table('product_variation_values')
            ->where('product_id', $productId)
            ->pluck('product_variation_value_id')
            ->map(fn($v) => (int) $v)
            ->all();

        DB::table('product_variation_values')->where('product_id', $productId)->delete();
        DB::table('product_variation_types')->where('product_id', $productId)->delete();

        if (!empty($deletedPovIds)) {
            \App\Services\Catalog\VariationChanges::valuesDeleted($productId, $deletedPovIds);
        }
    }

    private function parentCostFormula(int $productId, array $input): array
    {
        $pct = array_key_exists('cost_percentage', $input) ? (float) ($input['cost_percentage'] ?? 0) : null;
        $add = array_key_exists('cost_additional', $input) ? (float) ($input['cost_additional'] ?? 0) : null;

        if ($pct === null || $add === null) {
            $row = DB::table('products')
                ->where('product_id', $productId)
                ->first(['cost_percentage', 'cost_additional']);

            $pct ??= (float) ($row->cost_percentage ?? 0);
            $add ??= (float) ($row->cost_additional ?? 0);
        }

        return [$pct, $add];
    }

    private function variationUnitCost(float $amount, float $price, float $pct, float $add): float
    {
        return round($amount + ($pct / 100 * $price) + $add, 4);
    }

    private function rowCostAdditional(array $row, float $parentAdd): float
    {
        $raw = $row['cost_additional'] ?? null;
        if ($raw === null || $raw === '') {
            return $parentAdd;
        }

        return (float) $raw;
    }

    private function saveOneType(int $productId, array $input, array $stored, array &$skuChanges = []): void
    {
        $variationTypeName = trim($input['variation_type_name'] ?? '');
        $values = $input['values'] ?? [];
        if (!is_array($values)) $values = [];

        $variationTypeId = $this->findOrCreateVariationType($variationTypeName);

        $this->dropStaleTypes($productId, [$variationTypeId]);

        $productVariationTypeId = $this->ensureProductVariationType($productId, $variationTypeId);

        $existingPovs = DB::table('product_variation_values')
            ->where('product_variation_type_id', $productVariationTypeId)
            ->get()
            ->keyBy('variation_value_id');

        $postedValueIds = array_values(array_filter(array_map(
            fn ($v) => is_array($v) ? (int) ($v['variation_value_id'] ?? 0) : 0,
            $values
        )));
        $ownValueIds = $postedValueIds === [] ? [] : DB::table('variation_values')
            ->where('variation_type_id', $variationTypeId)
            ->whereIn('variation_value_id', $postedValueIds)
            ->pluck('variation_value_id')
            ->map(fn ($v) => (int) $v)
            ->flip()
            ->all();

        $rows = [];

        [$parentPct, $parentAdd] = $this->parentCostFormula($productId, $input);

        foreach ($values as $v) {
            if (!is_array($v)) continue;
            $valueName = trim($v['name'] ?? '');
            if ($valueName === '') continue;

            $postedValueId = (int) ($v['variation_value_id'] ?? 0);
            $variationValueId = isset($ownValueIds[$postedValueId])
                ? $postedValueId
                : $this->findOrCreateVariationValue($variationTypeId, $valueName);

            $image = trim((string) ($v['image'] ?? ''));
            // An absent status means enabled; do not switch a variation off when the caller says nothing.
            $status = array_key_exists('status', $v) ? (int) (bool) $v['status'] : 1;

            $costAmount = (float) ($v['cost_amount'] ?? $v['absolute_cost'] ?? 0);
            $costAdd = $this->rowCostAdditional($v, $parentAdd);

            $data = [
                'sku' => trim((string) ($v['sku'] ?? '')),
                'quantity' => (int) ($v['quantity'] ?? 0),
                'subtract_stock' => 1,
                'price' => 0,
                'price_prefix' => '+',
                'absolute_price' => (float) ($v['absolute_price'] ?? 0),
                'weight' => 0,
                'weight_prefix' => '+',
                'cost' => 0,
                'cost_prefix' => '+',
                'cost_amount' => $costAmount,
                'cost_percentage' => $parentPct,
                'cost_additional' => $costAdd,
                'absolute_cost' => $this->variationUnitCost(
                    $costAmount,
                    (float) ($v['absolute_price'] ?? 0),
                    $parentPct,
                    $costAdd
                ),
            ];

            if (isset($existingPovs[$variationValueId])) {
                $old = $existingPovs[$variationValueId];
                $povId = (int) $old->product_variation_value_id;

                $oldSku = trim((string) ($old->sku ?? ''));
                if ($oldSku !== '' && $data['sku'] !== $oldSku) {
                    $skuChanges['variation_skus'][$povId] = [
                        'old' => $oldSku, 'new' => $data['sku']
                    ];
                }

                if ((int) ($old->quantity ?? 0) !== $data['quantity']) {
                    StockHistoryLogger::log(
                        productId: $productId,
                        variationValueId: $povId,
                        orderId: null,
                        type: 'set',
                        qtyBefore: (int) $old->quantity,
                        qtyAfter: $data['quantity'],
                        source: 'manual',
                        note: "Manual edit (variation), qty {$old->quantity} to {$data['quantity']}",
                    );
                }

                DB::table('product_variation_values')
                    ->where('product_variation_value_id', $povId)
                    ->update(array_merge($data, ['product_variation_type_id' => $productVariationTypeId]));
                $existingPovs[$variationValueId] = (object) array_merge((array) $old, $data);
            } else {
                $povId = (int) DB::table('product_variation_values')->insertGetId(array_merge($data, [
                    'product_variation_type_id' => $productVariationTypeId,
                    'product_id' => $productId,
                    'variation_type_id' => $variationTypeId,
                    'variation_value_id' => $variationValueId,
                    'points' => 0,
                    'points_prefix' => '+',
                ]));
                $existingPovs[$variationValueId] = (object) array_merge($data, [
                    'product_variation_value_id' => $povId,
                    'variation_value_id' => $variationValueId,
                ]);
            }

            unset($rows[$variationValueId]);
            $rows[$variationValueId] = [
                'match' => ['id' => $v['id'] ?? null, 'sku' => $data['sku'], 'values' => [$variationValueId]],
                'parts' => [$povId],
                'data' => [
                    'sku' => $data['sku'],
                    'status' => $status,
                    'image' => $image !== '' ? $image : null,
                    'quantity' => $data['quantity'],
                    'absolute_price' => $data['absolute_price'],
                    'cost_amount' => $costAmount,
                    'cost_additional' => $costAdd,
                    'absolute_cost' => $data['absolute_cost'],
                ],
            ];
        }

        $deletedPovIds = [];
        foreach ($existingPovs as $ovId => $row) {
            if (!isset($rows[(int) $ovId])) {
                $deletedPovIds[] = (int) $row->product_variation_value_id;
            }
        }
        if (!empty($deletedPovIds)) {
            DB::table('product_variation_values')->whereIn('product_variation_value_id', $deletedPovIds)->delete();
            \App\Services\Catalog\VariationChanges::valuesDeleted($productId, $deletedPovIds);
        }

        $this->applyVariations($productId, $stored, array_values($rows));
    }

    private function dropStaleTypes(int $productId, array $keepVariationTypeIds): void
    {
        $stalePos = DB::table('product_variation_types')
            ->where('product_id', $productId)
            ->whereNotIn('variation_type_id', $keepVariationTypeIds)
            ->pluck('product_variation_type_id');

        if ($stalePos->isEmpty()) {
            return;
        }

        $stalePovIds = DB::table('product_variation_values')
            ->whereIn('product_variation_type_id', $stalePos)
            ->pluck('product_variation_value_id')
            ->map(fn($v) => (int) $v)->all();

        DB::table('product_variation_values')->whereIn('product_variation_type_id', $stalePos)->delete();
        DB::table('product_variation_types')->whereIn('product_variation_type_id', $stalePos)->delete();

        if (!empty($stalePovIds)) {
            \App\Services\Catalog\VariationChanges::valuesDeleted($productId, $stalePovIds);
        }
    }

    private function saveTwoTypes(int $productId, array $input, array $stored): void
    {
        $opt1Name = trim($input['type1_name'] ?? '');
        $opt2Name = trim($input['type2_name'] ?? '');
        $opt1ValueNames = $input['type1_values'] ?? [];
        $opt2ValueNames = $input['type2_values'] ?? [];
        $combinations = $input['combinations'] ?? [];

        if (!is_array($opt1ValueNames)) $opt1ValueNames = [];
        if (!is_array($opt2ValueNames)) $opt2ValueNames = [];
        if (!is_array($combinations)) $combinations = [];

        $variationTypeId1 = $this->findOrCreateVariationType($opt1Name);
        $variationTypeId2 = $this->findOrCreateVariationType($opt2Name);

        $this->dropStaleTypes($productId, [$variationTypeId1, $variationTypeId2]);

        $poId1 = $this->ensureProductVariationType($productId, $variationTypeId1);
        $poId2 = $this->ensureProductVariationType($productId, $variationTypeId2);

        [$parentPct, $parentAdd] = $this->parentCostFormula($productId, $input);

        $opt1PovMap = $this->syncVariationValues($productId, $variationTypeId1, $poId1, $opt1ValueNames);
        $opt2PovMap = $this->syncVariationValues($productId, $variationTypeId2, $poId2, $opt2ValueNames);

        $rows = [];

        foreach ($combinations as $combo) {
            if (!is_array($combo)) continue;
            $v1Name = trim($combo['opt1'] ?? '');
            $v2Name = trim($combo['opt2'] ?? '');
            if ($v1Name === '' || $v2Name === '') continue;

            $pov1 = $opt1PovMap[strtolower($v1Name)] ?? null;
            $pov2 = $opt2PovMap[strtolower($v2Name)] ?? null;
            if (!$pov1 || !$pov2) continue;

            $image = trim((string) ($combo['image'] ?? ''));
            $sku = trim((string) ($combo['sku'] ?? ''));

            $comboPrice = (float) ($combo['absolute_price'] ?? 0);
            $comboCostAmount = (float) ($combo['cost_amount'] ?? $combo['absolute_cost'] ?? 0);
            $comboCostAdd = $this->rowCostAdditional($combo, $parentAdd);

            $pair = $pov1['pov'] . '|' . $pov2['pov'];
            unset($rows[$pair]);
            $rows[$pair] = [
                'match' => ['id' => $combo['id'] ?? null, 'sku' => $sku, 'values' => [$pov1['value'], $pov2['value']]],
                'parts' => [$pov1['pov'], $pov2['pov']],
                'data' => [
                    'sku' => $sku,
                    'status' => array_key_exists('status', $combo) ? (int) (bool) $combo['status'] : 1,
                    'image' => $image !== '' ? $image : null,
                    'quantity' => (int) ($combo['quantity'] ?? 0),
                    'absolute_price' => $comboPrice,
                    'cost_amount' => $comboCostAmount,
                    'cost_additional' => $comboCostAdd,
                    'absolute_cost' => $this->variationUnitCost(
                        $comboCostAmount,
                        $comboPrice,
                        $parentPct,
                        $comboCostAdd
                    ),
                ],
            ];
        }

        $this->applyVariations($productId, $stored, array_values($rows));
    }

    private function syncVariationValues(int $productId, int $variationTypeId, int $productVariationTypeId, array $valueNames): array
    {
        $map = [];

        $existingPovs = DB::table('product_variation_values')
            ->where('product_variation_type_id', $productVariationTypeId)
            ->get()
            ->keyBy('variation_value_id');

        $seenVariationValueIds = [];

        foreach ($valueNames as $name) {
            $name = trim($name);
            if ($name === '') continue;

            $variationValueId = $this->findOrCreateVariationValue($variationTypeId, $name);
            $seenVariationValueIds[] = $variationValueId;

            if (!isset($existingPovs[$variationValueId])) {
                $povId = DB::table('product_variation_values')->insertGetId([
                    'product_variation_type_id' => $productVariationTypeId,
                    'product_id' => $productId,
                    'variation_type_id' => $variationTypeId,
                    'variation_value_id' => $variationValueId,
                    'sku' => '',
                    'quantity' => 0,
                    'subtract_stock' => 1,
                    'price' => 0,
                    'price_prefix' => '+',
                    'absolute_price' => 0,
                    'weight' => 0,
                    'weight_prefix' => '+',
                    'cost' => 0,
                    'cost_prefix' => '+',
                    'cost_amount' => 0,
                    'cost_percentage' => 0,
                    'cost_additional' => 0,
                    'absolute_cost' => 0,
                    'points' => 0,
                    'points_prefix' => '+',
                ]);
                $map[strtolower($name)] = ['pov' => (int) $povId, 'value' => $variationValueId];
            } else {
                $map[strtolower($name)] = ['pov' => (int) $existingPovs[$variationValueId]->product_variation_value_id, 'value' => $variationValueId];
            }
        }

        foreach ($existingPovs as $ovId => $row) {
            if (!in_array((int) $ovId, $seenVariationValueIds, true)) {
                DB::table('product_variation_values')
                    ->where('product_variation_value_id', $row->product_variation_value_id)
                    ->delete();
            }
        }

        return $map;
    }
}

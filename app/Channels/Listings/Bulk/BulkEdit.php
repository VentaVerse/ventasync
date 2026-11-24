<?php

namespace App\Channels\Listings\Bulk;

use App\Channels\Listings\ListingVariations;
use App\Channels\Listings\VariationPrices;
use App\Services\ActivityLogger;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class BulkEdit
{
    public const CHUNK = 200;

    private const MAX_PERCENT = 999999.99;

    private const MAX_POINTS = 1000;

    private const MAX_FIXED = 9999999999.99;

    public function preview(ListingFields $f, array $changes, array $productIds): array
    {
        $productIds = $this->ids($productIds);
        $changes = $this->normalize($f, $changes, $productIds);
        $fields = $this->fieldsOf($f);
        $out = ['rows' => [], 'changes' => 0, 'already' => 0, 'below_cost' => [], 'answers_dropped' => [], 'missing' => []];

        foreach (array_chunk($productIds, self::CHUNK) as $chunk) {
            $listings = $f->load($chunk);
            $catalog = $this->catalog($f, $chunk);
            foreach ($chunk as $pid) {
                if (! isset($listings[$pid])) {
                    $out['missing'][] = $pid;

                    continue;
                }
                $listing = $listings[$pid];
                $draft = clone $listing;
                $plan = $this->plan($f, $fields, $changes, $draft, $catalog['brands'][$pid] ?? null);
                $before = $this->priceRange($f, $listing, $pid, $catalog);
                $after = $this->priceRange($f, $draft, $pid, $catalog);
                $below = $this->belowCost($f, $draft, $pid, $catalog);

                $row = ['product_id' => $pid, 'name' => $catalog['names'][$pid] ?? ('Product #' . $pid)];
                foreach ($changes as $key => $change) {
                    $field = $this->fieldFor($fields, $key);
                    $row[$key] = [$field->show($plan['old'][$key] ?? null), $field->show($plan['new'][$key] ?? null)];
                }
                $row['changed'] = $plan['diff'] !== [];
                $row['price_before'] = $before;
                $row['price_after'] = $after;
                $row['below_cost'] = $below;
                $row['answers_dropped'] = $plan['dropped'];
                $out['rows'][] = $row;

                $row['changed'] ? $out['changes']++ : $out['already']++;
                if ($below) {
                    $out['below_cost'][] = $pid;
                }
                if ($plan['dropped'] > 0) {
                    $out['answers_dropped'][$pid] = $plan['dropped'];
                }
            }
        }

        return $out;
    }

    public function apply(ListingFields $f, array $changes, array $productIds, string $channel): BulkResult
    {
        $productIds = $this->ids($productIds);
        $changes = $this->normalize($f, $changes, $productIds);
        $fields = $this->fieldsOf($f);
        $markupOnly = array_keys($changes) === [BulkField::MARKUP];
        $changed = [];

        foreach (array_chunk($productIds, self::CHUNK) as $chunk) {
            $brands = isset($changes[BulkField::BRAND]) && $changes[BulkField::BRAND]->op === BulkChange::CATALOG_BRAND
                ? $this->brandNames($chunk)
                : [];
            DB::transaction(function () use ($f, $fields, $changes, $chunk, $brands, &$changed) {
                $listings = $f->load($chunk, true);
                foreach ($chunk as $pid) {
                    if (! isset($listings[$pid])) {
                        continue;
                    }
                    $listing = $listings[$pid];
                    $plan = $this->plan($f, $fields, $changes, $listing, $brands[$pid] ?? null);
                    if ($plan['diff'] === []) {
                        continue;
                    }
                    $f->save($listing, $plan['attributes'] ?? $f->attributes($listing));
                    $changed[] = $pid;
                }
            });
        }

        ActivityLogger::log('updated', 'Listings edited', null, $channel, [
            'channel' => $channel,
            'store_id' => $f->storeId(),
            'products' => count($productIds),
            'changed' => count($changed),
            'fields' => array_keys($changes),
        ]);

        return new BulkResult(count($changed), $markupOnly, $changed);
    }

    private function plan(ListingFields $f, array $fields, array $changes, Model $listing, ?string $brandName): array
    {
        $old = [];
        $new = [];
        $diff = [];
        $dropped = 0;
        $attributes = null;

        if (isset($changes[BulkField::CATEGORY])) {
            $field = $fields[BulkField::CATEGORY];
            $before = $field->read($listing);
            $after = $changes[BulkField::CATEGORY]->value;
            $old[BulkField::CATEGORY] = $before;
            $new[BulkField::CATEGORY] = $after;
            if (! $field->same($before, $after)) {
                $field->write($listing, $after);
                $diff[] = BulkField::CATEGORY;
                $keys = $after === null ? null : $f->categoryAttributeKeys((string) $after);
                if ($f->hasAnswers() && $keys !== null) {
                    $attributes = $f->attributes($listing);
                    $allowed = array_flip(array_map('strval', $keys));
                    foreach ($attributes as $key => $answer) {
                        if (! isset($allowed[(string) $key])) {
                            unset($attributes[$key]);
                            if (! BulkField::blank(is_array($answer) ? implode('', $answer) : $answer)) {
                                $dropped++;
                            }
                        }
                    }
                }
            }
        }

        foreach ($changes as $key => $change) {
            if ($key === BulkField::CATEGORY) {
                continue;
            }
            if (str_starts_with($key, 'attr:')) {
                $attributes ??= $f->attributes($listing);
                $name = substr($key, 5);
                $before = $attributes[$name] ?? null;
                $before = BulkField::blank(is_array($before) ? implode('', $before) : $before) ? null : $before;
                $old[$key] = $before;
                $new[$key] = $change->value;
                if (! $this->fieldFor($fields, $key)->same($before, $change->value)) {
                    if ($change->value === null) {
                        unset($attributes[$name]);
                    } else {
                        $attributes[$name] = $change->value;
                    }
                    $diff[] = $key;
                }

                continue;
            }
            $field = $fields[$key];
            $before = $field->read($listing);
            $after = $this->newValue($f, $change, $before, $listing, $brandName);
            $old[$key] = $before;
            $new[$key] = $after;
            if (! $field->same($before, $after)) {
                $field->write($listing, $after);
                $diff[] = $key;
            }
        }

        return ['old' => $old, 'new' => $new, 'diff' => $diff, 'dropped' => $dropped, 'attributes' => $attributes];
    }

    private function newValue(ListingFields $f, BulkChange $change, mixed $before, Model $listing, ?string $brandName): mixed
    {
        if ($change->field === BulkField::MARKUP) {
            $percent = $before[0] ?? null;
            $fixed = $before[1] ?? null;
            $value = $change->value === null ? null : round((float) $change->value, 2);
            [$percent, $fixed] = match ($change->op) {
                BulkChange::SET => [$value, $fixed],
                BulkChange::ADD_POINTS => [min(self::MAX_PERCENT, max(0.0, round((float) ($percent ?? 0) + (float) $value, 2))), $fixed],
                BulkChange::SET_FIXED => [$percent, $value],
            };

            return $percent === null && $fixed === null ? null : [$percent, $fixed];
        }
        if ($change->op === BulkChange::CATALOG_BRAND) {
            return $brandName === null || trim($brandName) === '' ? null : $f->catalogBrand($listing, trim($brandName));
        }

        return $change->value;
    }

    private function normalize(ListingFields $f, array $changes, array $productIds): array
    {
        $fields = $this->fieldsOf($f);
        $out = [];
        foreach ($changes as $change) {
            if (! $change instanceof BulkChange || ! in_array($change->op, BulkChange::OPS, true)) {
                $this->refuse('changes', 'One of the changes is not one this store can make.');
            }
            $key = $change->field;
            $isAnswer = str_starts_with($key, 'attr:') && $f->hasAnswers() && strlen($key) > 5 && strlen($key) <= 133;
            if (! $isAnswer && ! isset($fields[$key])) {
                $this->refuse('changes', 'One of the changes is not one this store can make.');
            }
            if (isset($out[$key])) {
                $this->refuse('changes', 'Each field can be changed once.');
            }
            $allowed = match (true) {
                $key === BulkField::MARKUP => [BulkChange::SET, BulkChange::ADD_POINTS, BulkChange::SET_FIXED],
                $key === BulkField::BRAND => [BulkChange::SET, BulkChange::CATALOG_BRAND],
                default => [BulkChange::SET],
            };
            if (! in_array($change->op, $allowed, true)) {
                $this->refuse('changes', 'One of the changes is not one this store can make.');
            }
            $field = $isAnswer ? BulkField::attribute($key, substr($key, 5)) : $fields[$key];
            if ($key === BulkField::MARKUP) {
                $this->checkMarkup($change);
            } elseif ($change->op === BulkChange::SET && $change->value !== null && ! $field->accepts($change->value)) {
                $this->refuse($key, $field->label . ' is not one this store has.');
            }
            $out[$key] = $change;
        }
        if ($out === []) {
            $this->refuse('changes', 'Pick at least one field to change.');
        }

        if (isset($out[BulkField::BRAND]) && $f->brandNeedsCategory()) {
            if (isset($out[BulkField::CATEGORY])) {
                $category = $out[BulkField::CATEGORY]->value;
                $category = $category === null ? null : (string) $category;
            } else {
                $categories = $f->categories($productIds);
                if (count($categories) > 1) {
                    $this->refuse(BulkField::BRAND, 'These listings are in different categories. Set the brand together with a category, or leave it as is.');
                }
                $category = $categories === [] || (string) $categories[0] === '' ? null : (string) $categories[0];
            }
            $brand = $out[BulkField::BRAND];
            if ($brand->op === BulkChange::SET && $brand->value !== null && ! $f->brandAccepts($brand->value, $category)) {
                $this->refuse(BulkField::BRAND, 'That brand is not offered in the listings\' category.');
            }
        }

        return $out;
    }

    private function checkMarkup(BulkChange $change): void
    {
        $value = $change->value;
        if ($change->op === BulkChange::ADD_POINTS) {
            if (! is_numeric($value) || abs((float) $value) > self::MAX_POINTS) {
                $this->refuse(BulkField::MARKUP, 'Points must be a number between -' . self::MAX_POINTS . ' and ' . self::MAX_POINTS . '.');
            }

            return;
        }
        $max = $change->op === BulkChange::SET_FIXED ? self::MAX_FIXED : self::MAX_PERCENT;
        if ($value !== null && (! is_numeric($value) || (float) $value < 0 || (float) $value > $max)) {
            $this->refuse(BulkField::MARKUP, 'Markup must be a number from 0 up to ' . number_format($max, 2, '.', '') . '.');
        }
    }

    private function refuse(string $key, string $message): never
    {
        throw ValidationException::withMessages([$key => $message]);
    }

    private function fieldsOf(ListingFields $f): array
    {
        $out = [];
        foreach ($f->fields() as $field) {
            $out[$field->key] = $field;
        }

        return $out;
    }

    private function fieldFor(array $fields, string $key): BulkField
    {
        return $fields[$key] ?? BulkField::attribute($key, substr($key, 5));
    }

    private function ids(array $productIds): array
    {
        return array_values(array_unique(array_filter(array_map('intval', $productIds), fn ($id) => $id > 0)));
    }

    private function priceRange(ListingFields $f, Model $listing, int $pid, array $catalog): array
    {
        $prices = array_column($this->storePrices($f, $listing, $pid, $catalog), 0);
        if ($prices === []) {
            return ['min' => 0.0, 'max' => 0.0];
        }

        return ['min' => min($prices), 'max' => max($prices)];
    }

    private function belowCost(ListingFields $f, Model $listing, int $pid, array $catalog): bool
    {
        foreach ($this->storePrices($f, $listing, $pid, $catalog) as [$price, $cost]) {
            if ($cost > 0 && $price < $cost) {
                return true;
            }
        }

        return false;
    }

    private function storePrices(ListingFields $f, Model $listing, int $pid, array $catalog): array
    {
        $variations = $catalog['variations'][$pid] ?? [];
        if ($variations === []) {
            $product = $catalog['products'][$pid] ?? null;
            if ($product === null) {
                return [];
            }

            return [[$f->itemPrice($listing, $product['price'], false), $product['cost']]];
        }
        $out = [];
        foreach ($variations as $sku => $v) {
            $base = VariationPrices::base($catalog['own'], $pid, (string) $sku, $v['price']);
            $out[] = [$f->variationPrice($listing, $base), $v['cost']];
        }

        return $out;
    }

    private function catalog(ListingFields $f, array $chunk): array
    {
        $products = [];
        foreach (DB::table('products')->whereIn('product_id', $chunk ?: [0])
            ->get(['product_id', 'price', 'cost', 'cost_amount', 'cost_percentage', 'cost_additional']) as $p) {
            $price = (float) $p->price;
            $products[(int) $p->product_id] = [
                'price' => $price,
                'percent' => (float) $p->cost_percentage,
                'cost' => self::cost((float) $p->cost_amount, (float) $p->cost_percentage, $price, (float) $p->cost_additional, (float) $p->cost),
            ];
        }

        $hidden = ListingVariations::hidden($f->channel(), $f->storeId(), $chunk);
        $variations = [];
        $combos = DB::table('product_variations')->whereIn('product_id', $chunk ?: [0])
            ->get(['product_id', 'sku', 'absolute_price', 'absolute_cost', 'cost_amount', 'cost_additional']);
        $withCombos = [];
        foreach ($combos as $c) {
            $pid = (int) $c->product_id;
            $withCombos[$pid] = true;
            $parent = $products[$pid] ?? ['price' => 0.0, 'percent' => 0.0];
            $price = (float) $c->absolute_price > 0 ? (float) $c->absolute_price : $parent['price'];
            $this->addVariation($variations, $hidden, $pid, $c->sku, $price,
                self::cost((float) $c->cost_amount, $parent['percent'], $price, (float) $c->cost_additional, (float) $c->absolute_cost));
        }
        foreach (DB::table('product_variation_values')->whereIn('product_id', $chunk ?: [0])
            ->get(['product_id', 'sku', 'absolute_price', 'absolute_cost', 'cost_amount', 'cost_percentage', 'cost_additional']) as $v) {
            $pid = (int) $v->product_id;
            if (isset($withCombos[$pid])) {
                continue;
            }
            $parent = $products[$pid] ?? ['price' => 0.0];
            $price = (float) $v->absolute_price > 0 ? (float) $v->absolute_price : $parent['price'];
            $this->addVariation($variations, $hidden, $pid, $v->sku, $price,
                self::cost((float) $v->cost_amount, (float) $v->cost_percentage, $price, (float) $v->cost_additional, (float) $v->absolute_cost));
        }

        return [
            'products' => $products,
            'variations' => $variations,
            'own' => VariationPrices::forProducts($f->channel(), $f->storeId(), $chunk),
            'names' => DB::table('product_descriptions')->whereIn('product_id', $chunk ?: [0])
                ->where('language_id', (int) config('catalog.default_language_id'))
                ->pluck('name', 'product_id')->map(fn ($n) => (string) $n)->all(),
            'brands' => $this->brandNames($chunk),
        ];
    }

    private function addVariation(array &$variations, array $hidden, int $pid, ?string $sku, float $price, float $cost): void
    {
        $key = ListingVariations::key($sku);
        if ($key === '' || ! ListingVariations::allows($hidden, $pid, $key)) {
            return;
        }
        $variations[$pid][$key] = ['price' => $price, 'cost' => $cost];
    }

    private function brandNames(array $chunk): array
    {
        return DB::table('products as p')->join('brands as b', 'b.brand_id', '=', 'p.brand_id')
            ->whereIn('p.product_id', $chunk ?: [0])->where('p.brand_id', '>', 0)
            ->pluck('b.name', 'p.product_id')->map(fn ($n) => (string) $n)->all();
    }

    private static function cost(float $amount, float $percent, float $price, float $additional, float $stored): float
    {
        return $amount > 0 || $percent > 0 || $additional > 0
            ? round($amount + ($percent / 100 * $price) + $additional, 4)
            : max(0.0, $stored);
    }
}

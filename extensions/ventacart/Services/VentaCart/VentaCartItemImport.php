<?php

namespace Extensions\VentaCart\Services\VentaCart;

use Extensions\VentaCart\Models\VentaCartListingLink;
use Extensions\VentaCart\Models\VentaCartStore;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class VentaCartItemImport
{
    public function import(VentaCartStore $store, string $importSku): array
    {
        if ($refused = \App\Plans\Quota::importRefusal()) {
            return $refused;
        }

        $client = new VentaCartClient($store);

        $answer = $client->getProduct($importSku);
        if (! ($answer['ok'] ?? false)) {
            return ['ok' => false, 'message' => 'VentaCart did not answer for "' . $importSku . '": '
                . \App\Support\ChannelAnswer::plain('VentaCart', $answer)];
        }
        $item = $answer['body']['data'] ?? $answer['body'] ?? [];
        if (empty($item)) {
            return ['ok' => false, 'message' => 'VentaCart answered with no product for "' . $importSku . '".'];
        }

        $types = [];
        $variants = [];
        $vAnswer = $client->getVariants($importSku);
        if ($vAnswer['ok'] ?? false) {
            $held = (array) ($vAnswer['body']['data'] ?? $vAnswer['body'] ?? []);
            $types = array_values(array_filter((array) ($held['variant_types'] ?? []), 'is_array'));
            $variants = array_values(array_filter((array) ($held['variants'] ?? []), 'is_array'));
        }
        $langId = (int) config('catalog.default_language_id');

        $name = trim((string) ($item['name'] ?? '')) ?: ('VentaCart item ' . $importSku);
        $sku = trim((string) ($item['sku'] ?? $importSku));
        $ventaCartId = (int) ($item['id'] ?? 0);

        try {
            $productId = DB::transaction(function () use ($langId, $item, $types, $variants, $name, $sku, $ventaCartId, $store) {
                $productId = DB::table('products')->insertGetId([
                    'sku' => $sku,
                    'quantity' => (int) ($item['quantity'] ?? 0),
                    'price' => (float) ($item['price'] ?? 0),
                    'status' => 1,
                    'image' => '',
                    'weight' => (float) ($item['weight'] ?? 0),
                    'length' => 0, 'width' => 0, 'height' => 0,
                    'brand_id' => 0,
                    'date_added' => now(), 'date_modified' => now(),
                ]);

                DB::table('product_descriptions')->insert([
                    'product_id' => $productId,
                    'language_id' => $langId,
                    'name' => Str::limit($name, 250, ''),
                    'description' => \App\Support\Catalog\DescriptionHtml::store((string) ($item['description'] ?? '')),
                    'meta_title' => Str::limit($name, 250, ''),
                    'meta_description' => '', 'meta_keyword' => '', 'tag' => '',
                ]);

                $urls = array_map(
                    fn ($img) => is_array($img) ? (string) ($img['url'] ?? $img['src'] ?? '') : (string) $img,
                    (array) ($item['images'] ?? [])
                );
                $paths = $this->downloadImages($urls, $sku);
                if ($paths !== []) {
                    DB::table('products')->where('product_id', $productId)->update(['image' => $paths[0]]);
                    foreach (array_slice($paths, 1) as $i => $path) {
                        DB::table('product_images')->insert([
                            'product_id' => $productId, 'image' => $path, 'sort_order' => $i,
                        ]);
                    }
                }

                if ($variants !== []) {
                    $this->writeVariations($productId, $sku, $types, $variants);
                }

                VentaCartListingLink::updateOrCreate(
                    ['store_id' => $store->id, 'product_id' => $productId],
                    ['ventacart_product_id' => $ventaCartId ?: null, 'sku' => $sku]
                );

                return $productId;
            });
        } catch (\Illuminate\Validation\ValidationException $e) {
            return ['ok' => false, 'message' => 'Not imported: ' . implode(' ', collect($e->errors())->flatten()->take(3)->all())];
        }


        $minted = \App\Support\Catalog\SkuFallback::fill((int) $productId);

        return [
            'ok' => true,
            'product_id' => $productId,
            'message' => "Imported \"{$name}\" as Master Catalog product #{$productId}"
                . ($variants !== [] ? ' with ' . count($variants) . ' variations' : '')
                . ', linked to ' . ($store->store_name ?: 'VentaCart') . '.' . (\App\Support\Catalog\SkuFallback::note($minted) !== '' ? ' ' . \App\Support\Catalog\SkuFallback::note($minted) : ''),
        ];
    }

    private function writeVariations(int $productId, string $parentSku, array $types, array $variants): void
    {
        $typeOf = [];
        foreach ($types as $t => $type) {
            foreach ((array) ($type['values'] ?? []) as $value) {
                $typeOf[(int) ($value['id'] ?? 0)] = $t;
            }
        }

        $rows = [];
        $split = count($types) === 2;
        foreach ($variants as $i => $v) {
            $parts = [];
            foreach ((array) ($v['option_values'] ?? []) as $value) {
                $text = trim((string) ($value['value'] ?? ''));
                if ($text !== '') {
                    $parts[$typeOf[(int) ($value['id'] ?? 0)] ?? count($parts)] = $text;
                }
            }
            ksort($parts);
            $split = $split && count($parts) === 2 && isset($parts[0], $parts[1]);

            $rows[] = [
                'parts' => $parts,
                'name' => $parts !== [] ? implode(' / ', $parts) : ('Variation ' . ($i + 1)),
                'sku' => trim((string) ($v['sku'] ?? '')),
                'status' => ($v['is_active'] ?? true) ? 1 : 0,
                'quantity' => (int) ($v['quantity'] ?? 0),
                'absolute_price' => (float) ($v['price'] ?? 0),
                'cost_amount' => 0, 'cost_additional' => 0,
                'image' => '',
            ];
        }

        $typeNames = array_map(fn ($type) => trim((string) ($type['name'] ?? '')), $types);

        if ($split && $typeNames[0] !== '' && $typeNames[1] !== '') {
            $input = [
                'sku' => $parentSku,
                'type1_name' => $typeNames[0],
                'type2_name' => $typeNames[1],
                'type1_values' => array_values(array_unique(array_map(fn ($r) => $r['parts'][0], $rows))),
                'type2_values' => array_values(array_unique(array_map(fn ($r) => $r['parts'][1], $rows))),
                'combinations' => array_map(fn ($r) => ['opt1' => $r['parts'][0], 'opt2' => $r['parts'][1]] + $r, $rows),
            ];
        } else {
            $input = [
                'sku' => $parentSku,
                'variation_type_name' => implode(' / ', array_filter($typeNames, fn ($n) => $n !== '')) ?: 'Variation',
                'values' => $rows,
            ];
        }

        app(\App\Http\Controllers\Catalog\ProductController::class)
            ->saveAbsoluteVariations($productId, Request::create('/', 'POST', $input));
    }

    private function downloadImages(array $urls, string $sku): array
    {
        $paths = [];
        $slug = Str::slug($sku) ?: 'item';
        foreach (array_values($urls) as $i => $url) {
            $img = \App\Support\RemoteImage::fetch((string) $url);
            if ($img === null) {
                continue;
            }
            $rel = 'catalog/import/ventacart/' . $slug . '/' . $i . '.' . $img['ext'];
            Storage::disk('public')->put($rel, $img['body']);
            $paths[] = $rel;
        }

        return $paths;
    }
}

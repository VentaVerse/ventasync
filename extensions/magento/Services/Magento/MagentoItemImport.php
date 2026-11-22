<?php

namespace Extensions\Magento\Services\Magento;

use Extensions\Magento\Models\MagentoListingLink;
use Extensions\Magento\Models\MagentoStore;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class MagentoItemImport
{
    public function __construct(private readonly MagentoStore $store, private readonly MagentoClient $client) {}

    public static function for(MagentoStore $store): self
    {
        return new self($store, MagentoClient::forStore($store));
    }

    public function import(int $magentoProductId): array
    {
        if ($refused = \App\Plans\Quota::importRefusal()) {
            return $refused;
        }

        $answer = $this->client->get('wc/v3/products/' . $magentoProductId);
        if (! ($answer['ok'] ?? false) || ! is_array($answer['body']) || empty($answer['body']['id'])) {
            return ['ok' => false, 'message' => $this->store->store_name . ' did not answer for product ' . $magentoProductId . ': ' . \App\Support\ChannelAnswer::errorText('Magento', $answer)];
        }
        $item = $answer['body'];
        $variations = [];
        if (($item['type'] ?? '') === 'variable') {
            $page = 1;
            do {
                $v = $this->client->get('wc/v3/products/' . $magentoProductId . '/variations', ['per_page' => 100, 'page' => $page]);
                if (! ($v['ok'] ?? false) || ! is_array($v['body'])) {
                    return ['ok' => false, 'message' => $this->store->store_name . ' answered for product ' . $magentoProductId . ' but not for its variations: ' . \App\Support\ChannelAnswer::errorText('Magento', $v)];
                }
                $variations = array_merge($variations, array_values(array_filter($v['body'], 'is_array')));
                $pages = $this->client->totalPages($v);
                $page++;
            } while ($page <= $pages && count($v['body']) > 0);
        }
        $langId = (int) config('catalog.default_language_id');
        $name = trim(html_entity_decode((string) ($item['name'] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?: ('Magento product ' . $magentoProductId);
        $sku = trim((string) ($item['sku'] ?? '')) ?: ('WC-' . $magentoProductId);
        $holder = DB::table('products')->where('sku', $sku)->value('product_id');
        if ($holder) {
            return ['ok' => false, 'message' => 'Not imported: the Master Catalog already holds SKU ' . $sku . ' on product #' . $holder . '. Link the store product to it instead.'];
        }
        $price = (float) (($item['regular_price'] ?? '') !== '' ? $item['regular_price'] : ($item['price'] ?? 0));
        $quantity = isset($item['stock_quantity']) ? (int) $item['stock_quantity'] : array_sum(array_map(fn ($v) => (int) ($v['stock_quantity'] ?? 0), $variations));
        $description = (string) (($item['description'] ?? '') !== '' ? $item['description'] : ($item['short_description'] ?? ''));

        try {
            $productId = DB::transaction(function () use ( $langId, $item, $variations, $name, $sku, $price, $quantity, $description, $magentoProductId) {
                $productId = DB::table('products')->insertGetId([
                    'sku' => $sku, 'quantity' => $quantity, 'price' => $price,
                    'status' => 1,
                    'image' => '',
                    'weight' => (float) ($item['weight'] ?? 0),
                    'length' => (float) ($item['dimensions']['length'] ?? 0), 'width' => (float) ($item['dimensions']['width'] ?? 0), 'height' => (float) ($item['dimensions']['height'] ?? 0),
                    'brand_id' => 0,
                    'date_added' => now(), 'date_modified' => now(),
                ]);
                DB::table('product_descriptions')->insert([
                    'product_id' => $productId, 'language_id' => $langId,
                    'name' => Str::limit($name, 250, ''),
                    'description' => \App\Support\Catalog\DescriptionHtml::store($description),
                    'meta_title' => Str::limit($name, 250, ''), 'meta_description' => Str::limit(trim(strip_tags((string) ($item['short_description'] ?? ''))), 250, ''), 'meta_keyword' => '', 'tag' => '',
                ]);
                $paths = $this->downloadImages(array_map(fn ($img) => (string) ($img['src'] ?? ''), (array) ($item['images'] ?? [])), $sku);
                if ($paths !== []) {
                    DB::table('products')->where('product_id', $productId)->update(['image' => $paths[0]]);
                    foreach (array_slice($paths, 1) as $i => $path) {
                        DB::table('product_images')->insert(['product_id' => $productId, 'image' => $path, 'sort_order' => $i]);
                    }
                }
                if ($variations !== []) {
                    $this->writeVariations($productId, $sku, $variations);
                }
                MagentoListingLink::query()->updateOrCreate(
                    ['store_id' => $this->store->id, 'product_id' => $productId, 'product_variation_value_id' => null],
                    ['magento_product_id' => $magentoProductId, 'magento_variation_id' => null, 'sku' => $sku]
                );
                if ($variations !== []) {
                    $povBySku = DB::table('product_variation_values')->where('product_id', $productId)->whereNotNull('sku')->where('sku', '!=', '')
                        ->pluck('product_variation_value_id', 'sku')->mapWithKeys(fn ($id, $s) => [strtolower((string) $s) => (int) $id])->all();
                    foreach ($variations as $v) {
                        $vSku = strtolower(trim((string) ($v['sku'] ?? '')));
                        if ($vSku === '' || ! isset($povBySku[$vSku])) {
                            continue;
                        }
                        MagentoListingLink::query()->updateOrCreate(
                            ['store_id' => $this->store->id, 'product_id' => $productId, 'product_variation_value_id' => $povBySku[$vSku]],
                            ['magento_product_id' => $magentoProductId, 'magento_variation_id' => (int) $v['id'], 'sku' => trim((string) $v['sku'])]
                        );
                    }
                }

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
                . ($variations !== [] ? ' with ' . count($variations) . ' ' . Str::plural('variation', count($variations)) : '')
                . ', linked to ' . $this->store->store_name . '.' . (\App\Support\Catalog\SkuFallback::note($minted) !== '' ? ' ' . \App\Support\Catalog\SkuFallback::note($minted) : ''),
        ];
    }

    private function writeVariations(int $productId, string $parentSku, array $variations): void
    {
        $values = [];
        foreach ($variations as $i => $v) {
            $label = collect((array) ($v['attributes'] ?? []))->pluck('option')->filter()->implode(' / ');
            $values[] = [
                'name' => $label !== '' ? $label : ('Variation ' . ($i + 1)),
                'sku' => trim((string) ($v['sku'] ?? '')),
                'status' => 1,
                'quantity' => (int) ($v['stock_quantity'] ?? 0),
                'absolute_price' => (float) ((($v['regular_price'] ?? '') !== '') ? $v['regular_price'] : ($v['price'] ?? 0)),
                'cost_amount' => 0, 'cost_additional' => 0,
                'image' => '',
            ];
        }
        app(\App\Http\Controllers\Catalog\ProductController::class)
            ->saveAbsoluteVariations($productId, Request::create('/', 'POST', ['sku' => $parentSku, 'variation_type_name' => 'Variation', 'values' => $values]));
    }

    private function downloadImages(array $urls, string $sku): array
    {
        $paths = [];
        $slug = Str::slug($sku) ?: 'item';
        foreach (array_values(array_filter($urls)) as $i => $url) {
            $img = \App\Support\RemoteImage::fetch((string) $url);
            if ($img === null) {
                continue;
            }
            $rel = 'catalog/import/magento/' . $slug . '/' . $i . '.' . $img['ext'];
            Storage::disk('public')->put($rel, $img['body']);
            $paths[] = $rel;
        }

        return $paths;
    }
}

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
    private ?string $weightUnit = null;

    private ?string $mediaBase = null;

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

        $answer = $this->client->get('products', MagentoClient::search([['entity_id', $magentoProductId, 'eq']], 1, 1));
        $item = is_array($answer['body'] ?? null) ? ($answer['body']['items'][0] ?? null) : null;
        if (! ($answer['ok'] ?? false) || ! is_array($item) || empty($item['id'])) {
            return ['ok' => false, 'message' => $this->store->store_name . ' did not answer for product ' . $magentoProductId . ': ' . ($answer['ok'] ?? false ? 'no such product.' : MagentoAnswer::text($answer))];
        }
        $variations = [];
        if (($item['type_id'] ?? '') === 'configurable') {
            $read = $this->children((string) $item['sku']);
            if (is_string($read)) {
                return ['ok' => false, 'message' => $this->store->store_name . ' answered for product ' . $magentoProductId . ' but not for its variations: ' . $read];
            }
            $variations = $read;
        }
        $langId = (int) config('catalog.default_language_id');
        $name = trim(html_entity_decode((string) ($item['name'] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?: ('Magento product ' . $magentoProductId);
        $sku = trim((string) ($item['sku'] ?? '')) ?: ('MG-' . $magentoProductId);
        $holder = DB::table('products')->where('sku', $sku)->value('product_id');
        if ($holder) {
            return ['ok' => false, 'message' => 'Not imported: the Master Catalog already holds SKU ' . $sku . ' on product #' . $holder . '. Link the store product to it instead.'];
        }
        $childSkus = array_values(array_filter(array_map(fn ($v) => (string) $v['sku'], $variations), fn ($s) => $s !== ''));
        if ($childSkus !== []) {
            $held = DB::table('product_variation_values')->whereIn('sku', $childSkus)->first(['sku', 'product_id'])
                ?? DB::table('product_variations')->whereIn('sku', $childSkus)->first(['sku', 'product_id']);
            if ($held) {
                return ['ok' => false, 'message' => 'Not imported: the Master Catalog already holds variation SKU ' . $held->sku . ' on product #' . $held->product_id . '. Give it another SKU on one side first.'];
            }
        }
        $price = (float) ($item['price'] ?? 0);
        if ($price <= 0 && $variations !== []) {
            $price = (float) min(array_column($variations, 'price'));
        }
        $quantity = $variations !== [] ? array_sum(array_column($variations, 'quantity')) : $this->quantityOf($item);
        $shortDescription = (string) self::attribute($item, 'short_description');
        $description = (string) (self::attribute($item, 'description') !== '' ? self::attribute($item, 'description') : $shortDescription);

        $weight = (float) ($item['weight'] ?? 0);
        if ($weight > 0 && $this->weightUnit() === 'lbs') {
            $weight = round($weight / 2.20462, 4);
        }

        $urls = array_values(array_filter($this->pictureUrls($item)));
        $paths = $this->downloadImages($urls, $sku);
        $missingPictures = count($urls) - count($paths);
        try {
            $productId = DB::transaction(function () use ($weight, $langId, $item, $variations, $name, $sku, $price, $quantity, $description, $shortDescription, $magentoProductId, $paths) {
                $productId = DB::table('products')->insertGetId([
                    'sku' => $sku, 'quantity' => $quantity, 'price' => $price,
                    'status' => 1,
                    'image' => '',
                    'weight' => $weight,
                    'length' => 0, 'width' => 0, 'height' => 0,
                    'brand_id' => 0,
                    'date_added' => now(), 'date_modified' => now(),
                ]);
                DB::table('product_descriptions')->insert([
                    'product_id' => $productId, 'language_id' => $langId,
                    'name' => Str::limit($name, 250, ''),
                    'description' => \App\Support\Catalog\DescriptionHtml::store($description),
                    'meta_title' => Str::limit($name, 250, ''), 'meta_description' => Str::limit(trim(strip_tags($shortDescription)), 250, ''), 'meta_keyword' => '', 'tag' => '',
                ]);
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
                        $vSku = strtolower($v['sku']);
                        if ($vSku === '' || ! isset($povBySku[$vSku])) {
                            continue;
                        }
                        MagentoListingLink::query()->updateOrCreate(
                            ['store_id' => $this->store->id, 'product_id' => $productId, 'magento_variation_id' => $v['id']],
                            ['product_variation_value_id' => $povBySku[$vSku], 'magento_product_id' => $magentoProductId, 'sku' => $v['sku']]
                        );
                    }
                }

                return $productId;
            });
        } catch (\Throwable $e) {
            if ($paths !== []) {
                Storage::disk('public')->delete($paths);
            }
            if ($e instanceof \Illuminate\Validation\ValidationException) {
                return ['ok' => false, 'message' => 'Not imported: ' . implode(' ', collect($e->errors())->flatten()->take(3)->all())];
            }
            throw $e;
        }

        $minted = \App\Support\Catalog\SkuFallback::fill((int) $productId);

        return [
            'ok' => true,
            'product_id' => $productId,
            'missing_pictures' => $missingPictures,
            'message' => "Imported \"{$name}\" as Master Catalog product #{$productId}"
                . ($variations !== [] ? ' with ' . count($variations) . ' ' . Str::plural('variation', count($variations)) : '')
                . ', linked to ' . $this->store->store_name . '.'
                . ($missingPictures > 0 ? ' ' . $missingPictures . ' ' . Str::plural('picture', $missingPictures) . ' could not be downloaded from ' . $this->store->store_name . '; add ' . ($missingPictures === 1 ? 'it' : 'them') . ' to the Master Catalog product.' : '')
                . (\App\Support\Catalog\SkuFallback::note($minted) !== '' ? ' ' . \App\Support\Catalog\SkuFallback::note($minted) : ''),
        ];
    }

    private function writeVariations(int $productId, string $parentSku, array $variations): void
    {
        $values = [];
        $used = [];
        foreach ($variations as $i => $v) {
            $label = $v['label'] !== '' ? $v['label'] : ('Variation ' . ($i + 1));
            if (isset($used[mb_strtolower($label)])) {
                $label .= ' (' . ($v['sku'] !== '' ? $v['sku'] : $i + 1) . ')';
            }
            $used[mb_strtolower($label)] = true;
            $values[] = [
                'name' => $label,
                'sku' => $v['sku'],
                'status' => 1,
                'quantity' => $v['quantity'],
                'absolute_price' => $v['price'],
                'cost_amount' => null, 'cost_additional' => null,
                'image' => '',
            ];
        }
        app(\App\Http\Controllers\Catalog\ProductController::class)
            ->saveAbsoluteVariations($productId, Request::create('/', 'POST', ['sku' => $parentSku, 'variation_type_name' => 'Variation', 'values' => $values]));
    }

    private function weightUnit(): string
    {
        return $this->weightUnit ??= $this->store->weightUnit();
    }

    public static function attribute(array $item, string $code): string
    {
        foreach ((array) ($item['custom_attributes'] ?? []) as $a) {
            if (is_array($a) && ($a['attribute_code'] ?? '') === $code) {
                return is_scalar($a['value'] ?? null) ? (string) $a['value'] : '';
            }
        }

        return '';
    }

    public static function mediaBase(MagentoClient $client): string
    {
        $r = $client->get('store/storeConfigs');
        if (! ($r['ok'] ?? false) || ! is_array($r['body'])) {
            return '';
        }
        $code = (string) $client->store()->store_code ?: 'default';
        $view = collect($r['body'])->firstWhere('code', $code) ?? ($r['body'][0] ?? null);
        $base = is_array($view) ? trim((string) ($view['base_media_url'] ?? '')) : '';

        return $base !== '' ? rtrim($base, '/') . '/' : '';
    }

    public static function pictureUrl(string $mediaBase, array $entry): string
    {
        $file = trim((string) ($entry['file'] ?? ''));

        return $mediaBase !== '' && $file !== '' && empty($entry['disabled']) ? $mediaBase . 'catalog/product/' . ltrim($file, '/') : '';
    }

    private function pictureUrls(array $item): array
    {
        $base = $this->mediaBase ??= self::mediaBase($this->client);

        return array_values(array_filter(array_map(fn ($e) => is_array($e) ? self::pictureUrl($base, $e) : '', (array) ($item['media_gallery_entries'] ?? []))));
    }

    private function quantityOf(array $product): int
    {
        $qty = $product['extension_attributes']['stock_item']['qty'] ?? null;
        if (is_numeric($qty)) {
            return (int) $qty;
        }
        $r = $this->client->get('stockItems/' . MagentoClient::sku((string) ($product['sku'] ?? '')));

        return $r['ok'] && is_array($r['body']) && is_numeric($r['body']['qty'] ?? null) ? (int) $r['body']['qty'] : 0;
    }

    private function children(string $parentSku): array|string
    {
        $c = $this->client->get('configurable-products/' . MagentoClient::sku($parentSku) . '/children');
        if (! ($c['ok'] ?? false) || ! is_array($c['body'])) {
            return MagentoAnswer::text($c);
        }
        $o = $this->client->get('configurable-products/' . MagentoClient::sku($parentSku) . '/options/all');
        if (! ($o['ok'] ?? false) || ! is_array($o['body'])) {
            return MagentoAnswer::text($o);
        }
        $axes = [];
        foreach ($o['body'] as $option) {
            $id = is_array($option) ? (int) ($option['attribute_id'] ?? 0) : 0;
            if ($id < 1) {
                continue;
            }
            $a = $this->client->get('products/attributes', MagentoClient::search([['attribute_id', $id, 'eq']], 1, 1));
            $attribute = is_array($a['body'] ?? null) ? ($a['body']['items'][0] ?? null) : null;
            if (! ($a['ok'] ?? false) || ! is_array($attribute)) {
                return MagentoAnswer::text($a);
            }
            $axes[] = ['code' => (string) ($attribute['attribute_code'] ?? ''), 'labels' => collect((array) ($attribute['options'] ?? []))->filter(fn ($x) => is_array($x))->mapWithKeys(fn ($x) => [(string) ($x['value'] ?? '') => (string) ($x['label'] ?? '')])->all()];
        }
        $out = [];
        foreach ($c['body'] as $child) {
            if (! is_array($child) || empty($child['id'])) {
                continue;
            }
            $parts = [];
            foreach ($axes as $axis) {
                $value = self::attribute($child, $axis['code']);
                $label = trim($axis['labels'][$value] ?? '');
                if ($label !== '') {
                    $parts[] = $label;
                }
            }
            $out[] = [
                'id' => (int) $child['id'],
                'sku' => trim((string) ($child['sku'] ?? '')),
                'label' => implode(' / ', $parts),
                'price' => (float) ($child['price'] ?? 0),
                'quantity' => $this->quantityOf($child),
            ];
        }

        return $out;
    }

    private function downloadImages(array $urls, string $sku): array
    {
        $paths = [];
        $slug = (Str::slug($sku) ?: 'item') . '-' . substr(hash('sha256', $sku), 0, 8);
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

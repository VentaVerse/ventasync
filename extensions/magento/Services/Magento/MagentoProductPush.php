<?php

namespace Extensions\Magento\Services\Magento;

use Extensions\Magento\Models\MagentoListing;
use Extensions\Magento\Models\MagentoListingLink;
use Extensions\Magento\Models\MagentoStore;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class MagentoProductPush
{
    private const POUNDS_PER_KG = 2.20462;

    private bool $websiteRead = false;

    private ?int $websiteId = null;

    private ?string $weightUnit = null;

    private ?MagentoVariationAxes $axes = null;

    public function __construct(private readonly MagentoStore $store, private readonly MagentoClient $client) {}

    public static function for(MagentoStore $store): self
    {
        return new self($store, MagentoClient::forStore($store));
    }

    public function product(int $productId): ?object
    {
        $langId = (int) config('catalog.default_language_id');

        return DB::table('products as p')
            ->join('product_descriptions as pd', fn ($j) => $j->on('p.product_id', '=', 'pd.product_id')->where('pd.language_id', '=', $langId))
            ->leftJoin('brands as m', 'p.brand_id', '=', 'm.brand_id')
            ->where('p.product_id', $productId)
            ->first([
                'p.product_id', 'pd.name', 'pd.description', 'pd.meta_title', 'pd.meta_description',
                'p.sku', 'p.price', 'p.cost', 'p.quantity', 'p.status', 'p.image',
                'p.weight', 'p.length', 'p.width', 'p.height', 'm.name as brand_name',
            ]);
    }

    public static function skuOf(object $prod): string
    {
        return trim((string) ($prod->sku ?: ''));
    }

    public function candidateSkus(int $productId): array
    {
        $prod = DB::table('products')->where('product_id', $productId)->first(['sku']);
        if (! $prod) {
            return [];
        }
        $skus = [];
        foreach ([$prod->sku ?? ''] as $c) {
            $c = trim((string) $c);
            if ($c !== '' && ! in_array($c, $skus, true)) {
                $skus[] = $c;
            }
        }

        return $skus;
    }

    public function axes(): MagentoVariationAxes
    {
        return $this->axes ??= MagentoVariationAxes::for($this->store, $this->client);
    }

    private function websiteId(): ?int
    {
        if (! $this->websiteRead) {
            $this->websiteId = $this->store->websiteId();
            $this->websiteRead = true;
        }

        return $this->websiteId;
    }

    private function weightUnit(): string
    {
        return $this->weightUnit ??= $this->store->weightUnit();
    }

    public function weightFor(float $kilograms): float
    {
        return $this->weightUnit() === 'lbs' ? round($kilograms * self::POUNDS_PER_KG, 4) : $kilograms;
    }

    public static function statusWord(mixed $status): string
    {
        return (int) $status === 1 ? MagentoListing::STATUS_PUBLISH : MagentoListing::STATUS_DRAFT;
    }

    public static function urlKey(string $name, string $sku): string
    {
        return trim(Str::slug($name) . '-' . Str::slug($sku), '-');
    }

    public function payload(object $prod, array $overrides = [], ?callable $priceFor = null, ?int $categoryId = null): array
    {
        $price = fn (float $base) => $priceFor ? round((float) $priceFor($base), 2) : round($base, 2);
        $variations = $this->variations($prod, $price);
        $listing = MagentoListing::query()->where('store_id', $this->store->id)->where('product_id', (int) $prod->product_id)->first();
        $parcel = MagentoListing::parcelFor($listing, $prod);
        $name = (string) ($overrides['name'] ?? $prod->name);
        $metaDescription = (string) ($overrides['meta_description'] ?? ($prod->meta_description ?? ''));
        $description = \App\Channels\Listings\ListingContent::wrapDescription(
            (string) ($overrides['description'] ?? ($prod->description ?? '')),
            'magento',
            (int) $this->store->id,
            $listing
        );
        $configurable = $variations !== [];
        $setId = $this->axes()->attributeSetId();
        $websiteId = $this->websiteId();

        $data = ['sku' => self::skuOf($prod), 'name' => $name];
        if (is_int($setId)) {
            $data['attribute_set_id'] = $setId;
        }
        $data += [
            'type_id' => $configurable ? 'configurable' : 'simple',
            'status' => (int) $prod->status === 1 ? 1 : 2,
            'visibility' => 4,
        ];
        if (! $configurable) {
            $data['price'] = $price(MagentoListing::startingPrice($listing, (float) $prod->price, false));
            $data['weight'] = $this->weightFor((float) $parcel['weight']);
        }

        $extension = [];
        if ($websiteId !== null) {
            $extension['website_ids'] = [$websiteId];
        }
        if ($categoryId) {
            $extension['category_links'] = [['position' => 0, 'category_id' => (string) $categoryId]];
        } elseif ($categoryId === 0) {
            $extension['category_links'] = [];
        }
        $qty = max(0, (int) $prod->quantity);
        $extension['stock_item'] = $configurable ? ['is_in_stock' => true] : ['qty' => $qty, 'is_in_stock' => $qty > 0];
        $data['extension_attributes'] = $extension;

        $metaTitle = trim((string) ($prod->meta_title ?? ''));
        $data['custom_attributes'] = [
            ['attribute_code' => 'description', 'value' => $description],
            ['attribute_code' => 'short_description', 'value' => $metaDescription],
            ['attribute_code' => 'meta_title', 'value' => $metaTitle !== '' ? $metaTitle : $name],
            ['attribute_code' => 'meta_description', 'value' => $metaDescription],
        ];

        return ['product' => $data, 'variations' => $variations, 'images' => $this->images((int) $prod->product_id)];
    }

    private function variations(object $prod, callable $price): array
    {
        $langId = (int) config('catalog.default_language_id');
        $pid = (int) $prod->product_id;
        $imageOf = fn (?string $path) => trim((string) $path) !== '' ? \App\Services\Media\ImageCache::pushPaths([trim((string) $path)])[0] : null;

        $combos = DB::table('product_variations as poc')->where('poc.product_id', $pid)->orderBy('poc.sort_order')->get();
        $hidden = \App\Channels\Listings\ListingVariations::hidden('magento', (int) $this->store->id, [$pid]);
        $own = \App\Channels\Listings\VariationPrices::forProducts('magento', (int) $this->store->id, [$pid]);
        if ($combos->isNotEmpty()) {
            $combos = $combos->filter(fn ($c) => \App\Channels\Listings\ListingVariations::allows($hidden, $pid, $c->sku))->values();
            if ($combos->isEmpty()) {
                return [];
            }
        }
        if ($combos->isNotEmpty()) {
            $values = DB::table('product_variation_parts as pocv')
                ->join('product_variation_values as pov', 'pocv.product_variation_value_id', '=', 'pov.product_variation_value_id')
                ->join('variation_value_descriptions as ovd', fn ($j) => $j->on('pov.variation_value_id', '=', 'ovd.variation_value_id')->where('ovd.language_id', '=', $langId))
                ->join('variation_type_descriptions as od', fn ($j) => $j->on('pov.variation_type_id', '=', 'od.variation_type_id')->where('od.language_id', '=', $langId))
                ->whereIn('pocv.product_variation_id', $combos->pluck('id')->all())
                ->get(['pocv.product_variation_id', 'ovd.name as value_name', 'od.name as variation_type_name'])
                ->groupBy('product_variation_id');
            $out = [];
            foreach ($combos as $c) {
                $labels = [];
                foreach ($values->get($c->id) ?? [] as $v) {
                    $labels[(string) $v->variation_type_name] = (string) $v->value_name;
                }
                $out[] = [
                    'sku' => trim((string) $c->sku),
                    'price' => $price(\App\Channels\Listings\VariationPrices::base($own, $pid, $c->sku, (float) $c->absolute_price > 0 ? (float) $c->absolute_price : (float) $prod->price)),
                    'quantity' => max(0, (int) $c->quantity),
                    'values' => $labels,
                    'image' => $imageOf($c->image ?? null),
                ];
            }

            return $out;
        }

        $variationValues = DB::table('product_variation_values as pov')
            ->join('variation_value_descriptions as ovd', fn ($j) => $j->on('pov.variation_value_id', '=', 'ovd.variation_value_id')->where('ovd.language_id', '=', $langId))
            ->join('variation_type_descriptions as od', fn ($j) => $j->on('pov.variation_type_id', '=', 'od.variation_type_id')->where('od.language_id', '=', $langId))
            ->where('pov.product_id', $pid)
            ->get(['pov.product_variation_value_id', 'pov.sku as variant_sku', 'pov.quantity as variant_qty', 'pov.price as variant_price', 'pov.price_prefix', 'pov.absolute_price', 'ovd.name as variation_value_name', 'od.name as variation_type_name']);
        $out = [];
        foreach ($variationValues as $ov) {
            if (! \App\Channels\Listings\ListingVariations::allows($hidden, $pid, (string) ($ov->variant_sku ?? ''))) {
                continue;
            }
            if ((float) ($ov->absolute_price ?? 0) > 0) {
                $variantPrice = (float) $ov->absolute_price;
            } else {
                $variantPrice = (float) $prod->price;
                if ($ov->variant_price) {
                    $variantPrice = $ov->price_prefix === '-' ? $variantPrice - (float) $ov->variant_price : $variantPrice + (float) $ov->variant_price;
                }
            }
            $out[] = [
                'sku' => trim((string) $ov->variant_sku),
                'price' => $price(\App\Channels\Listings\VariationPrices::base($own, $pid, $ov->variant_sku, $variantPrice)),
                'quantity' => max(0, (int) $ov->variant_qty),
                'values' => [(string) $ov->variation_type_name => (string) $ov->variation_value_name],
                'image' => null,
            ];
        }

        return $out;
    }

    public function images(int $productId): array
    {
        $marking = MagentoListing::query()->where('store_id', $this->store->id)->where('product_id', $productId)
            ->first(['watermark_template_id', 'watermark_all_images']);
        $paths = \App\Services\Media\ListingWatermark::paths(
            \App\Support\Catalog\ProductImages::paths($productId, $this->ownImageOrder($productId)),
            $marking,
            'magento',
            (int) $this->store->id
        );

        return \App\Services\Media\ImageCache::pushPaths($paths);
    }

    private function ownImageOrder(int $productId): ?array
    {
        return MagentoListing::query()
            ->where('store_id', $this->store->id)
            ->where('product_id', $productId)
            ->value('image_order');
    }

    public function reconcileLink(int $productId): array
    {
        $store = (int) $this->store->id;
        $link = MagentoListingLink::query()->where('store_id', $store)->where('product_id', $productId)->whereNull('product_variation_value_id')->first();
        $found = null;
        $foundSku = null;
        $foundType = null;
        $denied = null;
        foreach ($this->candidateSkus($productId) as $sku) {
            $r = $this->client->get('products/' . MagentoClient::sku($sku));
            if ($r['ok'] && is_array($r['body']) && (int) ($r['body']['id'] ?? 0) > 0) {
                $found = (int) $r['body']['id'];
                $foundSku = $sku;
                $foundType = (string) ($r['body']['type_id'] ?? '');
                break;
            }
            if ($r['ok'] || MagentoAnswer::isMissing($r)) {
                continue;
            }
            $denied = (int) $r['status'] === 0
                ? $this->store->store_name . ' could not be reached, so nothing was checked or changed.'
                : $this->store->store_name . ' answered ' . $r['status'] . ' instead of saying whether the product exists: ' . MagentoAnswer::text($r);
        }
        if ($found === null && $denied !== null) {
            return ['state' => 'unreachable', 'magento_id' => null, 'sku' => null, 'type' => null, 'message' => $denied];
        }
        if ($found === null) {
            if ($link) {
                MagentoListingLink::query()->where('store_id', $store)->where('product_id', $productId)->delete();

                return ['state' => 'lost', 'magento_id' => null, 'sku' => null, 'type' => null, 'message' => null];
            }

            return ['state' => 'new', 'magento_id' => null, 'sku' => null, 'type' => null, 'message' => null];
        }
        $holdsNone = $foundType !== '' && $foundType !== 'configurable';
        if ($link && (int) $link->magento_product_id === $found) {
            if ($holdsNone) {
                $this->rememberHeld($productId, []);
            }

            return ['state' => 'confirmed', 'magento_id' => $found, 'sku' => $foundSku, 'type' => $foundType, 'message' => null];
        }
        $was = $link !== null;
        if ($clash = $this->linkProductTo($productId, $found, $foundSku)) {
            return ['state' => 'blocked', 'magento_id' => $found, 'sku' => $foundSku, 'type' => $foundType, 'message' => $clash];
        }
        if ($holdsNone) {
            $this->rememberHeld($productId, []);
        }

        return ['state' => $was ? 'repointed' : 'adopted', 'magento_id' => $found, 'sku' => $foundSku, 'type' => $foundType, 'message' => null];
    }

    public function linkProductTo(int $productId, int $magentoProductId, ?string $sku): ?string
    {
        $store = (int) $this->store->id;
        $conflict = MagentoListingLink::query()->where('store_id', $store)->where('magento_product_id', $magentoProductId)
            ->whereNull('product_variation_value_id')->where('product_id', '!=', $productId)->first();
        if ($conflict) {
            return "Magento product {$magentoProductId} is already linked to Master Catalog product #{$conflict->product_id}. Unlink that product first, then try this one again.";
        }
        MagentoListingLink::query()->updateOrCreate(
            ['store_id' => $store, 'product_id' => $productId, 'product_variation_value_id' => null],
            ['magento_product_id' => $magentoProductId, 'magento_variation_id' => null, 'sku' => (string) $sku]
        );

        return null;
    }

    public function push(int $productId, array $overrides = [], ?callable $priceFor = null, ?int $categoryId = null): array
    {
        $prod = $this->product($productId);
        if (! $prod) {
            return self::outcome(false, 'failed', 'The Master Catalog product no longer exists.');
        }
        if (\App\Channels\Listings\ListingVariations::noneSold('magento', (int) $this->store->id, $productId)) {
            return self::outcome(false, 'failed', \App\Channels\Listings\ListingVariations::noneSoldMessage((string) $this->store->store_name));
        }
        $readiness = MagentoListingReadiness::forProducts([$productId])[$productId] ?? ['ready' => false, 'missing' => []];
        if (! $readiness['ready']) {
            return self::outcome(false, 'failed', \App\Channels\Listings\CatalogGaps::refusal($readiness));
        }
        $storeName = (string) $this->store->store_name;
        if ($this->websiteId() === null) {
            return self::outcome(false, 'failed', $storeName . ' did not say which website its store view belongs to. Press Check connection on the store\'s Settings, then push again.');
        }
        $setId = $this->axes()->attributeSetId();
        if (is_string($setId)) {
            return self::outcome(false, 'failed', $setId);
        }
        $sku = self::skuOf($prod);
        $payload = $this->payload($prod, $overrides, $priceFor, $categoryId);
        if ($payload['variations'] !== [] && ($refusal = self::variationRefusal($payload['variations'], $sku)) !== null) {
            return self::outcome(false, 'failed', $refusal, null, 0, $payload);
        }
        $verdict = $this->reconcileLink($productId);
        if (in_array($verdict['state'], ['blocked', 'unreachable'], true)) {
            return self::outcome(false, $verdict['state'], (string) $verdict['message'], $verdict['magento_id'], 0, $payload);
        }
        $hasVariations = $payload['variations'] !== [];
        $wanted = $hasVariations ? 'configurable' : 'simple';
        $held = (string) ($verdict['type'] ?? '');
        if ($verdict['magento_id'] !== null && $held !== $wanted) {
            return self::outcome(false, 'failed', 'On ' . $storeName . ' SKU ' . $sku . ' is a ' . ($held !== '' ? $held : 'different') . ' product, but the Master Catalog product '
                . ($hasVariations ? 'has' : 'has no') . ' variations. Magento cannot change a product\'s type: delete it on ' . $storeName . ', then push again.', $verdict['magento_id'], 0, $payload);
        }
        if ($hasVariations) {
            return $this->pushConfigurable($productId, $prod, $sku, $payload, $verdict);
        }

        $isNew = $verdict['magento_id'] === null;
        if ($isNew) {
            $payload['product']['custom_attributes'][] = ['attribute_code' => 'url_key', 'value' => self::urlKey((string) $payload['product']['name'], $sku)];
        }
        $r = $this->client->put('products/' . MagentoClient::sku($sku), ['product' => $payload['product']], MagentoClient::ALL);
        if (! $r['ok']) {
            return self::outcome(false, 'failed', self::failureText($r), $verdict['magento_id'], 0, $payload);
        }
        $magentoId = (int) (is_array($r['body']) ? ($r['body']['id'] ?? 0) : 0) ?: (int) $verdict['magento_id'];
        if ($magentoId <= 0) {
            return self::outcome(false, 'failed', $storeName . ' saved the product but did not say its id. Push again and it is found by its SKU.', null, 0, $payload);
        }
        if ($isNew && ($clash = $this->linkProductTo($productId, $magentoId, $sku))) {
            return self::outcome(false, 'blocked', "Created on the store as {$magentoId}, but {$clash}", $magentoId, 0, $payload);
        }
        $state = $isNew ? 'created' : 'updated';
        $this->store->forceFill(['last_stock_push_at' => now()])->save();

        $gallery = (new MagentoGallery($this->client))->sync($sku, $payload['images'], (string) $payload['product']['name']);
        $message = ucfirst($state) . ' on ' . $storeName . '.';
        if ($gallery['dropped'] > 0) {
            $message .= ' ' . $gallery['dropped'] . ' ' . ($gallery['dropped'] === 1 ? 'picture was' : 'pictures were') . ' not sent: Magento takes jpg, png and gif.';
        }
        $warning = $gallery['error'] !== null ? 'Pictures: ' . $gallery['error'] : null;
        if ($warning !== null) {
            $message .= ' ' . $warning;
        }

        return self::outcome(true, $state, $message, $magentoId, 0, $payload, $warning);
    }

    private static function typesOf(array $variations): array
    {
        $types = [];
        foreach ($variations as $v) {
            foreach (array_keys($v['values']) as $type) {
                $types[(string) $type] = true;
            }
        }

        return array_map('strval', array_keys($types));
    }

    private static function words(array $items): string
    {
        $items = array_values($items);
        $last = array_pop($items);

        return $items === [] ? (string) $last : implode(', ', $items) . ' and ' . $last;
    }

    private static function variationRefusal(array $variations, string $parentSku): ?string
    {
        foreach ($variations as $v) {
            if ($v['sku'] === '') {
                $labels = implode(' / ', array_filter(array_map(fn ($l) => trim((string) $l), $v['values']), fn ($l) => $l !== ''));

                return ($labels !== '' ? 'Variation ' . $labels : 'A variation') . ' has no SKU. Give it one in the Master Catalog, then push again.';
            }
        }
        $types = self::typesOf($variations);
        $ask = ' Magento needs every variation to name a value for each type; give it one in the Master Catalog.';
        if ($types === []) {
            return 'Variation ' . $variations[0]['sku'] . ' has no values.' . $ask;
        }
        if (count($types) > 1 && collect($variations)->every(fn ($v) => count($v['values']) === 1)) {
            return 'Magento needs every variation to name a value for each type. This product has ' . self::words($types) . ' variations that are not combined; combine them in the Master Catalog.';
        }
        $byValues = [];
        $bySku = [mb_strtolower($parentSku) => $parentSku];
        foreach ($variations as $v) {
            $labels = [];
            foreach ($types as $type) {
                $label = trim((string) ($v['values'][$type] ?? ''));
                if ($label === '') {
                    return 'Variation ' . $v['sku'] . ' has no ' . $type . ' value.' . $ask;
                }
                $labels[] = $label;
            }
            $key = mb_strtolower(implode("\0", $labels));
            if (isset($byValues[$key])) {
                return 'Two variations, ' . $byValues[$key] . ' and ' . $v['sku'] . ', have the same values (' . implode(' / ', $labels) . '); Magento cannot tell them apart.';
            }
            $byValues[$key] = $v['sku'];
            $skuKey = mb_strtolower($v['sku']);
            if (isset($bySku[$skuKey])) {
                return 'The SKU ' . $v['sku'] . ' is used twice in this product; Magento needs every variation to have its own SKU.';
            }
            $bySku[$skuKey] = $v['sku'];
        }

        return null;
    }

    private function pushConfigurable(int $productId, object $prod, string $sku, array $payload, array $verdict): array
    {
        $storeName = (string) $this->store->store_name;
        $magentoId = $verdict['magento_id'];
        $variations = $payload['variations'];
        $types = self::typesOf($variations);
        $fail = fn (string $text, int $done = 0) => self::outcome(false, 'failed', $text, $magentoId, $done, $payload);

        $held = [];
        $heldOptions = [];
        if ($magentoId !== null) {
            $r = $this->client->get('configurable-products/' . MagentoClient::sku($sku) . '/children');
            if (! $r['ok'] || ! is_array($r['body'])) {
                return $fail(self::failureText($r));
            }
            foreach ($r['body'] as $row) {
                if (is_array($row) && trim((string) ($row['sku'] ?? '')) !== '') {
                    $held[mb_strtolower(trim((string) $row['sku']))] = $row;
                }
            }
            $r = $this->client->get('configurable-products/' . MagentoClient::sku($sku) . '/options/all');
            if (! $r['ok'] || ! is_array($r['body'])) {
                return $fail(self::failureText($r));
            }
            foreach ($r['body'] as $row) {
                if (is_array($row) && (int) ($row['attribute_id'] ?? 0) > 0) {
                    $heldOptions[(int) $row['attribute_id']] = trim((string) ($row['label'] ?? ''));
                }
            }
            $changed = 'On ' . $storeName . ' this product\'s variations are by ' . self::words(array_filter($heldOptions) ?: array_keys($heldOptions))
                . ', but the Master Catalog now has ' . self::words($types) . '. Magento cannot change them on a live product: delete it on ' . $storeName . ', then push again.';
            if ($heldOptions !== [] && count($heldOptions) !== count($types)) {
                return $fail($changed);
            }
            if ($heldOptions !== []) {
                $planned = $this->axes()->plan($types);
                if ($planned['error'] !== null) {
                    return $fail((string) $planned['error']);
                }
                foreach ($planned['attribute_ids'] as $id) {
                    if ($id === null || ! isset($heldOptions[$id])) {
                        return $fail($changed);
                    }
                }
            }
        }

        $standalone = [];
        foreach ($variations as $v) {
            $key = mb_strtolower($v['sku']);
            if (isset($held[$key])) {
                continue;
            }
            $r = $this->client->get('products/' . MagentoClient::sku($v['sku']));
            if ($r['ok'] && is_array($r['body']) && (int) ($r['body']['id'] ?? 0) > 0) {
                $type = (string) ($r['body']['type_id'] ?? '');
                if ($type !== 'simple') {
                    return $fail('On ' . $storeName . ' SKU ' . $v['sku'] . ' is a ' . ($type !== '' ? $type : 'different') . ' product, so it cannot be a variation of ' . $sku
                        . '. Magento cannot change a product\'s type: delete it on ' . $storeName . ', then push again.');
                }
                $standalone[$key] = (int) $r['body']['id'];
                continue;
            }
            if (! $r['ok'] && ! MagentoAnswer::isMissing($r)) {
                return $fail((int) $r['status'] === 0
                    ? $storeName . ' could not be reached, so nothing was checked or changed.'
                    : $storeName . ' answered ' . $r['status'] . ' instead of saying whether the variation ' . $v['sku'] . ' exists: ' . MagentoAnswer::text($r));
            }
        }

        $wanted = [];
        foreach ($types as $type) {
            $wanted[$type] = array_map(fn ($v) => (string) $v['values'][$type], $variations);
        }
        $resolved = $this->axes()->resolve($wanted);
        if ($resolved['error'] !== null) {
            return $fail((string) $resolved['error']);
        }
        $axes = $resolved['axes'];
        $axisIds = array_map(fn ($a) => (int) $a['attribute_id'], array_values($axes));
        if ($heldOptions !== [] && array_diff($axisIds, array_keys($heldOptions)) !== []) {
            return $fail($changed);
        }

        $listing = MagentoListing::query()->where('store_id', $this->store->id)->where('product_id', $productId)->first();
        $weight = $this->weightFor((float) MagentoListing::parcelFor($listing, $prod)['weight']);
        $children = $this->pushChildren($payload['product'], $variations, $types, $axes, (int) $resolved['attribute_set_id'], $weight, $held, $standalone);
        if ($children['error'] !== null) {
            return $fail($children['error'], count($children['saved']));
        }
        $saved = $children['saved'];

        $isNew = $magentoId === null;
        $product = $payload['product'];
        if ($isNew) {
            $product['custom_attributes'][] = ['attribute_code' => 'url_key', 'value' => self::urlKey((string) $product['name'], $sku)];
        }
        $r = $this->client->put('products/' . MagentoClient::sku($sku), ['product' => $product], MagentoClient::ALL);
        if (! $r['ok']) {
            return $fail(self::failureText($r), count($saved));
        }
        $parentId = (int) (is_array($r['body']) ? ($r['body']['id'] ?? 0) : 0) ?: (int) $magentoId;
        if ($parentId <= 0) {
            return self::outcome(false, 'failed', $storeName . ' saved the product but did not say its id. Push again and it is found by its SKU.', null, count($saved), $payload);
        }
        if ($isNew && ($clash = $this->linkProductTo($productId, $parentId, $sku))) {
            return self::outcome(false, 'blocked', "Created on the store as {$parentId}, but {$clash}", $parentId, 0, $payload);
        }
        $state = $isNew ? 'created' : 'updated';
        $this->store->forceFill(['last_stock_push_at' => now()])->save();
        $refused = fn (string $text, int $done) => self::outcome(false, 'failed', ucfirst($state) . ' on ' . $storeName . ', but the variations were refused: ' . $text, $parentId, $done, $payload);

        $heldSkus = array_map(fn ($row) => trim((string) $row['sku']), array_values($held));
        $attached = array_values(array_filter($saved, fn ($child) => $child['held']));
        $position = 0;
        foreach ($types as $type) {
            $axis = $axes[$type];
            if (isset($heldOptions[(int) $axis['attribute_id']])) {
                $position++;
                continue;
            }
            $r = $this->client->post('configurable-products/' . MagentoClient::sku($sku) . '/options', ['option' => [
                'attribute_id' => (string) $axis['attribute_id'],
                'label' => (string) $axis['label'],
                'position' => $position++,
                'is_use_default' => true,
                'values' => array_map(fn ($id) => ['value_index' => (int) $id], array_values($axis['options'])),
            ]], MagentoClient::ALL);
            if (! $r['ok']) {
                $this->linkChildren($productId, $parentId, $attached);
                $this->rememberHeld($productId, $heldSkus);

                return $refused(self::failureText($r), count($attached));
            }
        }

        $linkError = null;
        foreach ($saved as $child) {
            if ($child['held']) {
                continue;
            }
            $r = $this->client->post('configurable-products/' . MagentoClient::sku($sku) . '/child', ['childSku' => $child['sku']], MagentoClient::ALL);
            if (! $r['ok']) {
                $linkError ??= $child['sku'] . ' could not be attached: ' . self::failureText($r);
                continue;
            }
            $attached[] = $child;
            $heldSkus[] = $child['sku'];
        }
        $this->linkChildren($productId, $parentId, $attached);
        $this->rememberHeld($productId, $heldSkus);
        $done = count($attached);
        if ($linkError !== null) {
            return $refused($linkError, $done);
        }

        $hidden = \App\Channels\Listings\ListingVariations::hidden('magento', (int) $this->store->id, [$productId]);
        $off = [];
        $offRefused = [];
        foreach ($held as $key => $row) {
            $childSku = trim((string) $row['sku']);
            if (isset($saved[$key]) || (int) ($row['status'] ?? 1) === 2 || \App\Channels\Listings\ListingVariations::allows($hidden, $productId, $childSku)) {
                continue;
            }
            $label = self::childLabel($row, (string) $product['name']);
            $r = $this->client->put('products/' . MagentoClient::sku($childSku), ['product' => ['sku' => $childSku, 'status' => 2]], MagentoClient::ALL);
            if (! $r['ok']) {
                $offRefused[] = $label . ' could not be switched off: ' . self::failureText($r);
                continue;
            }
            $off[] = $label;
        }
        if ($offRefused !== []) {
            return $refused(implode('; ', $offRefused), $done);
        }

        $gallery = (new MagentoGallery($this->client))->sync($sku, $payload['images'], (string) $product['name']);
        $dropped = $gallery['dropped'] + $children['dropped'];
        $pictureErrors = array_values(array_filter(array_merge($children['picture_errors'], [$gallery['error']])));
        $switchNote = $this->switchNote($off, $children['back']);
        $message = ucfirst($state) . ' on ' . $storeName . '. ' . $done . ' ' . ($done === 1 ? 'variation' : 'variations') . ' sent.';
        if ($switchNote !== '') {
            $message .= ' ' . $switchNote;
        }
        if ($resolved['created'] !== []) {
            $message .= ' Created the ' . self::words($resolved['created']) . ' attribute' . (count($resolved['created']) === 1 ? '' : 's') . ' on ' . $storeName . '.';
        }
        if ($dropped > 0) {
            $message .= ' ' . $dropped . ' ' . ($dropped === 1 ? 'picture was' : 'pictures were') . ' not sent: Magento takes jpg, png and gif.';
        }
        $warning = $pictureErrors !== [] ? 'Pictures: ' . implode('; ', $pictureErrors) : null;
        if ($warning !== null) {
            $message .= ' ' . $warning;
        }

        return self::outcome(true, $state, $message, $parentId, $done, $payload, $warning, $switchNote !== '' ? $switchNote : null);
    }

    private function pushChildren(array $parent, array $variations, array $types, array $axes, int $setId, float $weight, array $held, array $standalone): array
    {
        $out = ['saved' => [], 'back' => [], 'dropped' => 0, 'picture_errors' => [], 'error' => null];
        $storeName = (string) $this->store->store_name;
        foreach ($variations as $v) {
            $key = mb_strtolower($v['sku']);
            $body = $this->childBody($parent, $v, $types, $axes, $setId, $weight, ! isset($held[$key]) && ! isset($standalone[$key]));
            if (is_string($body)) {
                $out['error'] = $body;

                return $out;
            }
            $r = $this->client->put('products/' . MagentoClient::sku($v['sku']), ['product' => $body], MagentoClient::ALL);
            if (! $r['ok']) {
                $out['error'] = $storeName . ' refused the variation ' . $v['sku'] . ', so the product itself was not saved: ' . self::failureText($r);

                return $out;
            }
            $childId = (int) (is_array($r['body']) ? ($r['body']['id'] ?? 0) : 0) ?: (int) ($held[$key]['id'] ?? 0) ?: (int) ($standalone[$key] ?? 0);
            if ($childId <= 0) {
                $out['error'] = $storeName . ' saved the variation ' . $v['sku'] . ' but did not say its id. Push again and it is found by its SKU.';

                return $out;
            }
            $out['saved'][$key] = ['sku' => $v['sku'], 'id' => $childId, 'held' => isset($held[$key])];
            if (isset($held[$key]) && (int) ($held[$key]['status'] ?? 1) === 2) {
                $out['back'][] = implode(' / ', array_map(fn ($t) => trim((string) $v['values'][$t]), $types)) . ' (' . $v['sku'] . ')';
            }
            if ($v['image'] !== null) {
                $gallery = (new MagentoGallery($this->client))->sync($v['sku'], [$v['image']], (string) $body['name']);
                $out['dropped'] += $gallery['dropped'];
                if ($gallery['error'] !== null) {
                    $out['picture_errors'][] = $v['sku'] . ': ' . $gallery['error'];
                }
            }
        }

        return $out;
    }

    private function childBody(array $parent, array $v, array $types, array $axes, int $setId, float $weight, bool $isNew): array|string
    {
        $labels = array_map(fn ($t) => trim((string) $v['values'][$t]), $types);
        $name = trim((string) $parent['name'] . ' ' . implode(' / ', $labels));
        $attributes = [];
        foreach ($types as $i => $type) {
            $optionId = $axes[$type]['options'][mb_strtolower($labels[$i])] ?? null;
            if ($optionId === null) {
                return 'Magento has no ' . $type . ' value "' . $labels[$i] . '" for the variation ' . $v['sku'] . '.';
            }
            $attributes[] = ['attribute_code' => (string) $axes[$type]['code'], 'value' => (string) $optionId];
        }
        if ($isNew) {
            $attributes[] = ['attribute_code' => 'url_key', 'value' => self::urlKey($name, (string) $v['sku'])];
        }
        $qty = max(0, (int) $v['quantity']);
        $extension = [];
        if ($this->websiteId() !== null) {
            $extension['website_ids'] = [$this->websiteId()];
        }
        $extension['stock_item'] = ['qty' => $qty, 'is_in_stock' => $qty > 0];

        return [
            'sku' => (string) $v['sku'],
            'name' => $name,
            'attribute_set_id' => $setId,
            'type_id' => 'simple',
            'status' => 1,
            'visibility' => 1,
            'price' => (float) $v['price'],
            'weight' => $weight,
            'extension_attributes' => $extension,
            'custom_attributes' => $attributes,
        ];
    }

    private function linkChildren(int $productId, int $parentId, array $children): void
    {
        $store = (int) $this->store->id;
        foreach ($children as $child) {
            $povId = (int) (DB::table('product_variation_values')->where('product_id', $productId)->where('sku', $child['sku'])->value('product_variation_value_id') ?: 0);
            if ($povId === 0) {
                $combo = DB::table('product_variations')->where('product_id', $productId)->where('sku', $child['sku'])->first(['id']);
                if ($combo) {
                    $povId = (int) (DB::table('product_variation_parts')->where('product_variation_id', $combo->id)->orderBy('id')->value('product_variation_value_id') ?: 0);
                }
            }
            if ($povId === 0) {
                continue;
            }
            $rows = MagentoListingLink::query()->where('store_id', $store)->where('product_id', $productId)->whereNotNull('product_variation_value_id')
                ->where(fn ($q) => $q->where('magento_variation_id', $child['id'])->orWhereRaw('LOWER(sku) = ?', [mb_strtolower($child['sku'])]))
                ->orderBy('id')->get();
            $keep = $rows->shift() ?? new MagentoListingLink(['store_id' => $store, 'product_id' => $productId]);
            $keep->fill(['product_variation_value_id' => $povId, 'magento_product_id' => $parentId, 'magento_variation_id' => $child['id'], 'sku' => $child['sku']])->save();
            if ($rows->isNotEmpty()) {
                MagentoListingLink::query()->whereIn('id', $rows->pluck('id')->all())->delete();
            }
        }
    }

    private static function childLabel(array $row, string $parentName): string
    {
        $sku = trim((string) ($row['sku'] ?? ''));
        $name = trim((string) ($row['name'] ?? ''));
        if ($parentName !== '' && str_starts_with($name, $parentName . ' ')) {
            $name = trim(substr($name, strlen($parentName) + 1));
        }

        return $name !== '' && $name !== $sku ? $name . ' (' . $sku . ')' : $sku;
    }

    private function switchNote(array $off, array $back): string
    {
        $parts = [];
        if ($off !== []) {
            $parts[] = 'Switched off on ' . $this->store->store_name . ': ' . implode(', ', $off) . '.';
        }
        if ($back !== []) {
            $parts[] = 'Switched back on at ' . $this->store->store_name . ': ' . implode(', ', $back) . '.';
        }

        return implode(' ', $parts);
    }

    public function rememberHeld(int $productId, iterable $skus): void
    {
        if ((\App\Channels\Push\PushLedger::catalogVariationSkus([$productId])[$productId] ?? []) === []) {
            return;
        }
        $own = DB::table('products')->where('product_id', $productId)->first(['sku']);
        $parent = array_filter([strtolower(trim((string) ($own->sku ?? '')))]);
        $held = [];
        foreach ($skus as $sku) {
            $sku = trim((string) $sku);
            if ($sku !== '' && ! in_array(strtolower($sku), $parent, true)) {
                $held[] = $sku;
            }
        }
        \App\Channels\Listings\ListingVariations::remember('magento', (int) $this->store->id, $productId, $held);
    }

    public function read(int $productId): array
    {
        $none = ['state' => 'missing', 'message' => null, 'magento_id' => null, 'sku' => null, 'status' => MagentoListing::STATUS_MISSING, 'name' => '', 'price' => null, 'quantity' => null, 'images' => 0, 'variations' => [], 'variations_read' => false];
        $denied = null;
        foreach ($this->candidateSkus($productId) as $sku) {
            $r = $this->client->get('products/' . MagentoClient::sku($sku));
            if ($r['ok'] && is_array($r['body']) && (int) ($r['body']['id'] ?? 0) > 0) {
                $body = $r['body'];
                $configurable = ($body['type_id'] ?? '') === 'configurable';
                $name = (string) ($body['name'] ?? '');
                $variations = [];
                $variationsRead = ! $configurable;
                if ($configurable) {
                    $cr = $this->client->get('configurable-products/' . MagentoClient::sku($sku) . '/children');
                    $variationsRead = $cr['ok'] && is_array($cr['body']);
                    foreach ($variationsRead ? $cr['body'] : [] as $child) {
                        if (! is_array($child)) {
                            continue;
                        }
                        $childName = (string) ($child['name'] ?? '');
                        if ($name !== '' && str_starts_with($childName, $name . ' ')) {
                            $childName = substr($childName, strlen($name) + 1);
                        }
                        $variations[] = [
                            'sku' => (string) ($child['sku'] ?? ''),
                            'name' => $childName,
                            'price' => isset($child['price']) && is_numeric($child['price']) ? (float) $child['price'] : null,
                            'quantity' => self::stockQty($child),
                            'status' => self::statusWord($child['status'] ?? 2),
                        ];
                    }
                }

                return [
                    'state' => 'found', 'message' => null, 'magento_id' => (int) $body['id'], 'sku' => $sku,
                    'status' => self::statusWord($body['status'] ?? 2), 'name' => $name,
                    'price' => ! $configurable && isset($body['price']) && is_numeric($body['price']) ? (float) $body['price'] : null,
                    'quantity' => $configurable ? null : self::stockQty($body),
                    'images' => is_array($body['media_gallery_entries'] ?? null) ? count($body['media_gallery_entries']) : 0,
                    'variations' => $variations,
                    'variations_read' => $variationsRead,
                ];
            }
            if ($r['ok'] || MagentoAnswer::isMissing($r)) {
                continue;
            }
            $denied = (int) $r['status'] === 0 ? 'The store could not be reached.' : self::failureText($r);
        }
        if ($denied !== null) {
            return ['state' => 'unreachable', 'message' => $denied, 'status' => null] + $none;
        }

        return $none;
    }

    private static function stockQty(array $product): ?int
    {
        $qty = $product['extension_attributes']['stock_item']['qty'] ?? null;

        return is_numeric($qty) ? (int) $qty : null;
    }

    public function setStatus(int $productId, string $status): array
    {
        if (! in_array($status, [MagentoListing::STATUS_PUBLISH, MagentoListing::STATUS_DRAFT], true)) {
            return ['ok' => false, 'message' => 'A product can only be published or set to draft.'];
        }
        $link = MagentoListingLink::query()->where('store_id', $this->store->id)->where('product_id', $productId)->whereNull('product_variation_value_id')->first();
        $sku = trim((string) ($link->sku ?? ''));
        if ($sku === '' && $link) {
            $sku = trim((string) DB::table('products')->where('product_id', $productId)->value('sku'));
        }
        if (! $link || ! $link->magento_product_id || $sku === '') {
            return ['ok' => false, 'message' => 'This product is not on ' . $this->store->store_name . '.'];
        }
        $r = $this->client->put('products/' . MagentoClient::sku($sku), ['product' => ['sku' => $sku, 'status' => $status === MagentoListing::STATUS_PUBLISH ? 1 : 2]], MagentoClient::ALL);
        if (! $r['ok']) {
            if (MagentoAnswer::isMissing($this->client->get('products/' . MagentoClient::sku($sku)))) {
                $this->forgetMissing($productId);

                return ['ok' => false, 'message' => 'This product is no longer on ' . $this->store->store_name . '. Push it to put it back.'];
            }

            return ['ok' => false, 'message' => self::failureText($r)];
        }

        return ['ok' => true, 'message' => $status === MagentoListing::STATUS_PUBLISH
            ? 'Published on ' . $this->store->store_name . '. Customers see it again.'
            : 'Set to draft on ' . $this->store->store_name . '. Customers stop seeing it; it can be published at any time.'];
    }

    private function forgetMissing(int $productId): void
    {
        MagentoListingLink::query()->where('store_id', $this->store->id)->where('product_id', $productId)->delete();
        $listing = MagentoListing::query()->where('store_id', $this->store->id)->where('product_id', $productId)->first();
        $listing?->mirror(MagentoListing::STATUS_MISSING);
    }

    public static function failureText(array $result): string
    {
        return MagentoAnswer::text($result);
    }

    private static function outcome(bool $ok, string $state, string $message, ?int $magentoId = null, int $variations = 0, array $payload = [], ?string $warning = null, ?string $switched = null): array
    {
        return ['ok' => $ok, 'state' => $state, 'message' => $message, 'magento_id' => $magentoId, 'variations' => $variations, 'payload' => $payload, 'warning' => $warning, 'switched' => $switched];
    }
}

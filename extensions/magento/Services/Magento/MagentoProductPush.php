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
        $variations = $this->variations($prod, self::skuOf($prod), $price);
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

    private function variations(object $prod, string $sku, callable $price): array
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
                    'sku' => (string) ($c->sku ?: ($sku . '-' . $c->id)),
                    'price' => $price(\App\Channels\Listings\VariationPrices::base($own, $pid, $c->sku, (float) $c->absolute_price)),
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
                'sku' => (string) ($ov->variant_sku ?: ($sku . '-' . $ov->product_variation_value_id)),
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
            return self::outcome(false, 'failed', 'Variations are not sent to Magento yet.', $verdict['magento_id'], 0, $payload);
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

    private static function outcome(bool $ok, string $state, string $message, ?int $magentoId = null, int $variations = 0, array $payload = [], ?string $warning = null): array
    {
        return ['ok' => $ok, 'state' => $state, 'message' => $message, 'magento_id' => $magentoId, 'variations' => $variations, 'payload' => $payload, 'warning' => $warning, 'switched' => null];
    }
}

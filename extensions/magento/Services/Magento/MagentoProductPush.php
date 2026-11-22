<?php

namespace Extensions\Magento\Services\Magento;

use Extensions\Magento\Models\MagentoListing;
use Extensions\Magento\Models\MagentoListingLink;
use Extensions\Magento\Models\MagentoStore;
use Illuminate\Support\Facades\DB;

class MagentoProductPush
{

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

    public function payload(object $prod, array $overrides = [], ?callable $priceFor = null, ?int $categoryId = null): array
    {
        $price = fn (float $base) => $priceFor ? round((float) $priceFor($base), 2) : round($base, 2);
        $variations = $this->variations($prod, self::skuOf($prod), $price);
        $listing = MagentoListing::query()->where('store_id', $this->store->id)->where('product_id', (int) $prod->product_id)->first();
        $parcel = MagentoListing::parcelFor($listing, $prod);
        $description = \App\Channels\Listings\ListingContent::wrapDescription(
            (string) ($overrides['description'] ?? ($prod->description ?? '')),
            'magento',
            (int) $this->store->id,
            $listing
        );

        $data = [
            'name' => (string) ($overrides['name'] ?? $prod->name),
            'type' => $variations === [] ? 'simple' : 'variable',
            'sku' => self::skuOf($prod),
            'status' => (int) $prod->status === 1 ? 'publish' : 'draft',
            'description' => $description,
            'short_description' => (string) ($overrides['meta_description'] ?? ($prod->meta_description ?? '')),
            'manage_stock' => $variations === [],
            'weight' => (string) $parcel['weight'],
            'dimensions' => ['length' => (string) $parcel['length'], 'width' => (string) $parcel['width'], 'height' => (string) $parcel['height']],
        ];
        if ($variations === []) {
            $data['regular_price'] = (string) $price(MagentoListing::startingPrice($listing, (float) $prod->price, false));
            $data['stock_quantity'] = max(0, (int) $prod->quantity);
        } else {
            $data['attributes'] = $this->attributesFor($variations);
        }
        if ($categoryId) {
            $data['categories'] = [['id' => (int) $categoryId]];
        } elseif ($categoryId === 0) {
            $data['categories'] = [];
        }
        $images = $this->images((int) $prod->product_id);
        if ($images !== []) {
            $data['images'] = array_map(fn ($url) => ['src' => $url], $images);
        }

        return ['product' => $data, 'variations' => $variations, 'images_dropped' => 0];
    }

    private function attributesFor(array $variations): array
    {
        $axes = [];
        foreach ($variations as $v) {
            foreach ($v['attributes'] as $a) {
                $axes[$a['name']][$a['option']] = true;
            }
        }
        $out = [];
        foreach ($axes as $name => $options) {
            $out[] = ['name' => $name, 'visible' => true, 'variation' => true, 'options' => array_keys($options)];
        }

        return $out;
    }

    private function variations(object $prod, string $sku, callable $price): array
    {
        $langId = (int) config('catalog.default_language_id');
        $pid = (int) $prod->product_id;
        $fallbackImage = trim((string) ($prod->image ?? '')) !== '' ? self::imageUrl((string) $prod->image) : null;
        $imageOf = fn (?string $path) => trim((string) $path) !== '' ? ['src' => self::imageUrl((string) $path)] : ($fallbackImage ? ['src' => $fallbackImage] : null);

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
                $attrs = [];
                foreach ($values->get($c->id) ?? [] as $v) {
                    $attrs[] = ['name' => (string) $v->variation_type_name, 'option' => (string) $v->value_name];
                }
                $row = [
                    'sku' => (string) ($c->sku ?: ($sku . '-' . $c->id)),
                    'regular_price' => (string) $price(\App\Channels\Listings\VariationPrices::base($own, $pid, $c->sku, (float) $c->absolute_price)),
                    'manage_stock' => true,
                    'stock_quantity' => max(0, (int) $c->quantity),
                    'attributes' => $attrs,
                ];
                if ($img = $imageOf($c->image ?? null)) {
                    $row['image'] = $img;
                }
                $out[] = $row;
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
            $row = [
                'sku' => (string) ($ov->variant_sku ?: ($sku . '-' . $ov->product_variation_value_id)),
                'regular_price' => (string) $price(\App\Channels\Listings\VariationPrices::base($own, $pid, $ov->variant_sku, $variantPrice)),
                'manage_stock' => true,
                'stock_quantity' => max(0, (int) $ov->variant_qty),
                'attributes' => [['name' => (string) $ov->variation_type_name, 'option' => (string) $ov->variation_value_name]],
            ];
            if ($img = $imageOf(null)) {
                $row['image'] = $img;
            }
            $out[] = $row;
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

        return array_map([\App\Support\Catalog\ProductImages::class, 'url'], \App\Services\Media\ImageCache::pushPaths($paths));
    }

    private function ownImageOrder(int $productId): ?array
    {
        return MagentoListing::query()
            ->where('store_id', $this->store->id)
            ->where('product_id', $productId)
            ->value('image_order');
    }

    public static function imageUrl(string $path): string
    {
        return \App\Services\Media\ImageCache::publicUrl(\App\Services\Media\ImageCache::path($path, \App\Services\Media\ImageCache::PUSH) ?? $path);
    }

    public function reconcileLink(int $productId): array
    {
        $store = (int) $this->store->id;
        $link = MagentoListingLink::query()->where('store_id', $store)->where('product_id', $productId)->whereNull('product_variation_value_id')->first();
        $found = null;
        $foundSku = null;
        $foundType = '';
        $foundAttributes = [];
        $denied = null;
        foreach ($this->candidateSkus($productId) as $sku) {
            $r = $this->client->get('wc/v3/products', ['sku' => $sku, 'status' => 'any', '_fields' => 'id,sku,type,status,attributes']);
            if ($r['ok'] && is_array($r['body'])) {
                $hit = collect($r['body'])->first(fn ($p) => is_array($p) && strcasecmp((string) ($p['sku'] ?? ''), $sku) === 0);
                if ($hit) {
                    $found = (int) $hit['id'];
                    $foundSku = $sku;
                    $foundType = (string) ($hit['type'] ?? '');
                    $foundAttributes = array_values(array_filter((array) ($hit['attributes'] ?? []), 'is_array'));
                    break;
                }
                continue;
            }
            $denied = (int) $r['status'] === 0
                ? $this->store->store_name . ' could not be reached, so nothing was checked or changed.'
                : $this->store->store_name . ' answered ' . $r['status'] . ' instead of saying whether the product exists: ' . \App\Support\ChannelAnswer::errorText('Magento', $r);
        }
        if ($found === null && $denied !== null) {
            return ['state' => 'unreachable', 'magento_id' => null, 'sku' => null, 'message' => $denied];
        }
        if ($found === null) {
            if ($link) {
                MagentoListingLink::query()->where('store_id', $store)->where('product_id', $productId)->delete();

                return ['state' => 'lost', 'magento_id' => null, 'sku' => null, 'message' => null];
            }

            return ['state' => 'new', 'magento_id' => null, 'sku' => null, 'message' => null];
        }
        $holdsNone = $foundType !== '' && $foundType !== 'variable';
        if ($link && (int) $link->magento_product_id === $found) {
            if ($holdsNone) {
                $this->rememberHeld($productId, []);
            }

            return ['state' => 'confirmed', 'magento_id' => $found, 'sku' => $foundSku, 'message' => null, 'attributes' => $foundAttributes];
        }
        $was = $link !== null;
        if ($clash = $this->linkProductTo($productId, $found, $foundSku)) {
            return ['state' => 'blocked', 'magento_id' => $found, 'sku' => $foundSku, 'message' => $clash];
        }
        if ($holdsNone) {
            $this->rememberHeld($productId, []);
        }

        return ['state' => $was ? 'repointed' : 'adopted', 'magento_id' => $found, 'sku' => $foundSku, 'message' => null, 'attributes' => $foundAttributes];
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
        $payload = $this->payload($prod, $overrides, $priceFor, $categoryId);
        $verdict = $this->reconcileLink($productId);
        if (in_array($verdict['state'], ['blocked', 'unreachable'], true)) {
            return self::outcome(false, $verdict['state'], (string) $verdict['message'], null, 0, $payload);
        }
        $link = MagentoListingLink::query()->where('store_id', $this->store->id)->where('product_id', $productId)->whereNull('product_variation_value_id')->first();

        $heldRows = null;
        $renames = [];
        $warning = null;
        if ($link && $link->magento_product_id) {
            $magentoId = (int) $link->magento_product_id;
            if ($payload['variations'] !== []) {
                $read = $this->heldVariations($magentoId);
                if ($read['error'] !== null) {
                    return self::outcome(false, 'failed', $read['error'], $magentoId, 0, $payload);
                }
                $heldRows = $read['rows'];
                $plan = MagentoVariationNames::plan((array) ($verdict['attributes'] ?? []), $heldRows, $payload['product']['attributes'] ?? [], $payload['variations'], (string) $this->store->store_name);
                if ($plan['refusal'] !== null) {
                    return self::outcome(false, 'failed', $plan['refusal'], $magentoId, 0, $payload);
                }
                if ($plan['attributes'] === null) {
                    unset($payload['product']['attributes']);
                } else {
                    $payload['product']['attributes'] = $plan['attributes'];
                }
                $payload['variations'] = $plan['variations'];
                $renames = $plan['others'];
                $warning = $plan['skipped'] !== null ? 'Variation names were not changed: ' . $plan['skipped'] . '.' : null;
            }
            $r = $this->sendProduct('PUT', 'wc/v3/products/' . $magentoId, $payload);
            if (! $r['ok']) {
                return self::outcome(false, 'failed', self::failureText($r), $magentoId, 0, $payload);
            }
            $state = 'updated';
        } else {
            $r = $this->sendProduct('POST', 'wc/v3/products', $payload);
            if (! $r['ok'] || ! isset($r['body']['id'])) {
                return self::outcome(false, 'failed', self::failureText($r), null, 0, $payload);
            }
            $magentoId = (int) $r['body']['id'];
            if ($clash = $this->linkProductTo($productId, $magentoId, self::skuOf($prod))) {
                return self::outcome(false, 'blocked', "Created on the store as {$magentoId}, but {$clash}", $magentoId, 0, $payload);
            }
            $state = 'created';
        }

        $variationNote = '';
        $switchNote = '';
        if ($payload['variations'] !== []) {
            $v = $this->pushVariations($productId, $magentoId, $payload['variations'], $heldRows, $renames);
            if ($v['error'] !== null) {
                return self::outcome(false, 'failed', ucfirst($state) . ' on ' . $this->store->store_name . ', but the variations were refused: ' . $v['error'], $magentoId, $v['done'], $payload);
            }
            $variationNote = ' ' . $v['done'] . ' ' . ($v['done'] === 1 ? 'variation' : 'variations') . ' sent.';
            $switchNote = $this->switchNote($v['off'], $v['back']);
        }
        $this->store->forceFill(['last_stock_push_at' => now()])->save();
        $imageNote = ($payload['product']['images'] ?? []) === [] && $payload['images_dropped'] > 0
            ? ' Without images: ' . $this->store->store_name . ' could not fetch them from VentaSync\'s address (' . rtrim((string) config('app.url'), '/') . '). Once that address is reachable from the store, push again and they go up.'
            : '';

        return self::outcome(true, $state, ucfirst($state) . ' on ' . $this->store->store_name . '.' . $variationNote . ($switchNote !== '' ? ' ' . $switchNote : '') . $imageNote . ($warning !== null ? ' ' . $warning : ''), $magentoId, count($payload['variations']), $payload, $warning)
            + ['switched' => $switchNote !== '' ? $switchNote : null];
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

    private static function variationLabel(array $row): string
    {
        $sku = trim((string) ($row['sku'] ?? ''));
        $name = collect((array) ($row['attributes'] ?? []))->map(fn ($a) => is_array($a) ? trim((string) ($a['option'] ?? '')) : '')->filter()->implode(' / ');

        return $name !== '' ? $name . ($sku !== '' ? ' (' . $sku . ')' : '') : ($sku !== '' ? $sku : '#' . (int) ($row['id'] ?? 0));
    }

    // WordPress fetches images itself and refuses unreachable addresses; retry once without images.
    private function sendProduct(string $method, string $path, array &$payload): array
    {
        $r = $method === 'PUT' ? $this->client->put($path, $payload['product']) : $this->client->post($path, $payload['product']);
        if ($r['ok'] || ($payload['product']['images'] ?? []) === [] || ! self::isImageRefusal($r)) {
            $payload['images_dropped'] = 0;

            return $r;
        }
        $payload['images_dropped'] = count($payload['product']['images']);
        unset($payload['product']['images']);

        return $method === 'PUT' ? $this->client->put($path, $payload['product']) : $this->client->post($path, $payload['product']);
    }

    private static function isImageRefusal(array $result): bool
    {
        $body = $result['body'] ?? [];
        $raw = is_array($body) ? json_encode($body) : (string) $body;

        return stripos($raw, 'magento_product_image_upload_error') !== false || stripos($raw, 'Error getting remote image') !== false;
    }

    private function heldVariations(int $magentoId): array
    {
        $rows = [];
        $page = 1;
        do {
            $r = $this->client->get('wc/v3/products/' . $magentoId . '/variations', ['per_page' => 100, 'page' => $page, '_fields' => 'id,sku,status,attributes']);
            if (! $r['ok'] || ! is_array($r['body'])) {
                return ['rows' => [], 'error' => self::failureText($r)];
            }
            foreach ($r['body'] as $row) {
                if (is_array($row) && isset($row['id'])) {
                    $rows[] = $row;
                }
            }
            $pages = $this->client->totalPages($r);
            $page++;
        } while ($page <= $pages && count($r['body']) > 0);

        return ['rows' => $rows, 'error' => null];
    }

    private function pushVariations(int $productId, int $magentoId, array $variations, ?array $rows = null, array $renames = []): array
    {
        if ($rows === null) {
            $read = $this->heldVariations($magentoId);
            if ($read['error'] !== null) {
                return ['done' => 0, 'error' => $read['error'], 'off' => [], 'back' => []];
            }
            $rows = $read['rows'];
        }
        $existing = [];
        $byId = [];
        $held = [];
        foreach ($rows as $row) {
            $existing[strtolower((string) ($row['sku'] ?? ''))] = (int) $row['id'];
            $byId[(int) $row['id']] = $row;
            $held[] = (string) ($row['sku'] ?? '');
        }
        $isPrivate = fn (int $id) => strtolower((string) ($byId[$id]['status'] ?? '')) === 'private';

        $create = [];
        $update = [];
        $sentIds = [];
        $toOff = [];
        $toBack = [];
        foreach ($variations as $v) {
            $id = $existing[strtolower($v['sku'])] ?? null;
            if ($id) {
                $sentIds[$id] = true;
                if ($isPrivate($id)) {
                    $v['status'] = 'publish';
                    $toBack[$id] = self::variationLabel($byId[$id]);
                }
                $update[] = ['id' => $id] + $v;
            } else {
                $create[] = $v;
            }
        }
        $hidden = \App\Channels\Listings\ListingVariations::hidden('magento', (int) $this->store->id, [$productId]);
        foreach ($byId as $id => $row) {
            if (isset($sentIds[$id]) || $isPrivate($id) || trim((string) ($row['sku'] ?? '')) === '') {
                continue;
            }
            if (! \App\Channels\Listings\ListingVariations::allows($hidden, $productId, (string) $row['sku'])) {
                $toOff[$id] = self::variationLabel($row);
            }
        }
        $renameOnly = [];
        foreach ($renames as $rename) {
            if (isset($toOff[(int) $rename['id']])) {
                $rename['status'] = 'private';
            }
            $update[] = $rename;
            $renameOnly[(int) $rename['id']] = true;
        }
        foreach (array_keys($toOff) as $id) {
            if (! isset($renameOnly[$id])) {
                $update[] = ['id' => $id, 'status' => 'private'];
                $renameOnly[$id] = true;
            }
        }
        $off = [];
        $back = [];
        $done = 0;
        foreach (array_chunk($create, 100) as $chunk) {
            $r = $this->client->post('wc/v3/products/' . $magentoId . '/variations/batch', ['create' => $chunk]);
            if (! $r['ok']) {
                return ['done' => $done, 'error' => self::failureText($r), 'off' => $off, 'back' => $back];
            }
            $refused = null;
            foreach ((array) ($r['body']['create'] ?? []) as $made) {
                if (! empty($made['error'])) {
                    $refused ??= (string) ($made['error']['message'] ?? 'a variation was refused');
                    continue;
                }
                $held[] = (string) ($made['sku'] ?? '');
                $this->linkVariation($productId, $magentoId, (int) $made['id'], (string) ($made['sku'] ?? ''));
                $done++;
            }
            if ($refused !== null) {
                $this->rememberHeld($productId, $held);

                return ['done' => $done, 'error' => $refused, 'off' => $off, 'back' => $back];
            }
        }
        $this->rememberHeld($productId, $held);
        foreach (array_chunk($update, 100) as $chunk) {
            $r = $this->client->post('wc/v3/products/' . $magentoId . '/variations/batch', ['update' => $chunk]);
            if (! $r['ok']) {
                return ['done' => $done, 'error' => self::failureText($r), 'off' => $off, 'back' => $back];
            }
            $refused = null;
            $switchRefused = [];
            foreach ((array) ($r['body']['update'] ?? []) as $made) {
                $id = (int) ($made['id'] ?? 0);
                if (! empty($made['error'])) {
                    $why = trim((string) ($made['error']['message'] ?? ''));
                    if (isset($toOff[$id])) {
                        $switchRefused[] = $toOff[$id] . ' could not be switched off: ' . ($why !== '' ? $why : 'no reason was given');
                    } elseif (isset($toBack[$id])) {
                        $switchRefused[] = $toBack[$id] . ' could not be switched back on: ' . ($why !== '' ? $why : 'no reason was given');
                    } else {
                        $refused ??= $why !== '' ? $why : 'a variation was refused';
                    }
                    continue;
                }
                if (isset($toOff[$id])) {
                    $off[] = $toOff[$id];
                }
                if (isset($toBack[$id])) {
                    $back[] = $toBack[$id];
                }
                if (isset($renameOnly[$id])) {
                    continue;
                }
                $this->linkVariation($productId, $magentoId, $id, (string) ($made['sku'] ?? ''));
                $done++;
            }
            if ($refused !== null || $switchRefused !== []) {
                return ['done' => $done, 'error' => implode('; ', array_merge($refused !== null ? [$refused] : [], $switchRefused)), 'off' => $off, 'back' => $back];
            }
        }

        return ['done' => $done, 'error' => null, 'off' => $off, 'back' => $back];
    }

    private function linkVariation(int $productId, int $magentoId, int $variationId, string $sku): void
    {
        $povId = (int) (DB::table('product_variation_values')->where('product_id', $productId)->where('sku', $sku)->value('product_variation_value_id') ?: 0);
        if ($povId === 0) {
            $combo = DB::table('product_variations')->where('product_id', $productId)->where('sku', $sku)->first(['id']);
            if ($combo) {
                $povId = (int) (DB::table('product_variation_parts')->where('product_variation_id', $combo->id)->value('product_variation_value_id') ?: 0);
            }
        }
        if ($povId === 0) {
            return;
        }
        MagentoListingLink::query()->updateOrCreate(
            ['store_id' => $this->store->id, 'product_id' => $productId, 'product_variation_value_id' => $povId],
            ['magento_product_id' => $magentoId, 'magento_variation_id' => $variationId, 'sku' => $sku]
        );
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
            $r = $this->client->get('wc/v3/products', ['sku' => $sku, 'status' => 'any']);
            if ($r['ok'] && is_array($r['body'])) {
                $body = collect($r['body'])->first(fn ($p) => is_array($p) && strcasecmp((string) ($p['sku'] ?? ''), $sku) === 0);
                if (! $body) {
                    continue;
                }
                $variations = [];
                $variationsRead = ($body['type'] ?? '') !== 'variable';
                if (($body['type'] ?? '') === 'variable') {
                    $vr = $this->client->get('wc/v3/products/' . (int) $body['id'] . '/variations', ['per_page' => 100]);
                    $variationsRead = $vr['ok'] && is_array($vr['body']) && $this->client->totalPages($vr) <= 1;
                    foreach ((array) ($vr['ok'] ? $vr['body'] : []) as $v) {
                        $variations[] = [
                            'sku' => (string) ($v['sku'] ?? ''),
                            'name' => collect((array) ($v['attributes'] ?? []))->pluck('option')->filter()->implode(' / '),
                            'price' => isset($v['price']) && $v['price'] !== '' ? (float) $v['price'] : null,
                            'quantity' => isset($v['stock_quantity']) ? (int) $v['stock_quantity'] : null,
                            'status' => (string) ($v['status'] ?? 'publish'),
                        ];
                    }
                }

                return [
                    'state' => 'found', 'message' => null, 'magento_id' => (int) $body['id'], 'sku' => $sku,
                    'status' => (string) ($body['status'] ?? 'publish'), 'name' => (string) ($body['name'] ?? ''),
                    'price' => isset($body['price']) && $body['price'] !== '' ? (float) $body['price'] : null,
                    'quantity' => isset($body['stock_quantity']) ? (int) $body['stock_quantity'] : null,
                    'images' => is_array($body['images'] ?? null) ? count($body['images']) : 0,
                    'variations' => $variations,
                    'variations_read' => $variationsRead,
                ];
            }
            $denied = (int) $r['status'] === 0 ? 'The store could not be reached.' : self::failureText($r);
        }
        if ($denied !== null) {
            return ['state' => 'unreachable', 'message' => $denied, 'status' => null] + $none;
        }

        return $none;
    }

    public function setStatus(int $productId, string $status): array
    {
        $link = MagentoListingLink::query()->where('store_id', $this->store->id)->where('product_id', $productId)->whereNull('product_variation_value_id')->first();
        if (! $link || ! $link->magento_product_id) {
            return ['ok' => false, 'message' => 'This product is not on ' . $this->store->store_name . '.'];
        }
        $r = $this->client->put('wc/v3/products/' . (int) $link->magento_product_id, ['status' => $status]);
        if (! $r['ok']) {
            return ['ok' => false, 'message' => self::failureText($r)];
        }

        return ['ok' => true, 'message' => $status === 'publish'
            ? 'Published on ' . $this->store->store_name . '. Customers see it again.'
            : 'Set to draft on ' . $this->store->store_name . '. Customers stop seeing it; it can be published at any time.'];
    }

    public static function failureText(array $result): string
    {
        $body = $result['body'] ?? [];
        $raw = is_array($body) ? json_encode($body) : (string) $body;
        if (stripos($raw, 'product_invalid_sku') !== false || stripos($raw, 'Invalid or duplicated SKU') !== false) {
            return 'Magento already has a product with this SKU that this Master Catalog product is not linked to. Press Push again and it will find that product and link to it.';
        }
        if (stripos($raw, 'magento_product_image_upload_error') !== false || stripos($raw, 'Error getting remote image') !== false) {
            return 'Magento could not fetch an image from VentaSync. It reads images over the web from the address VentaSync publishes, so that address must be reachable from the store.';
        }

        return \App\Support\ChannelAnswer::errorText('Magento', $result);
    }

    private static function outcome(bool $ok, string $state, string $message, ?int $magentoId = null, int $variations = 0, array $payload = [], ?string $warning = null): array
    {
        return ['ok' => $ok, 'state' => $state, 'message' => $message, 'magento_id' => $magentoId, 'variations' => $variations, 'payload' => $payload, 'warning' => $warning];
    }
}

<?php

namespace Extensions\OpenCart\Services\OpenCart;

use Extensions\OpenCart\Models\OpenCartListing;
use Extensions\OpenCart\Models\OpenCartListingLink;
use Extensions\OpenCart\Models\OpenCartStore;
use Extensions\OpenCart\Models\OpenCartSyncLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class OpenCartProductPush
{
    private OpenCartClient $client;
    private OpenCartStore $store;

    public function __construct(OpenCartClient $client, OpenCartStore $store)
    {
        $this->client = $client;
        $this->store = $store;
    }

    public function push(array $productIds): array
    {
        $langId = (int) config('catalog.default_language_id');
        $updated = 0;
        $created = 0;
        $failed = 0;
        $errors = [];
        $outcomes = [];
        $notices = [];

        $productIds = array_values(array_unique(array_filter(array_map('intval', $productIds), fn ($v) => $v > 0)));
        $listings = OpenCartListing::query()->where('store_id', $this->store->id)
            ->whereIn('product_id', $productIds ?: [0])->get()->keyBy(fn ($l) => (int) $l->product_id);
        $links = OpenCartListingLink::where('store_id', $this->store->id)
            ->whereIn('product_id', $listings->keys()->all() ?: [0])
            ->orderByRaw('unlinked_at IS NULL')->orderBy('id')
            ->get()
            ->keyBy(fn ($l) => (int) $l->product_id);

        $refuse = function (int $pid, string $error) use (&$failed, &$errors, &$outcomes) {
            $failed++;
            $errors[] = ['product_id' => $pid, 'error' => $error];
            $outcomes[$pid] = $error;
        };

        $toUpdate = [];
        $toCreate = [];
        foreach ($productIds as $pid) {
            if (! $listings->has($pid)) {
                $failed++;
                $errors[] = ['product_id' => $pid, 'error' => \App\Channels\Listings\AddToStore::NOT_ON_STORE];
                continue;
            }
            if ($links->has($pid)) {
                $toUpdate[] = $pid;
            } else {
                $toCreate[] = $pid;
            }
        }

        $readiness = OpenCartListingReadiness::forProducts(array_merge($toUpdate, $toCreate));
        $staleLinks = [];

        foreach (array_chunk($toUpdate, 50) as $chunk) {
            $products = [];
            $chunkMap = [];

            foreach ($chunk as $pid) {
                $product = DB::table('products')->where('product_id', $pid)->first();
                if (! $product) {
                    $refuse($pid, 'Product not found');
                    continue;
                }
                if (! ($readiness[$pid]['ready'] ?? false)) {
                    $refuse($pid, \App\Channels\Listings\CatalogGaps::refusal($readiness[$pid] ?? ['missing' => []]));
                    continue;
                }

                $openCartPid = (int) $links->get($pid)->opencart_product_id;
                $productData = ['product_id' => $openCartPid] + $this->listingPayload($product, $listings->get($pid), $langId);
                unset($productData['length'], $productData['width'], $productData['height']);

                $products[] = $productData;
                $chunkMap[$openCartPid] = $pid;
            }

            if (empty($products)) {
                continue;
            }

            $resp = $this->client->bulkUpdateProducts($products);
            $data = $resp['body']['data'] ?? null;

            if (empty($resp['ok']) || ! is_array($data) || $data === []) {
                Log::warning('OpenCart bulk update failed', ['store' => $this->store->id, 'status' => $resp['status'] ?? 0]);
                $error = $resp['body']['error'] ?? null;
                $reason = is_string($error) && trim($error) !== '' ? $error : ('OpenCart did not answer the update' . (($resp['status'] ?? 0) ? ' (HTTP ' . (int) $resp['status'] . ')' : '') . '.');
                foreach ($chunkMap as $pid) {
                    $refuse($pid, $reason);
                }
                continue;
            }
            $answered = [];
            foreach ($data as $r) {
                $openCartPid = (int) ($r['product_id'] ?? 0);
                $pid = $chunkMap[$openCartPid] ?? null;
                if ($pid === null) {
                    continue;
                }
                $answered[$pid] = true;
                if (! empty($r['success'])) {
                    $updated++;
                    $outcomes[$pid] = null;
                    $this->noteIgnoredCategories($notices, $pid, $r['ignored_category_ids'] ?? null);
                    $link = $links->get($pid);
                    if ($link->unlinked_at !== null) {
                        $link->forceFill(['unlinked_at' => null])->save();
                    }
                } else {
                    $staleLinks[] = $pid;
                }
            }
            foreach ($chunkMap as $pid) {
                if (! isset($answered[$pid])) {
                    $refuse($pid, 'OpenCart gave no answer for it.');
                }
            }
        }

        if (! empty($staleLinks)) {
            OpenCartListingLink::where('store_id', $this->store->id)
                ->whereIn('product_id', $staleLinks)
                ->delete();
            $toCreate = array_merge($toCreate, $staleLinks);
        }

        foreach ($toCreate as $pid) {
            $product = DB::table('products')->where('product_id', $pid)->first();
            if (! $product) {
                $refuse($pid, 'Product not found');
                continue;
            }
            if (! ($readiness[$pid]['ready'] ?? false)) {
                $refuse($pid, \App\Channels\Listings\CatalogGaps::refusal($readiness[$pid] ?? ['missing' => []]));
                continue;
            }

            try {
                $payload = $this->createPayload($product, $listings->get($pid), $langId);
                $resp = $this->client->createProduct($payload);

                if (! empty($resp['ok']) && ! empty($resp['body']['success'])) {
                    $openCartProductId = (int) ($resp['body']['data']['product_id'] ?? 0);

                    if ($openCartProductId > 0) {
                        OpenCartListingLink::updateOrCreate(
                            ['store_id' => $this->store->id, 'opencart_product_id' => $openCartProductId],
                            ['product_id' => $pid, 'sku' => $payload['sku'] ?? '', 'unlinked_at' => null]
                        );
                        $created++;
                        $outcomes[$pid] = null;
                        $this->noteIgnoredCategories($notices, $pid, $resp['body']['data']['ignored_category_ids'] ?? null);
                    } else {
                        $refuse($pid, 'No product_id returned');
                    }
                } else {
                    $error = $resp['body']['error'] ?? null;
                    $refuse($pid, is_string($error) && trim($error) !== '' ? $error : 'Unknown error');
                }
            } catch (\Throwable $e) {
                $refuse($pid, $e->getMessage());
            }
        }

        $this->recordOutcomes($outcomes, $listings);

        return compact('updated', 'created', 'failed', 'errors', 'notices');
    }

    private function noteIgnoredCategories(array &$notices, int $pid, mixed $ignored): void
    {
        $ids = array_values(array_filter(array_map('intval', is_array($ignored) ? $ignored : []), fn ($v) => $v > 0));
        if ($ids !== []) {
            $notices[$pid] = implode(' ', array_map(fn ($id) => "Category {$id} is no longer on this OpenCart store. Refresh categories.", $ids));
        }
    }

    private function recordOutcomes(array $outcomes, \Illuminate\Support\Collection $listings): void
    {
        $states = OpenCartListingStates::for((int) $this->store->id);
        foreach ($outcomes as $pid => $error) {
            $listing = $listings->get($pid);
            if ($listing === null) {
                continue;
            }
            if ($error !== null) {
                $states->recordOutcome((int) $pid, $error);
                continue;
            }
            $listing->forceFill([
                'last_pushed_at' => now(), 'last_push_source' => 'listing', 'last_push_error' => null, 'last_push_failed_at' => null,
                'last_push_settings' => ['markup_percent' => $listing->markup_percent, 'markup_fixed' => $listing->markup_fixed, 'overrides' => array_keys($listing->overrides())],
            ])->save();
        }
    }

    private function listingPayload(object $product, OpenCartListing $listing, int $langId): array
    {
        $pid = (int) $product->product_id;
        $desc = DB::table('product_descriptions')->where('product_id', $pid)->where('language_id', $langId)->first();
        $hasVariations = OpenCartListing::catalogHasVariations($pid);
        $base = $listing->itemPriceFor((float) $product->price, $hasVariations);
        $overrides = $listing->overrides();
        $parcel = $listing->parcelFor($product);

        $mfgName = '';
        if ((int) $product->brand_id > 0) {
            $mfgName = (string) (DB::table('brands')->where('brand_id', (int) $product->brand_id)->value('name') ?? '');
        }

        $payload = [
            'quantity' => (int) $product->quantity,
            'price' => (string) $base,
            'cost' => (string) ($product->cost ?? 0),
            'cost_amount' => (string) ($product->cost_amount ?? 0),
            'cost_percentage' => (string) ($product->cost_percentage ?? 0),
            'cost_additional' => (string) ($product->cost_additional ?? 0),
            'status' => (int) $product->status,
            'name' => (string) ($overrides['name'] ?? ($desc->name ?? '')),
            'description' => \App\Channels\Listings\ListingContent::wrapDescription(
                (string) ($overrides['description'] ?? ($desc->description ?? '')), 'opencart', (int) $this->store->id, $listing
            ),
            'sku' => $product->sku ?? '',
            'model' => $product->sku ?? '',
            'weight' => (string) $parcel['weight'],
            'length' => $parcel['length'],
            'width' => $parcel['width'],
            'height' => $parcel['height'],
            'manufacturer_name' => $mfgName,
        ];
        if ($mfgName === '') {
            unset($payload['manufacturer_name']);
        }
        if (($categoryId = OpenCartListing::categoryFor($listing)) !== null) {
            $payload['category_ids'] = [$categoryId];
        }

        $images = $this->listingImages($pid, $listing);
        if ($images !== []) {
            $main = array_shift($images);
            $payload['image'] = $main['image'];
            if (isset($main['image_data'])) {
                $payload['image_data'] = $main['image_data'];
                $payload['image_filename'] = $main['image_filename'];
            }
            if ($images !== []) {
                $payload['images'] = array_map(fn (array $img, int $i) => $img + ['sort_order' => $i + 1], $images, array_keys($images));
            }
        }

        $variations = $this->buildVariationsPayload($pid, $langId, $listing, $base);
        if (! empty($variations)) {
            $payload['options'] = $variations;
        }

        return $payload;
    }

    private function listingImages(int $productId, OpenCartListing $listing): array
    {
        $sending = \App\Channels\Listings\ListingImages::sending(\App\Support\Catalog\ProductImages::paths($productId, $listing->image_order), $listing);
        $stamped = \App\Services\Media\ListingWatermark::paths($sending, $listing, 'opencart', (int) $this->store->id);
        $out = [];
        foreach ($sending as $i => $original) {
            $path = (string) ($stamped[$i] ?? $original);
            $entry = ['image' => $original];
            $encoded = $this->encodeImage($path);
            if ($encoded) {
                $entry['image_data'] = $encoded;
                $entry['image_filename'] = $path === $original ? basename($original) : pathinfo($original, PATHINFO_FILENAME) . '-w.jpg';
            }
            $out[] = $entry;
        }

        return $out;
    }

    private function createPayload(object $product, OpenCartListing $listing, int $langId): array
    {
        $productId = (int) $product->product_id;
        $desc = DB::table('product_descriptions')->where('product_id', $productId)->where('language_id', $langId)->first();

        $payload = $this->listingPayload($product, $listing, $langId);
        $payload['price'] = (float) $payload['price'];
        $payload['weight'] = (float) $payload['weight'];
        $payload += [
            'subtract' => (int) ($product->subtract_stock ?? 1),
            'meta_title' => $desc->meta_title ?? '',
            'meta_description' => $desc->meta_description ?? '',
            'tag' => $desc->tag ?? '',
        ];

        return $payload;
    }

    private function variationDelta(object $value, int $productId, float $catalogBase, float $pushedBase, OpenCartListing $listing, array $own): array
    {
        if ((float) ($value->absolute_price ?? 0) > 0) {
            $catalogPrice = (float) $value->absolute_price;
        } else {
            $step = (float) ($value->price ?? 0);
            $catalogPrice = ($value->price_prefix ?? '+') === '-' ? $catalogBase - $step : $catalogBase + $step;
        }
        $price = $listing->priceFor(\App\Channels\Listings\VariationPrices::base($own, $productId, $value->sku ?? null, $catalogPrice));
        $delta = round($price - $pushedBase, 4);

        return ['price' => abs($delta), 'price_prefix' => $delta >= 0 ? '+' : '-'];
    }

    private function buildVariationsPayload(int $productId, int $langId, OpenCartListing $listing, float $pushedBase): array
    {
        $catalogBase = (float) DB::table('products')->where('product_id', $productId)->value('price');
        $own = \App\Channels\Listings\VariationPrices::forProducts('opencart', (int) $this->store->id, [$productId]);

        $productVariationTypes = DB::table('product_variation_types AS po')
            ->join('variation_type_descriptions AS od', function ($join) use ($langId) {
                $join->on('po.variation_type_id', '=', 'od.variation_type_id')
                    ->where('od.language_id', '=', $langId);
            })
            ->join('variation_types AS o', 'po.variation_type_id', '=', 'o.variation_type_id')
            ->where('po.product_id', $productId)
            ->select('po.product_variation_type_id', 'po.variation_type_id', 'po.required', 'od.name AS variation_type_name', 'o.type')
            ->get();

        if ($productVariationTypes->isEmpty()) {
            return [];
        }

        $variationsPayload = [];
        foreach ($productVariationTypes as $po) {
            $values = DB::table('product_variation_values AS pov')
                ->join('variation_value_descriptions AS ovd', function ($join) use ($langId) {
                    $join->on('pov.variation_value_id', '=', 'ovd.variation_value_id')
                        ->where('ovd.language_id', '=', $langId);
                })
                ->where('pov.product_variation_type_id', (int) $po->product_variation_type_id)
                ->select(
                    'ovd.name', 'pov.sku', 'pov.quantity', 'pov.subtract_stock',
                    'pov.price', 'pov.price_prefix', 'pov.absolute_price', 'pov.absolute_cost',
                    'pov.weight', 'pov.weight_prefix',
                    'pov.points', 'pov.points_prefix'
                )
                ->get();

            $variationsPayload[] = [
                'option_name' => $po->variation_type_name,
                'type' => $po->type,
                'required' => (int) $po->required,
                'values' => $values->map(function ($v) use ($productId, $catalogBase, $pushedBase, $listing, $own) {
                    $absCost = (float) ($v->absolute_cost ?? 0);

                    return [
                        'name' => $v->name,
                        'sku' => $v->sku ?? '',
                        'quantity' => (int) $v->quantity,
                        'subtract' => (int) $v->subtract_stock,
                        ...$this->variationDelta($v, $productId, $catalogBase, $pushedBase, $listing, $own),
                        'weight' => (float) $v->weight,
                        'weight_prefix' => $v->weight_prefix ?? '+',
                        'points' => (int) $v->points,
                        'points_prefix' => $v->points_prefix ?? '+',
                        'cost' => $absCost,
                        'cost_amount' => $absCost,
                        'cost_percentage' => 0,
                        'cost_additional' => 0,
                        'cost_prefix' => '+',
                    ];
                })->toArray(),
            ];
        }

        return $variationsPayload;
    }

    private function encodeImage(string $path): ?string
    {
        if ($path === '') return null;

        $disk = \Illuminate\Support\Facades\Storage::disk('public');
        if (!$disk->exists($path)) return null;

        $contents = $disk->get($path);
        if ($contents === false || $contents === '') return null;

        return base64_encode($contents);
    }

    private function pushableLinks(array $onlyProductIds): \Illuminate\Support\Collection
    {
        return OpenCartListingLink::query()->linked()->where('store_id', $this->store->id)
            ->whereIn('product_id', OpenCartStoreProducts::pushable((int) $this->store->id))
            ->when($onlyProductIds !== [], fn ($q) => $q->whereIn('product_id', $onlyProductIds))
            ->get();
    }

    private function sendFigures(array $products, \Illuminate\Support\Collection $links, string $what, int &$updated, int &$failed, array &$errors): void
    {
        $byOpenCartId = $links->mapWithKeys(fn ($l) => [(int) $l->opencart_product_id => (int) $l->product_id]);
        $sent = array_values(array_filter(array_map(fn ($p) => $byOpenCartId[(int) $p['product_id']] ?? null, $products)));
        $states = OpenCartListingStates::for((int) $this->store->id);
        $refusal = 'The ' . $what . ' push failed: ';
        try {
            $resp = $this->client->bulkUpdateProducts($products);
        } catch (\Throwable $e) {
            $resp = ['ok' => false, 'body' => ['error' => $e->getMessage()]];
        }
        if (empty($resp['ok'])) {
            $failed += count($products);
            $error = $resp['body']['error'] ?? null;
            $reason = is_string($error) && trim($error) !== '' ? $error : (string) json_encode($resp['body'] ?? '');
            if (count($errors) < 50) {
                $errors[] = ['error' => 'Bulk update failed: ' . $reason];
            }
            foreach ($sent as $pid) {
                $states->recordOutcome($pid, $refusal . $reason);
            }

            return;
        }
        $succeeded = [];
        foreach ((array) ($resp['body']['data'] ?? []) as $r) {
            $pid = $byOpenCartId[(int) ($r['product_id'] ?? 0)] ?? null;
            if (! empty($r['success'])) {
                $updated++;
                if ($pid !== null) {
                    $succeeded[] = $pid;
                }
                continue;
            }
            $failed++;
            if ($pid !== null) {
                $states->recordOutcome($pid, $refusal . OpenCartClient::errorText($r['error'] ?? null, 'OpenCart refused it.'));
            }
        }
        $states->clearErrors($succeeded);
    }

    public function pushQuantities(array $onlyProductIds = []): OpenCartSyncLog
    {
        $log = OpenCartSyncLog::create([
            'store_id' => $this->store->id,
            'entity_type' => 'product_qty',
            'direction'   => 'push',
            'status'      => 'started',
            'started_at'  => now(),
        ]);

        try {
            $updated = 0;
            $skipped = 0;
            $failed = 0;
            $errors = [];

            $links = $this->pushableLinks($onlyProductIds);

            if ($links->isEmpty()) {
                $log->update([
                    'status'            => 'completed',
                    'records_processed' => 0,
                    'completed_at'      => now(),
                ]);
                return $log;
            }

            $localProductIds = $links->pluck('product_id')->unique()->toArray();
            $localQty = DB::table('products')
                ->whereIn('product_id', $localProductIds)
                ->where('status', 1)
                ->pluck('quantity', 'product_id')
                ->toArray();

            $langId = (int) config('catalog.default_language_id');
            $variationValues = DB::table('product_variation_values as pov')
                ->leftJoin('variation_value_descriptions as ovd', function ($j) use ($langId) {
                    $j->on('pov.variation_value_id', '=', 'ovd.variation_value_id')
                        ->where('ovd.language_id', '=', $langId);
                })
                ->whereIn('pov.product_id', $localProductIds)
                ->get(['pov.product_id', 'pov.product_variation_value_id', 'pov.sku', 'pov.quantity', 'ovd.name as variation_value_name'])
                ->groupBy('product_id');

            foreach ($links->chunk(50) as $chunk) {
                $products = [];

                foreach ($chunk as $link) {
                    $pid = (int) $link->product_id;
                    if (!isset($localQty[$pid])) {
                        $skipped++;
                        continue;
                    }

                    $payload = [
                        'product_id' => (int) $link->opencart_product_id,
                        'quantity'   => (int) $localQty[$pid],
                    ];

                    $ovRows = $variationValues->get($pid);
                    if ($ovRows && $ovRows->count() > 0) {
                        $ovPayload = [];
                        foreach ($ovRows as $ov) {
                            $ovName = trim((string) ($ov->variation_value_name ?? ''));
                            $ovSku = trim((string) $ov->sku);
                            if ($ovName === '' && $ovSku === '') continue;

                            $entry = ['quantity' => (int) $ov->quantity];
                            if ($ovName !== '') $entry['name'] = $ovName;
                            if ($ovSku !== '') $entry['sku'] = $ovSku;
                            $ovPayload[] = $entry;
                        }
                        if (!empty($ovPayload)) {
                            $payload['option_values'] = $ovPayload;
                        }
                    }

                    $products[] = $payload;
                }

                if (empty($products)) continue;

                $this->sendFigures($products, $links, 'stock', $updated, $failed, $errors);
            }

            $log->update([
                'status'            => 'completed',
                'records_processed' => $updated + $skipped + $failed,
                'records_updated'   => $updated,
                'records_failed'    => $failed,
                'details'           => $errors ?: null,
                'completed_at'      => now(),
            ]);
        } catch (\Throwable $e) {
            $log->update([
                'status'        => 'failed',
                'error_message' => $e->getMessage(),
                'completed_at'  => now(),
            ]);
            Log::error('OpenCart quantity push failed', ['error' => $e->getMessage()]);
        }

        return $log;
    }

    public function pushPrices(array $onlyProductIds = []): OpenCartSyncLog
    {
        $log = OpenCartSyncLog::create([
            'store_id' => $this->store->id,
            'entity_type' => 'product_price',
            'direction'   => 'push',
            'status'      => 'started',
            'started_at'  => now(),
        ]);

        try {
            $updated = 0;
            $skipped = 0;
            $failed = 0;
            $errors = [];

            $links = $this->pushableLinks($onlyProductIds);
            if ($links->isEmpty()) {
                $log->update(['status' => 'completed', 'records_processed' => 0, 'completed_at' => now()]);

                return $log;
            }

            $localProductIds = $links->pluck('product_id')->unique()->toArray();
            $localPrice = DB::table('products')
                ->whereIn('product_id', $localProductIds)
                ->where('status', 1)
                ->pluck('price', 'product_id')
                ->toArray();

            $langId = (int) config('catalog.default_language_id');
            $variationValues = DB::table('product_variation_values as pov')
                ->leftJoin('variation_value_descriptions as ovd', function ($j) use ($langId) {
                    $j->on('pov.variation_value_id', '=', 'ovd.variation_value_id')
                        ->where('ovd.language_id', '=', $langId);
                })
                ->whereIn('pov.product_id', $localProductIds)
                ->get(['pov.product_id', 'pov.sku', 'pov.price', 'pov.price_prefix', 'pov.absolute_price', 'ovd.name as variation_value_name'])
                ->groupBy('product_id');
            $listings = OpenCartListing::query()->where('store_id', $this->store->id)->whereIn('product_id', $localProductIds)
                ->get()->keyBy(fn ($l) => (int) $l->product_id);
            $own = \App\Channels\Listings\VariationPrices::forProducts('opencart', (int) $this->store->id, $localProductIds);
            $withVariations = $variationValues->keys()->map(fn ($v) => (int) $v)
                ->merge(DB::table('product_variations')->whereIn('product_id', $localProductIds)->pluck('product_id')->map(fn ($v) => (int) $v))
                ->flip()->all();

            foreach ($links->chunk(50) as $chunk) {
                $products = [];
                foreach ($chunk as $link) {
                    $pid = (int) $link->product_id;
                    if (!isset($localPrice[$pid])) {
                        $skipped++;
                        continue;
                    }
                    $listing = $listings->get($pid);
                    if ($listing === null) {
                        $skipped++;
                        continue;
                    }
                    $catalogBase = (float) $localPrice[$pid];
                    $basePrice = $listing->itemPriceFor($catalogBase, isset($withVariations[$pid]));
                    $payload = [
                        'product_id' => (int) $link->opencart_product_id,
                        'price'      => number_format($basePrice, 4, '.', ''),
                    ];

                    $ovRows = $variationValues->get($pid);
                    if ($ovRows && $ovRows->count() > 0) {
                        $ovPayload = [];
                        foreach ($ovRows as $ov) {
                            $ovName = trim((string) ($ov->variation_value_name ?? ''));
                            $ovSku = trim((string) $ov->sku);
                            if ($ovName === '' && $ovSku === '') continue;

                            $delta = $this->variationDelta($ov, $pid, $catalogBase, $basePrice, $listing, $own);
                            $entry = ['price' => number_format($delta['price'], 4, '.', ''), 'price_prefix' => $delta['price_prefix']];
                            if ($ovName !== '') $entry['name'] = $ovName;
                            if ($ovSku !== '') $entry['sku'] = $ovSku;
                            $ovPayload[] = $entry;
                        }
                        if (!empty($ovPayload)) {
                            $payload['option_values'] = $ovPayload;
                        }
                    }

                    $products[] = $payload;
                }

                if (empty($products)) continue;

                $this->sendFigures($products, $links, 'price', $updated, $failed, $errors);
            }

            $log->update([
                'status'            => 'completed',
                'records_processed' => $updated + $skipped + $failed,
                'records_updated'   => $updated,
                'records_failed'    => $failed,
                'details'           => $errors ?: null,
                'completed_at'      => now(),
            ]);
        } catch (\Throwable $e) {
            $log->update(['status' => 'failed', 'error_message' => $e->getMessage(), 'completed_at' => now()]);
            Log::error('OpenCart price push failed', ['error' => $e->getMessage()]);
        }

        return $log;
    }
}

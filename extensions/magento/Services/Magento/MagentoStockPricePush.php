<?php

namespace Extensions\Magento\Services\Magento;

use Extensions\Magento\Models\MagentoListing;
use Extensions\Magento\Models\MagentoListingLink;
use Extensions\Magento\Models\MagentoStore;
use Illuminate\Support\Facades\DB;

class MagentoStockPricePush
{
    public function __construct(private readonly MagentoStore $store, private readonly MagentoClient $client) {}

    public static function for(MagentoStore $store): self
    {
        return new self($store, MagentoClient::forStore($store));
    }

    public function push(array $productIds, bool $stock = true, bool $price = true): array
    {
        $productIds = array_values(array_unique(array_map('intval', $productIds)));
        $links = MagentoListingLink::query()->where('store_id', $this->store->id)->whereIn('product_id', $productIds ?: [0])->get();
        $parents = $links->whereNull('product_variation_value_id')->keyBy(fn ($l) => (int) $l->product_id);
        $children = $links->whereNotNull('product_variation_value_id')->groupBy(fn ($l) => (int) $l->product_id);
        $products = DB::table('products')->whereIn('product_id', $productIds ?: [0])->get(['product_id', 'sku', 'quantity', 'price', 'status'])->keyBy('product_id');
        $listings = MagentoListing::query()->where('store_id', $this->store->id)->whereIn('product_id', $productIds ?: [0])->get()->keyBy(fn ($l) => (int) $l->product_id);
        $povs = DB::table('product_variation_values')->whereIn('product_id', $productIds ?: [0])->get(['product_id', 'product_variation_value_id', 'sku', 'quantity', 'price', 'price_prefix', 'absolute_price'])->groupBy(fn ($r) => (int) $r->product_id);
        $combos = DB::table('product_variations')->whereIn('product_id', $productIds ?: [0])->get(['id', 'product_id', 'sku', 'quantity', 'absolute_price'])->groupBy(fn ($r) => (int) $r->product_id);

        $out = ['ok' => 0, 'failed' => 0, 'skipped' => 0, 'errors' => []];
        $hidden = \App\Channels\Listings\ListingVariations::hidden('magento', (int) $this->store->id, $productIds);
        $own = \App\Channels\Listings\VariationPrices::forProducts('magento', (int) $this->store->id, $productIds);
        $stockCalls = [];
        $priceRows = [];
        $pushed = [];
        foreach ($productIds as $pid) {
            $link = $parents->get($pid);
            $prod = $products->get($pid);
            if (! $link || ! $prod || (int) $prod->status === 0) {
                $out['skipped']++;
                continue;
            }
            $listing = $listings->get($pid);
            $rule = MagentoListing::ruleFor($listing);
            $allKids = $children->get($pid) ?? collect();
            $kids = $allKids->filter(fn ($kid) => \App\Channels\Listings\ListingVariations::allows($hidden, $pid, (string) $kid->sku));
            if ($allKids->isNotEmpty() && $kids->isEmpty()) {
                $out['skipped']++;
                continue;
            }
            if ($kids->isEmpty()) {
                $sku = trim((string) ($link->sku ?: $prod->sku));
                if ($sku === '') {
                    $out['skipped']++;
                    continue;
                }
                $pushed[] = $pid;
                if ($stock) {
                    $stockCalls[] = [$pid, $sku, (int) $prod->quantity];
                }
                if ($price) {
                    $hasVariations = ($povs->get($pid) ?? collect())->isNotEmpty() || ($combos->get($pid) ?? collect())->isNotEmpty();
                    $priceRows[] = [$pid, $sku, $rule(MagentoListing::startingPrice($listing, (float) $prod->price, $hasVariations))];
                }
                continue;
            }

            $sent = false;
            foreach ($kids as $kid) {
                $sku = trim((string) $kid->sku);
                $source = $this->variationSource($pid, (int) $kid->product_variation_value_id, $sku, $povs->get($pid) ?? collect(), $combos->get($pid) ?? collect(), (float) $prod->price, $own);
                if ($sku === '' || $source === null) {
                    continue;
                }
                $sent = true;
                if ($stock) {
                    $stockCalls[] = [$pid, $sku, $source['quantity']];
                }
                if ($price) {
                    $priceRows[] = [$pid, $sku, $rule($source['price'])];
                }
            }
            if ($sent) {
                $pushed[] = $pid;
            } else {
                $out['skipped']++;
            }
        }

        $failed = [];
        foreach ($stockCalls as [$pid, $sku, $quantity]) {
            $quantity = max(0, $quantity);
            $r = $this->client->put('products/' . MagentoClient::sku($sku) . '/stockItems/' . MagentoClient::STOCK_ITEM_ID,
                ['stockItem' => ['qty' => $quantity, 'is_in_stock' => $quantity > 0]], MagentoClient::ALL);
            if (! $r['ok']) {
                $failed[$pid] ??= MagentoAnswer::text($r);
            }
        }
        foreach (array_chunk($priceRows, 100) as $chunk) {
            $r = $this->client->post('products/base-prices', ['prices' => array_map(
                fn (array $row) => ['price' => round($row[2], 2), 'store_id' => 0, 'sku' => $row[1]], $chunk)], MagentoClient::ALL);
            if (! $r['ok']) {
                $text = MagentoAnswer::text($r);
                foreach ($chunk as $row) {
                    $failed[$row[0]] ??= $text;
                }
                continue;
            }
            $inChunk = [];
            foreach ($chunk as $row) {
                $inChunk[mb_strtolower($row[1])] = $row[0];
            }
            foreach (is_array($r['body']) ? array_values($r['body']) : [] as $failure) {
                if (! is_array($failure)) {
                    continue;
                }
                $text = MagentoAnswer::text(['status' => 400, 'body' => $failure]);
                $named = [];
                foreach ((array) ($failure['parameters'] ?? []) as $value) {
                    if (is_scalar($value) && isset($inChunk[mb_strtolower((string) $value)])) {
                        $named[] = $inChunk[mb_strtolower((string) $value)];
                    }
                }
                foreach (array_unique($named ?: array_values($inChunk)) as $pid) {
                    $failed[$pid] ??= $text;
                }
            }
        }

        $states = MagentoListingStates::for((int) $this->store->id);
        $succeeded = [];
        foreach ($pushed as $pid) {
            if (isset($failed[$pid])) {
                $out['failed']++;
                $out['errors'][$pid] = $failed[$pid];
                $states->recordOutcome((int) $pid, $failed[$pid]);
            } else {
                $out['ok']++;
                $succeeded[] = (int) $pid;
            }
        }
        $states->clearErrors($succeeded);
        if ($out['ok'] > 0) {
            $this->store->forceFill(['last_stock_push_at' => now()])->save();
        }

        return $out;
    }

    private function variationSource(int $pid, int $povId, string $sku, $povs, $combos, float $basePrice, array $own = []): ?array
    {
        $combo = $combos->first(fn ($c) => strcasecmp((string) $c->sku, $sku) === 0);
        if ($combo) {
            return ['quantity' => (int) $combo->quantity, 'price' => \App\Channels\Listings\VariationPrices::base($own, $pid, $combo->sku, (float) $combo->absolute_price > 0 ? (float) $combo->absolute_price : $basePrice)];
        }
        if ($combos->isNotEmpty()) {
            return null;
        }
        $pov = $povs->first(fn ($v) => strcasecmp((string) $v->sku, $sku) === 0 && $sku !== '') ?? $povs->first(fn ($v) => (int) $v->product_variation_value_id === $povId);
        if (! $pov) {
            return null;
        }
        $price = (float) ($pov->absolute_price ?? 0) > 0 ? (float) $pov->absolute_price
            : ($pov->price ? ($pov->price_prefix === '-' ? $basePrice - (float) $pov->price : $basePrice + (float) $pov->price) : $basePrice);

        return ['quantity' => (int) $pov->quantity, 'price' => \App\Channels\Listings\VariationPrices::base($own, $pid, $pov->sku, $price)];
    }
}

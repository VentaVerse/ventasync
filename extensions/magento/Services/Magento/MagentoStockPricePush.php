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
        $parentUpdates = [];
        $variationUpdates = [];
        $owner = [];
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
            $row = ['id' => (int) $link->magento_product_id];
            if ($kids->isEmpty()) {
                if ($stock) {
                    $row['manage_stock'] = true;
                    $row['stock_quantity'] = max(0, (int) $prod->quantity);
                }
                if ($price) {
                    $hasVariations = ($povs->get($pid) ?? collect())->isNotEmpty() || ($combos->get($pid) ?? collect())->isNotEmpty();
                    $row += $this->priceFields($rule(MagentoListing::startingPrice($listing, (float) $prod->price, $hasVariations)), $listing);
                }
            } elseif ($price) {
            }
            $parentUpdates[] = $row;
            $owner[(int) $link->magento_product_id] = $pid;

            foreach ($kids as $kid) {
                $source = $this->variationSource($pid, (int) $kid->product_variation_value_id, (string) $kid->sku, $povs->get($pid) ?? collect(), $combos->get($pid) ?? collect(), (float) $prod->price, $own);
                if ($source === null) {
                    continue;
                }
                $vrow = ['id' => (int) $kid->magento_variation_id];
                if ($stock) {
                    $vrow['manage_stock'] = true;
                    $vrow['stock_quantity'] = max(0, $source['quantity']);
                }
                if ($price) {
                    $vrow += $this->priceFields($rule($source['price']), $listing);
                }
                $variationUpdates[(int) $link->magento_product_id][] = $vrow;
            }
        }

        $failedParents = [];
        foreach (array_chunk($parentUpdates, 100) as $chunk) {
            $r = $this->client->post('wc/v3/products/batch', ['update' => $chunk]);
            if (! $r['ok']) {
                $text = MagentoProductPush::failureText($r);
                foreach ($chunk as $row) {
                    $failedParents[$row['id']] = $text;
                }
                continue;
            }
            foreach ((array) ($r['body']['update'] ?? []) as $made) {
                if (! empty($made['error'])) {
                    $failedParents[(int) $made['id']] = (string) ($made['error']['message'] ?? 'refused');
                }
            }
        }
        foreach ($variationUpdates as $magentoId => $rows) {
            if (isset($failedParents[$magentoId])) {
                continue;
            }
            foreach (array_chunk($rows, 100) as $chunk) {
                $r = $this->client->post('wc/v3/products/' . $magentoId . '/variations/batch', ['update' => $chunk]);
                if (! $r['ok']) {
                    $failedParents[$magentoId] = 'Variations refused: ' . MagentoProductPush::failureText($r);
                }
            }
        }
        $states = MagentoListingStates::for((int) $this->store->id);
        $succeeded = [];
        foreach ($owner as $magentoId => $pid) {
            if (isset($failedParents[$magentoId])) {
                $out['failed']++;
                $out['errors'][$pid] = $failedParents[$magentoId];
                $states->recordOutcome((int) $pid, $failedParents[$magentoId]);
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

    // Send the regular price only: an empty sale_price clears a sale the store itself is running.
    private function priceFields(float $regular, ?MagentoListing $listing): array
    {
        return ['regular_price' => (string) round($regular, 2)];
    }

    private function variationSource(int $pid, int $povId, string $sku, $povs, $combos, float $basePrice, array $own = []): ?array
    {
        $combo = $combos->first(fn ($c) => strcasecmp((string) $c->sku, $sku) === 0);
        if ($combo) {
            return ['quantity' => (int) $combo->quantity, 'price' => \App\Channels\Listings\VariationPrices::base($own, $pid, $combo->sku, (float) $combo->absolute_price)];
        }
        $pov = $povs->first(fn ($v) => (int) $v->product_variation_value_id === $povId) ?? $povs->first(fn ($v) => strcasecmp((string) $v->sku, $sku) === 0);
        if (! $pov) {
            return null;
        }
        $price = (float) ($pov->absolute_price ?? 0) > 0 ? (float) $pov->absolute_price
            : ($pov->price ? ($pov->price_prefix === '-' ? $basePrice - (float) $pov->price : $basePrice + (float) $pov->price) : $basePrice);

        return ['quantity' => (int) $pov->quantity, 'price' => \App\Channels\Listings\VariationPrices::base($own, $pid, $pov->sku, $price)];
    }
}

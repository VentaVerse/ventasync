<?php

namespace Extensions\Magento\Services\Magento;

use Extensions\Magento\Models\MagentoListing;
use Extensions\Magento\Models\MagentoProductGroupProduct;
use Extensions\Magento\Models\MagentoListingLink;
use Extensions\Magento\Models\MagentoStore;
use Illuminate\Support\Facades\DB;

final class MagentoProductRemover
{
    public function presence(array $productIds): array
    {
        $links = MagentoListingLink::query()->whereIn('product_id', $productIds)->whereNull('product_variation_value_id')->get();
        if ($links->isEmpty()) {
            return [];
        }
        $stores = $this->stores($links->pluck('store_id'));
        $live = MagentoListing::query()->whereIn('product_id', $productIds)->get()
            ->keyBy(fn ($l) => (int) $l->store_id . ':' . (int) $l->product_id);
        $out = [];
        foreach ($links as $link) {
            $status = strtolower((string) ($live->get((int) $link->store_id . ':' . (int) $link->product_id)?->live_status ?? ''));
            $out[(int) $link->product_id][] = [
                'channel' => 'Magento',
                'store' => $stores[(int) $link->store_id] ?? 'store #' . (int) $link->store_id,
                'item' => (string) ($link->magento_product_id ?: $link->sku),
                'live' => $status === '' ? null : $status !== MagentoListing::STATUS_MISSING,
            ];
        }

        return $out;
    }

    public function remove(int $productId): array
    {
        $links = MagentoListingLink::query()->where('product_id', $productId)->whereNull('product_variation_value_id')->get();
        $stores = $this->stores($links->pluck('store_id'));
        $stays = [];
        foreach ($links as $link) {
            if ($link->magento_product_id) {
                $stays['Magento (' . ($stores[(int) $link->store_id] ?? 'store #' . (int) $link->store_id) . ')'] = true;
            }
        }
        $storeIds = MagentoListing::query()->where('product_id', $productId)->pluck('store_id')
            ->merge($links->pluck('store_id'))->map(fn ($v) => (int) $v)->filter()->unique();
        foreach ($storeIds as $storeId) {
            MagentoListingStates::for($storeId)->clearErrors([$productId]);
        }
        MagentoListing::query()->where('product_id', $productId)->delete();
        MagentoProductGroupProduct::query()->where('product_id', $productId)->delete();
        MagentoListingLink::query()->where('product_id', $productId)->delete();

        return array_keys($stays);
    }

    public function stranded(): array
    {
        $ids = [];
        foreach (['ch_magento_listing_links', 'ch_magento_listings', 'ch_magento_product_group_products'] as $table) {
            $ids = array_merge($ids, DB::table($table)
                ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('products as op')->whereColumn('op.product_id', $table . '.product_id'))
                ->distinct()->pluck('product_id')->map(fn ($v) => (int) $v)->all());
        }

        return array_values(array_unique($ids));
    }

    private function stores($ids): array
    {
        return MagentoStore::query()->whereIn('id', collect($ids)->filter()->unique()->all())
            ->get()->mapWithKeys(fn ($s) => [(int) $s->id => (string) ($s->store_name ?: 'Magento store #' . $s->id)])->all();
    }
}

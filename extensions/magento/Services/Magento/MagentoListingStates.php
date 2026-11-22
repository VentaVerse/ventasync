<?php

namespace Extensions\Magento\Services\Magento;

use App\Channels\Listings\CatalogCopy;
use App\Channels\Listings\ListingState;
use App\Channels\Listings\ListingVariations;
use Extensions\Magento\Models\MagentoListing;
use Extensions\Magento\Models\MagentoListingLink;
use Extensions\Magento\Models\MagentoStore;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class MagentoListingStates
{
    public function __construct(private readonly int $storeId) {}

    public static function for(int $storeId): self
    {
        return new self($storeId);
    }

    public function summary(): array
    {
        return [
            'attention' => $this->bucket('attention')->distinct()->count('ch_magento_listings.product_id'),
            'drift' => count($this->catalogChanges()),
        ];
    }

    private function catalogChanges(): array
    {
        return CatalogCopy::pending($this->bucket('drift')->get(), 'ch_magento_listings', MagentoListing::copyColumns());
    }

    public function productIdsIn(string $bucket): array
    {
        if ($bucket === 'drift') {
            return array_map('intval', array_keys($this->catalogChanges()));
        }

        return $this->bucket($bucket)->distinct()
            ->pluck('ch_magento_listings.product_id')
            ->map(fn ($v) => (int) $v)->unique()->values()->all();
    }

    private function bucket(string $bucket): \Illuminate\Database\Eloquent\Builder
    {

        $mine = MagentoListing::query()->where('ch_magento_listings.store_id', $this->storeId);

        if ($bucket === 'drift') {
            return $mine
                ->select('ch_magento_listings.*')
                ->join('products as p', 'p.product_id', '=', 'ch_magento_listings.product_id')
                ->where(fn ($q) => $q->whereNull('ch_magento_listings.catalog_seen_at')
                    ->orWhereColumn('p.date_modified', '>', 'ch_magento_listings.catalog_seen_at'));
        }

        return $mine->where('live_status', MagentoListing::STATUS_MISSING);
    }

    public function forProducts(array $productIds): array
    {
        $productIds = array_values(array_unique(array_map('intval', $productIds)));
        if ($productIds === []) {
            return [];
        }
        $links =MagentoListingLink::query()->where('store_id', $this->storeId)->whereIn('product_id', $productIds)->whereNull('product_variation_value_id')->get()->keyBy(fn ($l) => (int) $l->product_id);
        $listings = MagentoListing::query()->where('store_id', $this->storeId)->whereIn('product_id', $productIds)->get()->keyBy(fn ($l) => (int) $l->product_id);
        $catalogChanges = CatalogCopy::pending($listings->values(), 'ch_magento_listings', MagentoListing::copyColumns());
        $readiness = MagentoListingReadiness::forProducts($productIds);

        $out = [];
        foreach ($productIds as $pid) {
            $link = $links->get($pid);
            $listing = $listings->get($pid);
            $inSync = $listing ? ! isset($catalogChanges[$pid]) : null;
            $pushedAt = $listing?->last_pushed_at ? Carbon::parse($listing->last_pushed_at) : null;
            $failure = [];
            if ($listing && trim((string) ($listing->last_push_error ?? '')) !== '') {
                $failedAt = $listing->last_push_failed_at ? Carbon::parse($listing->last_push_failed_at) : null;
                $failure[] = 'Last push' . ($failedAt ? ' ' . $failedAt->diffForHumans() : '') . ' failed: ' . trim((string) $listing->last_push_error);
            }
            $r = $readiness[$pid] ?? ['ready' => false, 'gaps' => []];
            if (! $link || ! $link->magento_product_id) {
                $out[$pid] = new ListingState(state: ListingState::NOT_LISTED, inSync: $inSync, reasons: $failure, ready: (bool) $r['ready'], missing: $r['gaps'], pushedAt: $pushedAt);
                continue;
            }
            $raw = $listing?->live_status !== null ? strtolower((string) $listing->live_status) : null;
            $checkedAt = $listing?->live_checked_at ? Carbon::parse($listing->live_checked_at) : null;
            $reasons = $failure;
            [$state, $attentionLabel, $extra] = match ($raw) {
                MagentoListing::STATUS_PUBLISH => [ListingState::LIVE, null, null],
                MagentoListing::STATUS_DRAFT => [ListingState::INACTIVE, null, null],
                MagentoListing::STATUS_PRIVATE => [ListingState::INACTIVE, null, 'Private on the store: only its admins see it.'],
                MagentoListing::STATUS_PENDING => [ListingState::REVIEWING, null, 'Pending review on the store.'],
                MagentoListing::STATUS_MISSING => [ListingState::ATTENTION, 'Not found on Magento', 'The store no longer returns this product. Refresh the status, or push it again.'],
                default => [ListingState::UNKNOWN, null, null],
            };
            if ($extra !== null) {
                $reasons[] = $extra;
            }
            $out[$pid] = new ListingState(state: $state, inSync: $inSync, reasons: $reasons, ready: (bool) $r['ready'], missing: $r['gaps'], checkedAt: $checkedAt, pushedAt: $pushedAt, channelStatusRaw: $raw, attentionLabel: $attentionLabel);
        }

        return $out;
    }

    public function errors(array $productIds): array
    {
        $productIds = array_values(array_unique(array_map('intval', $productIds)));
        if ($productIds === []) {
            return [];
        }
        $listings = MagentoListing::query()->where('store_id', $this->storeId)->whereIn('product_id', $productIds)->get()->keyBy(fn ($l) => (int) $l->product_id);
        $missing = ListingVariations::missing('magento', $this->storeId, $productIds);
        $storeName = $missing !== [] ? (string) MagentoStore::query()->whereKey($this->storeId)->value('store_name') : '';

        $out = [];
        foreach ($productIds as $pid) {
            $l = $listings->get($pid);
            $error = ($l && trim((string) ($l->last_push_error ?? '')) !== '') ? trim((string) $l->last_push_error) : null;
            $out[$pid] = ListingVariations::withMissing($error, isset($missing[$pid]) ? ListingVariations::missingMessage($storeName, $missing[$pid]) : null);
        }

        return $out;
    }

    public function recordOutcome(int $productId, ?string $failure): void
    {
        if ($failure === null) {
            $this->clearErrors([$productId]);

            return;
        }
        $failure = trim($failure) !== '' ? trim($failure) : \App\Channels\Push\PushLedger::NO_REASON;
        MagentoListing::query()->firstOrNew(['store_id' => $this->storeId, 'product_id' => $productId])
            ->forceFill(['last_push_error' => Str::limit($failure, 480), 'last_push_failed_at' => now()])->save();
    }

    public function clearErrors(array $productIds): void
    {
        $productIds = array_values(array_unique(array_filter(array_map('intval', $productIds), fn ($v) => $v > 0)));
        if ($productIds === []) {
            return;
        }
        $groupIds = DB::table('ch_magento_product_groups')->where('store_id', $this->storeId)->pluck('id')->all();
        foreach (array_chunk($productIds, 500) as $chunk) {
            MagentoListing::query()->where('store_id', $this->storeId)->whereIn('product_id', $chunk)
                ->where(fn ($q) => $q->whereNotNull('last_push_error')->orWhereNotNull('last_push_failed_at'))
                ->update(['last_push_error' => null, 'last_push_failed_at' => null]);
            if ($groupIds === []) {
                continue;
            }
            $linked = MagentoListingLink::query()->where('store_id', $this->storeId)->whereIn('product_id', $chunk)
                ->whereNull('product_variation_value_id')->whereNotNull('magento_product_id')->pluck('product_id')->map(fn ($v) => (int) $v)->all();
            $rows = fn () => DB::table('ch_magento_product_group_products')->whereIn('magento_product_group_id', $groupIds)->whereIn('product_id', $chunk)
                ->where(fn ($q) => $q->whereNull('sync_status')->orWhere('sync_status', '!=', 'unlinked'));
            $rows()->whereIn('sync_status', ['error', 'failed'])->whereIn('product_id', $linked ?: [0])->update(['sync_status' => 'pushed']);
            $rows()->whereIn('sync_status', ['error', 'failed'])->update(['sync_status' => 'pending']);
            $rows()->whereNotNull('push_error')->update(['push_error' => null]);
        }
    }

    public function erroredProductIds(): array
    {
        $candidates = MagentoListing::query()->where('store_id', $this->storeId)
            ->whereNotNull('last_push_error')->where('last_push_error', '!=', '')
            ->pluck('product_id')->map(fn ($v) => (int) $v)->all();
        $candidates = array_values(array_unique(array_merge($candidates, ListingVariations::readProducts('magento', $this->storeId))));

        $out = [];
        foreach (array_chunk($candidates, 500) as $chunk) {
            foreach ($this->errors($chunk) as $pid => $line) {
                if ($line !== null) {
                    $out[] = (int) $pid;
                }
            }
        }
        sort($out);

        return $out;
    }
}

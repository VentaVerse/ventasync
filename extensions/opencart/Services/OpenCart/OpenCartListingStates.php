<?php

namespace Extensions\OpenCart\Services\OpenCart;

use App\Channels\Listings\CatalogCopy;
use App\Channels\Listings\ListingState;
use Extensions\OpenCart\Models\OpenCartListing;
use Extensions\OpenCart\Models\OpenCartListingLink;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class OpenCartListingStates
{
    public function __construct(private readonly int $storeId) {}

    public static function for(int $storeId): self
    {
        return new self($storeId);
    }

    public function productIdsIn(string $bucket): array
    {
        if ($bucket !== 'drift') {
            return [];
        }
        $rows = OpenCartListing::query()->where('ch_opencart_listings.store_id', $this->storeId)
            ->select('ch_opencart_listings.*')
            ->join('products as p', 'p.product_id', '=', 'ch_opencart_listings.product_id')
            ->where(fn ($q) => $q->whereNull('ch_opencart_listings.catalog_seen_at')
                ->orWhereColumn('p.date_modified', '>', 'ch_opencart_listings.catalog_seen_at'))
            ->get();

        return array_map('intval', array_keys(CatalogCopy::pending($rows, 'ch_opencart_listings', OpenCartListing::copyColumns())));
    }

    public function forProducts(array $productIds): array
    {
        $productIds = array_values(array_unique(array_map('intval', $productIds)));
        if ($productIds === []) {
            return [];
        }
        $links = OpenCartListingLink::query()->linked()->where('store_id', $this->storeId)->whereIn('product_id', $productIds)->get()->keyBy(fn ($l) => (int) $l->product_id);
        $listings = OpenCartListing::query()->where('store_id', $this->storeId)->whereIn('product_id', $productIds)->get()->keyBy(fn ($l) => (int) $l->product_id);
        $enabled = DB::table('products')->whereIn('product_id', $productIds)->pluck('status', 'product_id');
        $catalogChanges = CatalogCopy::pending($listings->values(), 'ch_opencart_listings', OpenCartListing::copyColumns());
        $readiness = OpenCartListingReadiness::forProducts($productIds);

        $out = [];
        foreach ($productIds as $pid) {
            $listing = $listings->get($pid);
            $inSync = $listing ? ! isset($catalogChanges[$pid]) : null;
            $pushedAt = $listing?->last_pushed_at ? Carbon::parse($listing->last_pushed_at) : null;
            $reasons = [];
            if ($listing && trim((string) ($listing->last_push_error ?? '')) !== '') {
                $failedAt = $listing->last_push_failed_at ? Carbon::parse($listing->last_push_failed_at) : null;
                $reasons[] = 'Last push' . ($failedAt ? ' ' . $failedAt->diffForHumans() : '') . ' failed: ' . trim((string) $listing->last_push_error);
            }
            $r = $readiness[$pid] ?? ['ready' => false, 'gaps' => []];
            $link = $links->get($pid);
            if (! $link || ! $link->opencart_product_id) {
                $out[$pid] = new ListingState(state: ListingState::NOT_LISTED, inSync: $inSync, reasons: $reasons, ready: (bool) $r['ready'], missing: $r['gaps'], pushedAt: $pushedAt);
                continue;
            }
            $on = (int) ($enabled[$pid] ?? 0) === 1;
            $out[$pid] = new ListingState(state: $on ? ListingState::LIVE : ListingState::INACTIVE, inSync: $inSync, reasons: $reasons, ready: (bool) $r['ready'], missing: $r['gaps'], pushedAt: $pushedAt, inactiveLabel: 'Disabled');
        }

        return $out;
    }

    public function errors(array $productIds): array
    {
        $productIds = array_values(array_unique(array_map('intval', $productIds)));
        if ($productIds === []) {
            return [];
        }
        $listings = OpenCartListing::query()->where('store_id', $this->storeId)->whereIn('product_id', $productIds)->get(['product_id', 'last_push_error'])->keyBy(fn ($l) => (int) $l->product_id);
        $out = [];
        foreach ($productIds as $pid) {
            $error = trim((string) ($listings->get($pid)?->last_push_error ?? ''));
            $out[$pid] = $error !== '' ? $error : null;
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
        OpenCartListing::query()->where('store_id', $this->storeId)->where('product_id', $productId)
            ->update(['last_push_error' => Str::limit($failure, 480), 'last_push_failed_at' => now()]);
    }

    public function clearErrors(array $productIds): void
    {
        $productIds = array_values(array_unique(array_filter(array_map('intval', $productIds), fn ($v) => $v > 0)));
        foreach (array_chunk($productIds, 500) as $chunk) {
            OpenCartListing::query()->where('store_id', $this->storeId)->whereIn('product_id', $chunk)
                ->where(fn ($q) => $q->whereNotNull('last_push_error')->orWhereNotNull('last_push_failed_at'))
                ->update(['last_push_error' => null, 'last_push_failed_at' => null]);
        }
    }

    public function erroredProductIds(): array
    {
        return OpenCartListing::query()->where('store_id', $this->storeId)
            ->whereNotNull('last_push_error')->where('last_push_error', '!=', '')
            ->orderBy('product_id')->pluck('product_id')->map(fn ($v) => (int) $v)->unique()->values()->all();
    }
}

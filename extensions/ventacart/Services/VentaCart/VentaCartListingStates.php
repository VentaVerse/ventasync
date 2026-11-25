<?php

namespace Extensions\VentaCart\Services\VentaCart;

use App\Channels\Listings\ListingState;
use App\Channels\Listings\ListingVariations;
use Extensions\VentaCart\Models\VentaCartListing;
use Extensions\VentaCart\Models\VentaCartListingLink;
use Extensions\VentaCart\Models\VentaCartStore;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class VentaCartListingStates
{
    public function __construct(private readonly int $storeId) {}

    public static function for(int $storeId): self
    {
        return new self($storeId);
    }

    public function summary(): array
    {
        return [
            'attention' => $this->bucket('attention')->distinct()->count('ch_ventacart_listings.product_id'),
            'drift' => count($this->catalogChanges()),
        ];
    }

    private function catalogChanges(): array
    {
        return \App\Channels\Listings\CatalogCopy::pending(
            $this->bucket('drift')->get(), 'ch_ventacart_listings', VentaCartListing::copyColumns()
        );
    }

    public function productIdsIn(string $bucket): array
    {
        if ($bucket === 'drift') {
            return array_map('intval', array_keys($this->catalogChanges()));
        }

        return $this->bucket($bucket)->distinct()
            ->pluck('ch_ventacart_listings.product_id')
            ->map(fn ($v) => (int) $v)->unique()->values()->all();
    }

    private function bucket(string $bucket): \Illuminate\Database\Eloquent\Builder
    {

        $mine = VentaCartListing::query()->where('ch_ventacart_listings.store_id', $this->storeId);

        if ($bucket === 'drift') {
            return $mine
                ->select('ch_ventacart_listings.*')
                ->join('products as p', 'p.product_id', '=', 'ch_ventacart_listings.product_id')
                ->where(fn ($q) => $q->whereNull('ch_ventacart_listings.catalog_seen_at')
                    ->orWhereColumn('p.date_modified', '>', 'ch_ventacart_listings.catalog_seen_at'));
        }

        return $mine->where('live_status', VentaCartListing::STATUS_MISSING);
    }

    public function forProducts(array $productIds): array
    {
        $productIds = array_values(array_unique(array_map('intval', $productIds)));
        if ($productIds === []) {
            return [];
        }
        $links =VentaCartListingLink::query()->where('store_id', $this->storeId)->whereIn('product_id', $productIds)->whereNotNull('ventacart_product_id')->get()->keyBy(fn ($l) => (int) $l->product_id);
        $listings = VentaCartListing::query()->where('store_id', $this->storeId)->whereIn('product_id', $productIds)->get()->keyBy(fn ($l) => (int) $l->product_id);
        $catalogChanges = \App\Channels\Listings\CatalogCopy::pending($listings->values(), 'ch_ventacart_listings', VentaCartListing::copyColumns());
        $readiness = VentaCartListingReadiness::forProducts($productIds);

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
            if (! $link) {
                $out[$pid] = new ListingState(state: ListingState::NOT_LISTED, inSync: $inSync, reasons: $failure, ready: (bool) $r['ready'], missing: $r['gaps'], pushedAt: $pushedAt);
                continue;
            }
            $raw = $listing?->live_status !== null ? strtolower((string) $listing->live_status) : null;
            $checkedAt = $listing?->live_checked_at ? Carbon::parse($listing->live_checked_at) : null;
            $reasons = $failure;
            [$state, $attentionLabel, $extra] = match ($raw) {
                VentaCartListing::STATUS_ACTIVE => [ListingState::LIVE, null, null],
                VentaCartListing::STATUS_INACTIVE => [ListingState::INACTIVE, null, null],
                VentaCartListing::STATUS_MISSING => [ListingState::ATTENTION, 'Not on the store', 'The store no longer returns this product. Refresh the status, or push it again.'],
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
        $listings = VentaCartListing::query()->where('store_id', $this->storeId)->whereIn('product_id', $productIds)->get()->keyBy(fn ($l) => (int) $l->product_id);
        $missing = ListingVariations::missing('ventacart', $this->storeId, $productIds);
        $storeName = $missing !== [] ? (string) VentaCartStore::query()->whereKey($this->storeId)->value('store_name') : '';

        $out = [];
        foreach ($productIds as $pid) {
            $l = $listings->get($pid);
            $found = [];
            if ($l && trim((string) ($l->last_push_error ?? '')) !== '') {
                $found[] = [$l->last_push_failed_at ? Carbon::parse($l->last_push_failed_at) : Carbon::createFromTimestamp(0), trim((string) $l->last_push_error)];
            }
            usort($found, fn ($x, $y) => $y[0] <=> $x[0]);
            $out[$pid] = ListingVariations::withMissing($found === [] ? null : $found[0][1], isset($missing[$pid]) ? ListingVariations::missingMessage($storeName, $missing[$pid]) : null);
        }

        return $out;
    }

    public function recordOutcome(int $productId, ?string $failure): void
    {
        if ($failure === null) {
            $this->clearErrors([$productId]);

            return;
        }
        $text = trim($failure) !== '' ? trim($failure) : \App\Channels\Push\PushLedger::NO_REASON;
        $listing = VentaCartListing::query()->where('store_id', $this->storeId)->where('product_id', $productId)->first();
        if ($listing === null) {
            return;
        }
        $listing->forceFill(['last_push_error' => Str::limit($text, 480), 'last_push_failed_at' => now()])->save();
    }

    public function clearErrors(array $productIds): void
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $productIds), fn ($v) => $v > 0)));
        if ($ids === []) {
            return;
        }
        VentaCartListing::query()->where('store_id', $this->storeId)->whereIn('product_id', $ids)
            ->where(fn ($q) => $q->whereNotNull('last_push_error')->orWhereNotNull('last_push_failed_at'))
            ->update(['last_push_error' => null, 'last_push_failed_at' => null]);
    }

    public function erroredProductIds(): array
    {
        $candidates = array_merge(
            VentaCartListing::query()->where('store_id', $this->storeId)
                ->whereNotNull('last_push_error')->where('last_push_error', '!=', '')
                ->pluck('product_id')->all(),
            ListingVariations::readProducts('ventacart', $this->storeId),
        );
        $candidates = array_values(array_unique(array_filter(array_map('intval', $candidates), fn ($v) => $v > 0)));
        sort($candidates);

        $out = [];
        foreach (array_chunk($candidates, 500) as $chunk) {
            foreach ($this->errors($chunk) as $pid => $line) {
                if ($line !== null) {
                    $out[] = (int) $pid;
                }
            }
        }

        return $out;
    }
}

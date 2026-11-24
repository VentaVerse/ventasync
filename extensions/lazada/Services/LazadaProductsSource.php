<?php

namespace Extensions\Lazada\Services;

use App\Channels\Listings\ProductsSource;
use Extensions\Lazada\Models\LazadaListing;
use Extensions\Lazada\Services\Lazada\LazadaListingReadiness;
use Extensions\Lazada\Services\Lazada\LazadaListingStates;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class LazadaProductsSource extends ProductsSource
{
    public function channel(): string
    {
        return 'lazada';
    }

    public function label(): string
    {
        return 'Lazada';
    }

    public function listingTable(): string
    {
        return 'ch_lazada_listings';
    }

    protected function titleColumn(): string
    {
        return 'item_name';
    }

    public function stands(): array
    {
        return ['all', 'not_uploaded', 'uploaded', 'deleted'];
    }

    public function base(): Builder
    {
        $langId = (int) config('catalog.default_language_id');
        $pick = DB::table('ch_lazada_listings')
            ->selectRaw("product_id, COALESCE(MAX(CASE WHEN lazada_item_id IS NOT NULL AND lazada_item_id <> '' AND unlinked_at IS NULL THEN id END), MAX(id)) as pick_id")
            ->whereNotNull('product_id')->where('store_id', $this->storeId)
            ->groupBy('product_id');

        return DB::table('products as p')
            ->leftJoin('product_descriptions as pd', function ($j) use ($langId) {
                $j->on('p.product_id', '=', 'pd.product_id')->where('pd.language_id', '=', $langId);
            })
            ->leftJoin('brands as m', 'p.brand_id', '=', 'm.brand_id')
            ->leftJoinSub($pick, 'lps', 'lps.product_id', '=', 'p.product_id')
            ->leftJoin('ch_lazada_listings as lp', 'lp.id', '=', 'lps.pick_id')
            ->whereNotNull('lp.id')
            ->select(
                'p.product_id', 'pd.name', 'p.image', 'p.sku',
                'p.price', 'p.quantity', 'p.status', 'm.name as brand_name',
                'lp.id as listing_id', 'lp.lazada_item_id', 'lp.live_status',
                'lp.lazada_deleted_at', 'lp.unlinked_at',
                'lp.last_sync_ok', 'lp.last_synced_at',
                'lp.last_sync_error_code', 'lp.last_sync_error_message',
                'lp.markup_percent', 'lp.markup_fixed'
            );
    }

    public function search(Builder $query, string $term): Builder
    {
        $like = '%' . addcslashes($term, '%_\\') . '%';

        return $query->where(function (Builder $w) use ($like) {
            $w->where('pd.name', 'like', $like)
                ->orWhere('p.sku', 'like', $like)
                ->orWhere('lp.lazada_item_id', 'like', $like)
                ->orWhereIn('p.product_id', $this->listings()->where('item_name', 'like', $like)->select('product_id'));
        });
    }

    public function linked(Builder $query): Builder
    {
        return $query->where(fn (Builder $w) => $w->whereNotNull('lp.lazada_item_id')->where('lp.lazada_item_id', '!=', ''));
    }

    public function notLinked(Builder $query): Builder
    {
        return $query->where(fn (Builder $w) => $w->whereNull('lp.lazada_item_id')->orWhere('lp.lazada_item_id', '=', ''));
    }

    public function stand(Builder $query, string $stand): Builder
    {
        return match ($stand) {
            'uploaded' => $this->linked($query),
            'not_uploaded' => $this->notLinked($query)->whereNull('lp.lazada_deleted_at'),
            'deleted' => $query->whereNotNull('lp.lazada_deleted_at'),
            default => $query,
        };
    }

    public function anyStatus(Builder $query): Builder
    {
        return $query->where(fn (Builder $w) => $w->where('p.status', 1)
            ->orWhereIn('p.product_id', $this->listings()->whereNotNull('lazada_item_id')->whereNull('lazada_deleted_at')->select('product_id')));
    }

    protected function errored(): array
    {
        return app(LazadaListingStates::class)->forStore($this->storeId)->erroredProductIds();
    }

    protected function catalogChanges(): array
    {
        return app(LazadaListingStates::class)->forStore($this->storeId)->productIdsIn('drift');
    }

    protected function readinessStamps(array $ids): array
    {
        return self::stamps($ids, $this->listings());
    }

    protected function readinessCompute(array $ids): array
    {
        $chosen = LazadaListing::query()->withoutGlobalScopes()->where('store_id', $this->storeId)
            ->whereNotNull('product_id')->whereIn('product_id', $ids ?: [0])
            ->orderBy('id')->get()->groupBy('product_id')
            ->map(fn ($rows) => $rows->first(fn ($l) => ! empty($l->lazada_item_id) && ! $l->unlinked_at) ?? $rows->last());
        $answers = $chosen->isEmpty() ? [] : app(LazadaListingReadiness::class)->forListings($chosen->values());

        $out = [];
        foreach ($ids as $pid) {
            $row = $chosen->get($pid);
            $r = $row ? ($answers[(int) $row->id] ?? null) : null;
            $out[(int) $pid] = $r === null
                ? ['ready' => false, 'gaps' => [['code' => 'unknown', 'label' => 'not checked yet']]]
                : ['ready' => (bool) ($r['ready'] ?? false), 'gaps' => array_values((array) ($r['gaps'] ?? []))];
        }

        return $out;
    }
}

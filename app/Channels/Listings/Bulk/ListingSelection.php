<?php

namespace App\Channels\Listings\Bulk;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ListingSelection
{
    public const MAX = 5000;

    public const UNSUPPORTED = ['sync_status', 'shopee_tab', 'lazada_tab', 'tiktok_tab', 'status_tab', 'live', 'failed', 'change', 'group', 'not_ready', 'catalog_change', 'not_on_store'];

    public static function refuseUnsupported(array $input): void
    {
        foreach (self::UNSUPPORTED as $key) {
            $value = $input[$key] ?? null;
            if ($value === null || $value === '' || $value === 'all' || $value === '0' || $value === 0 || $value === false) {
                continue;
            }
            throw ValidationException::withMessages(['all_matching' => 'Select all matching cannot follow this filter yet. Tick the products on the page instead.']);
        }
    }

    public static function ids(string $listingModel, int $storeId, array $filters): array
    {
        $listing = new $listingModel();
        $table = $listing->getTable();
        $langId = (int) config('catalog.default_language_id');

        $query = DB::table($table . ' as l')
            ->join('products as p', 'p.product_id', '=', 'l.product_id')
            ->where('l.store_id', $storeId);

        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $query->where(function ($w) use ($like, $langId) {
                $w->where('p.sku', 'like', $like)
                    ->orWhereIn('p.product_id', DB::table('product_descriptions')
                        ->where('language_id', $langId)->where('name', 'like', $like)->select('product_id'));
            });
        }
        if (isset($filters['brand']) && is_numeric($filters['brand'])) {
            $query->where('p.brand_id', (int) $filters['brand']);
        }
        if (($filters['catalog_status'] ?? '') === 'enabled') {
            $query->where('p.status', 1);
        } elseif (($filters['catalog_status'] ?? '') === 'disabled') {
            $query->where('p.status', 0);
        }
        if (isset($filters['catalog_category']) && (int) $filters['catalog_category'] > 0) {
            $query->whereIn('p.product_id', DB::table('product_categories')
                ->where('category_id', (int) $filters['catalog_category'])->select('product_id'));
        }
        $markup = (string) ($filters['markup'] ?? '');
        if ($markup === 'none') {
            $query->where(fn ($w) => $w->whereNull('l.markup_percent')->orWhere('l.markup_percent', 0))
                ->where(fn ($w) => $w->whereNull('l.markup_fixed')->orWhere('l.markup_fixed', 0));
        } elseif ($markup !== '' && str_contains($markup, ':')) {
            [$percent, $fixed] = explode(':', $markup, 2);
            foreach (['l.markup_percent' => $percent, 'l.markup_fixed' => $fixed] as $column => $value) {
                $value === '' || (float) $value == 0
                    ? $query->where(fn ($w) => $w->whereNull($column)->orWhere($column, 0))
                    : $query->where($column, round((float) $value, 2));
            }
        }
        if (! empty($filters['recent'])) {
            $query->where('l.created_at', '>=', now()->subDays(7));
        }

        $ids = $query->orderBy('l.product_id')->distinct()->limit(self::MAX + 1)->pluck('l.product_id')->map(fn ($v) => (int) $v)->all();
        if (count($ids) > self::MAX) {
            throw ValidationException::withMessages(['all_matching' => 'More than ' . number_format(self::MAX) . ' products match. Narrow the filters first.']);
        }

        return $ids;
    }
}

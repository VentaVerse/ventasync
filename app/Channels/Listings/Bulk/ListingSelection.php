<?php

namespace App\Channels\Listings\Bulk;

use App\Channels\Listings\ProductsFilters;
use App\Channels\Listings\ProductsSource;
use Illuminate\Validation\ValidationException;

final class ListingSelection
{
    public const MAX = 5000;

    public const UNSUPPORTED = ['shopee_tab', 'lazada_tab', 'tiktok_tab', 'ventacart_tab', 'pedallion_tab', 'store_tab', 'status_tab', 'live', 'state', 'group'];

    public static function refuseUnsupported(array $input, ?ProductsSource $source = null): void
    {
        $keys = self::UNSUPPORTED;
        if ($source !== null) {
            $missing = array_diff(ProductsFilters::FLAGS, $source->offers());
            $keys = array_merge($keys, $missing, in_array('catalog_change', $missing, true) ? ['change'] : []);
        }
        foreach ($keys as $key) {
            $value = $input[$key] ?? null;
            if ($value === null || $value === '' || $value === 'all' || $value === '0' || $value === 0 || $value === false) {
                continue;
            }
            throw self::refusal();
        }
    }

    public static function ids(ProductsSource $source, array $input): array
    {
        $ids = ProductsFilters::from($input, $source)->query($source)
            ->reorder()->select('p.product_id')->distinct()->orderBy('p.product_id')
            ->limit(self::MAX + 1)->pluck('p.product_id')->map(fn ($v) => (int) $v)->all();
        if (count($ids) > self::MAX) {
            throw ValidationException::withMessages(['all_matching' => 'More than ' . number_format(self::MAX) . ' products match. Narrow the filters first.']);
        }

        return $ids;
    }

    private static function refusal(): ValidationException
    {
        return ValidationException::withMessages(['all_matching' => 'Select all matching cannot follow this filter yet. Tick the products on the page instead.']);
    }
}

<?php

namespace App\Channels\Listings;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class ProductsFilters
{
    public const FLAGS = ['not_ready', 'recent', 'catalog_change', 'failed', 'not_on_store'];

    public const PICKS = ['markup', 'catalog_category', 'brand'];

    public const RECENT_DAYS = 7;

    private const ALIASES = ['change' => 'catalog_change'];

    private function __construct(
        public readonly string $q,
        public readonly string $catalogStatus,
        public readonly array $flags,
        public readonly ?string $markup,
        public readonly ?int $category,
        public readonly ?int $brand,
    ) {
    }

    private const OLD_SYNC_STATUS = ['error' => 'failed', 'not_uploaded' => 'not_on_store', 'not_listed' => 'not_on_store', 'ready' => 'not_on_store', 'not_ready' => 'not_on_store'];

    public static function from(array $input, ProductsSource $source): self
    {
        $q = is_string($input['q'] ?? null) ? mb_substr(trim($input['q']), 0, 200) : '';
        $status = in_array($input['catalog_status'] ?? null, ['enabled', 'disabled'], true) ? $input['catalog_status'] : 'all';

        $flags = [];
        $old = is_string($input['sync_status'] ?? null) ? trim($input['sync_status']) : '';
        if (isset(self::OLD_SYNC_STATUS[$old])) {
            $flags[self::OLD_SYNC_STATUS[$old]] = true;
        }

        foreach (self::ALIASES as $old => $new) {
            if (self::truthy($input[$old] ?? null)) {
                $flags[$new] = true;
            }
        }
        foreach (self::FLAGS as $flag) {
            if (self::truthy($input[$flag] ?? null)) {
                $flags[$flag] = true;
            }
        }
        $flags = array_values(array_intersect(self::FLAGS, array_keys($flags), $source->offers()));

        return new self($q, $status, $flags, self::markupKey($input['markup'] ?? null),
            self::id($input['catalog_category'] ?? null), self::id($input['brand'] ?? null));
    }

    public static function markupKey(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }
        $value = trim($value);
        if ($value === 'none') {
            return 'none';
        }
        if (! preg_match('/^([0-9]{0,6}(?:\.[0-9]{1,2})?):([0-9]{0,10}(?:\.[0-9]{1,2})?)$/', $value, $m)) {
            return null;
        }

        return self::pair((float) $m[1], (float) $m[2]);
    }

    public static function pair(?float $percent, ?float $fixed): string
    {
        $percent = round((float) $percent, 2);
        $fixed = round((float) $fixed, 2);
        if ($percent == 0.0 && $fixed == 0.0) {
            return 'none';
        }
        $n = fn (float $v) => rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.');

        return $n($percent) . ':' . $n($fixed);
    }

    private static function truthy(mixed $value): bool
    {
        return in_array($value, [1, '1', true, 'true', 'on'], true);
    }

    private static function id(mixed $value): ?int
    {
        $value = is_int($value) ? (string) $value : $value;

        return is_string($value) && ctype_digit($value) && (int) $value > 0 ? (int) $value : null;
    }

    public function has(string $flag): bool
    {
        return in_array($flag, $this->flags, true);
    }

    public function railActive(): bool
    {
        return $this->flags !== [] || $this->markup !== null || $this->category !== null || $this->brand !== null;
    }

    public function query(ProductsSource $source): Builder
    {
        return $this->apply($source->base(), $source);
    }

    public function apply(Builder $query, ProductsSource $source, array $skip = []): Builder
    {
        $skip = array_flip($skip);
        if (! isset($skip['q']) && $this->q !== '') {
            $source->search($query, $this->q);
        }
        if (! isset($skip['catalog_status'])) {
            match ($this->catalogStatus) {
                'enabled' => $query->where('p.status', 1),
                'disabled' => $query->where('p.status', 0),
                default => $source->anyStatus($query),
            };
        }
        foreach ($this->flags as $flag) {
            if (! isset($skip[$flag])) {
                $this->flag($query, $source, $flag);
            }
        }
        if (! isset($skip['markup']) && $this->markup !== null) {
            $this->markupWhere($query, $source, $this->markup);
        }
        if (! isset($skip['catalog_category']) && $this->category !== null) {
            $query->whereIn('p.product_id', DB::table('product_categories')->where('category_id', $this->category)->select('product_id'));
        }
        if (! isset($skip['brand']) && $this->brand !== null) {
            $query->where('p.brand_id', $this->brand);
        }

        return $query;
    }

    public function flag(Builder $query, ProductsSource $source, string $flag): Builder
    {
        return match ($flag) {
            'not_ready' => $source->notLinked($query->whereIn('p.product_id', $this->readiness($source))),
            'recent' => $query->whereIn('p.product_id', $source->pickedListings()
                ->where('created_at', '>=', now()->subDays(self::RECENT_DAYS))->select('product_id')),
            'catalog_change' => $query->whereIn('p.product_id', $source->changedIds() ?: [0]),
            'failed' => $query->whereIn('p.product_id', $source->failedIds() ?: [0]),
            'not_on_store' => $source->notLinked($query),
            default => $query,
        };
    }

    private function readiness(ProductsSource $source): Builder
    {
        if ($this->has('not_ready')) {
            $source->refreshReadiness();
        }

        return $source->notReady();
    }

    private function markupWhere(Builder $query, ProductsSource $source, string $key): void
    {
        $listings = $source->pickedListings();
        $blank = fn (string $column) => fn (Builder $w) => $w->whereNull($column)->orWhere($column, 0);
        if ($key === 'none') {
            $listings->where($blank('markup_percent'))->where($blank('markup_fixed'));
            $query->where(fn (Builder $w) => $w->whereIn('p.product_id', $listings->select('product_id'))
                ->orWhereNotIn('p.product_id', $source->listings()->select('product_id')));

            return;
        }
        [$percent, $fixed] = array_map('floatval', explode(':', $key, 2));
        foreach (['markup_percent' => $percent, 'markup_fixed' => $fixed] as $column => $value) {
            $value == 0.0 ? $listings->where($blank($column)) : $listings->where($column, $value);
        }
        $query->whereIn('p.product_id', $listings->select('product_id'));
    }

    public function counts(ProductsSource $source, \Closure $scope): array
    {
        $count = fn (Builder $q) => (int) (clone $q)->reorder()->distinct()->count('p.product_id');
        $ids = fn (array $skip) => $this->apply($scope(), $source, $skip)->reorder()->select('p.product_id');

        $out = ['store' => $count($this->apply($scope(), $source, array_merge(self::FLAGS, self::PICKS)))];
        $out['flags'] = [];
        foreach ($source->offers() as $flag) {
            $out['flags'][$flag] = $count($this->flag($this->apply($scope(), $source, [$flag]), $source, $flag));
        }
        $out['unchecked'] = in_array('not_ready', $source->offers(), true) && ! $this->has('not_ready')
            && $source->notLinked($this->apply($scope(), $source, ['not_ready']))->reorder()
                ->whereNotIn('p.product_id', $source->checked())->exists();

        $markups = [];
        foreach ($source->pickedListings()->whereIn('product_id', $ids(['markup']))
            ->selectRaw('markup_percent as pc, markup_fixed as fx, COUNT(DISTINCT product_id) as n')
            ->groupBy('markup_percent', 'markup_fixed')->get() as $row) {
            $key = self::pair($row->pc === null ? null : (float) $row->pc, $row->fx === null ? null : (float) $row->fx);
            $markups[$key] = ($markups[$key] ?? 0) + (int) $row->n;
        }
        $bare = $count($this->apply($scope(), $source, ['markup'])->whereNotIn('p.product_id', $source->listings()->select('product_id')));
        if ($bare > 0) {
            $markups['none'] = ($markups['none'] ?? 0) + $bare;
        }
        if ($this->markup !== null && ! isset($markups[$this->markup])) {
            $markups[$this->markup] = 0;
        }
        $out['markup'] = $markups;

        $langId = (int) config('catalog.default_language_id');
        $out['categories'] = DB::table('product_categories as pc')
            ->join('category_descriptions as cd', fn ($j) => $j->on('cd.category_id', '=', 'pc.category_id')->where('cd.language_id', '=', $langId))
            ->whereIn('pc.product_id', $ids(['catalog_category']))
            ->groupBy('pc.category_id', 'cd.name')
            ->selectRaw('pc.category_id as id, cd.name as name, COUNT(DISTINCT pc.product_id) as n')
            ->get()->map(fn ($r) => ['id' => (int) $r->id, 'name' => html_entity_decode((string) $r->name, ENT_QUOTES | ENT_HTML5, 'UTF-8'), 'count' => (int) $r->n])->all();

        $out['brands'] = DB::table('products as bp')
            ->join('brands as b', 'b.brand_id', '=', 'bp.brand_id')
            ->whereIn('bp.product_id', $ids(['brand']))
            ->groupBy('b.brand_id', 'b.name')
            ->selectRaw('b.brand_id as id, b.name as name, COUNT(DISTINCT bp.product_id) as n')
            ->get()->map(fn ($r) => ['id' => (int) $r->id, 'name' => html_entity_decode((string) $r->name, ENT_QUOTES | ENT_HTML5, 'UTF-8'), 'count' => (int) $r->n])->all();

        foreach (['categories' => $this->category, 'brands' => $this->brand] as $key => $chosen) {
            if ($chosen !== null && ! collect($out[$key])->contains('id', $chosen)) {
                $name = $key === 'brands'
                    ? DB::table('brands')->where('brand_id', $chosen)->value('name')
                    : DB::table('category_descriptions')->where('category_id', $chosen)->where('language_id', $langId)->value('name');
                if ($name !== null) {
                    $out[$key][] = ['id' => $chosen, 'name' => html_entity_decode((string) $name, ENT_QUOTES | ENT_HTML5, 'UTF-8'), 'count' => 0];
                }
            }
        }

        return $out;
    }

    public function params(): array
    {
        $out = [];
        foreach ($this->flags as $flag) {
            $out[$flag] = 1;
        }
        if ($this->markup !== null) {
            $out['markup'] = $this->markup;
        }
        if ($this->category !== null) {
            $out['catalog_category'] = $this->category;
        }
        if ($this->brand !== null) {
            $out['brand'] = $this->brand;
        }

        return $out;
    }

    public function selection(): array
    {
        return array_filter([
            'q' => $this->q,
            'catalog_status' => $this->catalogStatus === 'all' ? '' : $this->catalogStatus,
        ], fn ($v) => $v !== '') + $this->params();
    }
}

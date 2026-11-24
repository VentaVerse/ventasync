<?php

namespace App\Channels\Listings;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

abstract class ProductsSource
{
    private ?array $changed = null;

    private ?array $notReady = null;

    private ?array $failed = null;

    public function __construct(protected readonly int $storeId)
    {
    }

    abstract public function channel(): string;

    abstract public function label(): string;

    abstract public function listingTable(): string;

    abstract protected function titleColumn(): string;

    abstract public function linked(Builder $query): Builder;

    abstract public function notLinked(Builder $query): Builder;

    abstract protected function catalogChanges(): array;

    abstract protected function readinessStamps(array $ids): array;

    abstract protected function readinessCompute(array $ids): array;

    public function storeId(): int
    {
        return $this->storeId;
    }

    public function offers(): array
    {
        return ProductsFilters::FLAGS;
    }

    public function stands(): array
    {
        return ['all', 'not_uploaded', 'uploaded'];
    }

    public function listings(): Builder
    {
        return DB::table($this->listingTable())->where('store_id', $this->storeId);
    }

    protected function scope(Builder $query): Builder
    {
        return $query->whereIn('p.product_id', $this->listings()->select('product_id'));
    }

    public function base(): Builder
    {
        $langId = (int) config('catalog.default_language_id');

        return $this->scope(DB::table('products as p')
            ->leftJoin('product_descriptions as pd', function ($j) use ($langId) {
                $j->on('p.product_id', '=', 'pd.product_id')->where('pd.language_id', '=', $langId);
            })
            ->leftJoin('brands as m', 'p.brand_id', '=', 'm.brand_id')
            ->select('p.product_id', 'pd.name', 'p.image', 'p.sku', 'p.price', 'p.quantity', 'p.status', 'm.name as brand_name'));
    }

    public function search(Builder $query, string $term): Builder
    {
        $like = '%' . addcslashes($term, '%_\\') . '%';

        return $query->where(function (Builder $w) use ($like) {
            $w->where('pd.name', 'like', $like)
                ->orWhere('p.sku', 'like', $like)
                ->orWhereIn('p.product_id', $this->listings()->where($this->titleColumn(), 'like', $like)->select('product_id'));
        });
    }

    public function anyStatus(Builder $query): Builder
    {
        return $query;
    }

    public function stand(Builder $query, string $stand): Builder
    {
        return match ($stand) {
            'uploaded' => $this->linked($query),
            'not_uploaded' => $this->notLinked($query),
            default => $query,
        };
    }

    public function changedIds(): array
    {
        return $this->changed ??= array_values(array_unique(array_map('intval', $this->catalogChanges())));
    }

    protected function errored(): array
    {
        return $this->listings()->whereNotNull('last_push_error')->where('last_push_error', '!=', '')
            ->pluck('product_id')->all();
    }

    public function failedIds(): array
    {
        return $this->failed ??= array_values(array_unique(array_map('intval', $this->errored())));
    }

    public function notReadyIds(): array
    {
        if ($this->notReady !== null) {
            return $this->notReady;
        }
        $ids = $this->notLinked($this->base())->reorder()->select('p.product_id')
            ->distinct()->pluck('p.product_id')->map(fn ($v) => (int) $v)->all();
        $answers = ReadinessCache::resolve(
            $this->channel(), $this->storeId, $ids,
            fn (array $x) => $this->readinessStamps($x),
            fn (array $x) => $this->readinessCompute($x),
        );

        return $this->notReady = array_keys(array_filter($answers, fn (array $a) => ! $a['ready']));
    }

    protected static function readinessAnswers(array $ids, array $answers, bool $missingIsReady = true): array
    {
        $out = [];
        foreach ($ids as $pid) {
            $answer = $answers[(int) $pid] ?? null;
            $gaps = $answer === null
                ? ($missingIsReady ? [] : [['code' => 'unknown', 'label' => 'not checked yet']])
                : array_values((array) ($answer['gaps'] ?? []));
            $out[(int) $pid] = ['ready' => $gaps === [], 'gaps' => $gaps];
        }

        return $out;
    }

    protected static function stamps(array $ids, ?Builder ...$tables): array
    {
        $prod = DB::table('products')->whereIn('product_id', $ids)->pluck('date_modified', 'product_id');
        $parts = [];
        foreach ($tables as $table) {
            $parts[] = $table === null ? [] : $table->whereIn('product_id', $ids)
                ->selectRaw('product_id, MAX(updated_at) as mu')->groupBy('product_id')->pluck('mu', 'product_id');
        }
        $out = [];
        foreach ($ids as $pid) {
            $line = (string) ($prod[$pid] ?? '');
            foreach ($parts as $part) {
                $line .= '|' . ($part[$pid] ?? '');
            }
            $out[(int) $pid] = md5($line);
        }

        return $out;
    }
}

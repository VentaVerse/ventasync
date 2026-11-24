<?php

namespace App\Channels\Listings\Bulk;

use Illuminate\Database\Eloquent\Model;

abstract class ChannelListingFields implements ListingFields
{
    private array $listings = [];

    public function __construct(protected readonly int $storeId)
    {
    }

    abstract protected function listingModel(): string;

    abstract public function channel(): string;

    protected function categoryColumn(): ?string
    {
        return null;
    }

    public function storeId(): int
    {
        return $this->storeId;
    }

    public function load(array $productIds, bool $lock = false): array
    {
        $productIds = array_values(array_unique(array_filter(array_map('intval', $productIds), fn ($id) => $id > 0)));
        $model = $this->listingModel();
        $found = [];
        if ($productIds !== []) {
            $query = $model::query()->withoutGlobalScopes()
                ->where('store_id', $this->storeId)->whereIn('product_id', $productIds)->orderBy('id');
            if ($lock) {
                $query->lockForUpdate();
            }
            foreach ($query->get() as $row) {
                $found[(int) $row->product_id] ??= $row;
            }
        }
        foreach ($productIds as $pid) {
            unset($this->listings[$pid]);
            if (isset($found[$pid])) {
                $this->listings[$pid] = $found[$pid];
            }
        }

        return $found;
    }

    public function listing(int $productId): Model
    {
        if (! isset($this->listings[$productId])) {
            $this->load([$productId]);
        }
        $model = $this->listingModel();

        return $this->listings[$productId]
            ?? (new $model())->forceFill(['store_id' => $this->storeId, 'product_id' => $productId]);
    }

    public function attributes(Model $listing): array
    {
        return (array) ($listing->attribute_values ?? []);
    }

    public function save(Model $listing, array $attributes): void
    {
        if (array_key_exists('attribute_values', $listing->getCasts())) {
            $listing->attribute_values = $attributes === [] ? null : $attributes;
        }
        $listing->save();
    }

    public function categoryAttributeKeys(string $categoryId): ?array
    {
        return null;
    }

    public function category(Model $listing): ?string
    {
        $column = $this->categoryColumn();
        if ($column === null) {
            return null;
        }
        $value = $listing->{$column};

        return BulkField::blank($value) ? null : (string) $value;
    }

    public function categories(array $productIds): array
    {
        $column = $this->categoryColumn();
        if ($column === null) {
            return [];
        }
        $model = $this->listingModel();
        $out = [];
        foreach (array_chunk(array_values(array_unique(array_map('intval', $productIds))), 1000) as $chunk) {
            foreach ($model::query()->withoutGlobalScopes()->where('store_id', $this->storeId)
                ->whereIn('product_id', $chunk)->distinct()->pluck($column) as $value) {
                $out[BulkField::blank($value) ? '' : (string) $value] = true;
            }
        }

        return array_keys($out);
    }

    public function hasAnswers(): bool
    {
        return false;
    }

    public function brandNeedsCategory(): bool
    {
        return false;
    }

    public function brandAccepts(mixed $value, ?string $categoryId): bool
    {
        return true;
    }

    public function catalogBrand(Model $listing, string $brandName): mixed
    {
        return null;
    }

    public function itemPrice(Model $listing, float $catalogPrice, bool $hasVariations): float
    {
        return $listing->itemPriceFor($catalogPrice, $hasVariations);
    }

    public function variationPrice(Model $listing, float $base): float
    {
        return $listing->priceFor($base);
    }

    protected function categoryField(string $column, \Closure $name, \Closure $accepts): BulkField
    {
        return BulkField::column(BulkField::CATEGORY, 'Category', $column, function ($v) use ($name) {
            $path = \App\Channels\Listings\CategoryTree::path($this->channel(), $this->storeId, (int) $v);
            $names = array_values(array_filter(array_map(fn ($p) => (string) ($p['name'] ?? ''), $path)));

            return $names !== [] ? implode(' > ', $names) : ((string) $name($v) ?: 'A category not in the saved list');
        }, $accepts);
    }
}

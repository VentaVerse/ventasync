<?php

namespace App\Channels\Listings\Bulk;

use Illuminate\Database\Eloquent\Model;

final class WithParcel implements ListingFields
{
    public function __construct(private readonly ListingFields $inner) {}

    public function fields(): array
    {
        return [...$this->inner->fields(), BulkField::parcel()];
    }

    public function listing(int $productId): Model
    {
        return $this->inner->listing($productId);
    }

    public function attributes(Model $listing): array
    {
        return $this->inner->attributes($listing);
    }

    public function save(Model $listing, array $attributes): void
    {
        $this->inner->save($listing, $attributes);
    }

    public function categoryAttributeKeys(string $categoryId): ?array
    {
        return $this->inner->categoryAttributeKeys($categoryId);
    }

    public function channel(): string
    {
        return $this->inner->channel();
    }

    public function storeId(): int
    {
        return $this->inner->storeId();
    }

    public function load(array $productIds, bool $lock = false): array
    {
        return $this->inner->load($productIds, $lock);
    }

    public function category(Model $listing): ?string
    {
        return $this->inner->category($listing);
    }

    public function categories(array $productIds): array
    {
        return $this->inner->categories($productIds);
    }

    public function hasAnswers(): bool
    {
        return $this->inner->hasAnswers();
    }

    public function brandNeedsCategory(): bool
    {
        return $this->inner->brandNeedsCategory();
    }

    public function brandAccepts(mixed $value, ?string $categoryId): bool
    {
        return $this->inner->brandAccepts($value, $categoryId);
    }

    public function catalogBrand(Model $listing, string $brandName): mixed
    {
        return $this->inner->catalogBrand($listing, $brandName);
    }

    public function itemPrice(Model $listing, float $catalogPrice, bool $hasVariations): float
    {
        return $this->inner->itemPrice($listing, $catalogPrice, $hasVariations);
    }

    public function variationPrice(Model $listing, float $base): float
    {
        return $this->inner->variationPrice($listing, $base);
    }

    public function inner(): ListingFields
    {
        return $this->inner;
    }
}

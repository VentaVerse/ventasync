<?php

namespace App\Channels\Listings\Bulk;

use Illuminate\Database\Eloquent\Model;

interface ListingFields
{
    public function fields(): array;

    public function listing(int $productId): Model;

    public function attributes(Model $listing): array;

    public function save(Model $listing, array $attributes): void;

    public function categoryAttributeKeys(string $categoryId): ?array;

    public function channel(): string;

    public function storeId(): int;

    public function load(array $productIds, bool $lock = false): array;

    public function category(Model $listing): ?string;

    public function categories(array $productIds): array;

    public function hasAnswers(): bool;

    public function brandNeedsCategory(): bool;

    public function brandAccepts(mixed $value, ?string $categoryId): bool;

    public function catalogBrand(Model $listing, string $brandName): mixed;

    public function itemPrice(Model $listing, float $catalogPrice, bool $hasVariations): float;

    public function variationPrice(Model $listing, float $base): float;
}

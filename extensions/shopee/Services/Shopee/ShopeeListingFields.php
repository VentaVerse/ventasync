<?php

namespace Extensions\Shopee\Services\Shopee;

use App\Channels\Listings\Bulk\BulkField;
use App\Channels\Listings\Bulk\ChannelListingFields;
use Extensions\Shopee\Models\ShopeeBrand;
use Extensions\Shopee\Models\ShopeeCategory;
use Extensions\Shopee\Models\ShopeeCategoryTemplate;
use Extensions\Shopee\Models\ShopeeListing;
use Extensions\Shopee\Models\ShopeeLogistic;
use Illuminate\Database\Eloquent\Model;

final class ShopeeListingFields extends ChannelListingFields implements \App\Channels\Listings\Bulk\HasCourierOptions
{
    private array $brands = [];

    private array $keys = [];

    public function channel(): string
    {
        return 'shopee';
    }

    protected function listingModel(): string
    {
        return ShopeeListing::class;
    }

    protected function categoryColumn(): ?string
    {
        return 'shopee_category_id';
    }

    public function fields(): array
    {
        return [
            $this->categoryField('shopee_category_id',
                fn ($v) => ShopeeCategory::query()->where('category_id', (int) $v)->value('name'),
                fn ($v) => is_numeric($v) && (int) $v > 0 && ShopeeCategory::query()->where('category_id', (int) $v)->where('leaf', 1)->exists()),
            BulkField::column(BulkField::BRAND, 'Brand', 'shopee_brand_id',
                fn ($v) => (string) (ShopeeBrand::query()->where('brand_id', (int) $v)->value('name') ?? 'Brand ' . $v),
                fn ($v) => is_numeric($v) && (int) $v > 0 && ShopeeBrand::query()->where('brand_id', (int) $v)->exists())->blankAs('No brand'),
            new BulkField('couriers', 'Couriers',
                fn (Model $m) => BulkField::blank($m->logistic_ids) ? null : $m->logistic_ids,
                function (Model $m, $v) {
                    $m->logistic_ids = $v === null ? null : array_values(array_unique(array_map('intval', (array) $v)));
                },
                fn ($v) => ShopeeLogistic::query()->where('store_id', $this->storeId)
                    ->whereIn('logistics_channel_id', array_map('intval', (array) $v))->pluck('logistics_channel_name')->implode(', ') ?: implode(', ', (array) $v),
                false,
                fn ($v) => $this->couriersAccepted($v)),
            BulkField::markup(),
            BulkField::watermark($this->channel(), $this->storeId),
            BulkField::descriptionPrefix($this->channel(), $this->storeId),
            BulkField::descriptionSuffix($this->channel(), $this->storeId),
        ];
    }

    public function hasAnswers(): bool
    {
        return true;
    }

    public function brandNeedsCategory(): bool
    {
        return true;
    }

    public function brandAccepts(mixed $value, ?string $categoryId): bool
    {
        return $categoryId !== null && (int) $categoryId > 0
            && ShopeeBrand::query()->where('category_id', (int) $categoryId)->where('brand_id', (int) $value)->exists();
    }

    public function categoryAttributeKeys(string $categoryId): ?array
    {
        if (! array_key_exists($categoryId, $this->keys)) {
            $template = (int) $categoryId > 0 ? ShopeeCategoryTemplate::query()->where('category_id', (int) $categoryId)->first() : null;
            $this->keys[$categoryId] = $template
                ? array_values(array_filter(array_map(fn ($a) => (string) ($a['key'] ?? ''), ShopeeCategoryAttributes::extract($template->attributes)), fn ($k) => $k !== ''))
                : null;
        }

        return $this->keys[$categoryId];
    }

    public function catalogBrand(Model $listing, string $brandName): mixed
    {
        $category = (int) ($listing->shopee_category_id ?? 0);
        if ($category <= 0) {
            return null;
        }
        $memo = $category . '|' . mb_strtolower($brandName);
        if (! array_key_exists($memo, $this->brands)) {
            $id = ShopeeBrand::query()->where('category_id', $category)
                ->whereRaw('LOWER(name) = ?', [mb_strtolower($brandName)])->orderBy('id')->value('brand_id');
            $this->brands[$memo] = $id === null ? null : (int) $id;
        }

        return $this->brands[$memo];
    }

    public function courierOptions(): array
    {
        return ShopeeLogistic::query()->withoutGlobalScopes()->where('store_id', $this->storeId)
            ->orderByDesc('enabled')->orderBy('logistics_channel_name')
            ->get(['logistics_channel_id', 'logistics_channel_name'])
            ->unique('logistics_channel_id')
            ->map(fn ($l) => ['id' => (int) $l->logistics_channel_id, 'name' => (string) $l->logistics_channel_name])
            ->values()->all();
    }

    private function couriersAccepted(mixed $value): bool
    {
        if (! is_array($value) || $value === [] || count($value) > 50) {
            return false;
        }
        $ids = [];
        foreach ($value as $id) {
            if (! is_numeric($id) || (int) $id <= 0) {
                return false;
            }
            $ids[(int) $id] = true;
        }

        return ShopeeLogistic::query()->where('store_id', $this->storeId)
            ->whereIn('logistics_channel_id', array_keys($ids))->distinct()->count('logistics_channel_id') === count($ids);
    }
}

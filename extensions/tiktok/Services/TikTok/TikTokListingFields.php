<?php

namespace Extensions\TikTok\Services\TikTok;

use App\Channels\Listings\Bulk\BulkField;
use App\Channels\Listings\Bulk\ChannelListingFields;
use Extensions\TikTok\Models\TikTokCategory;
use Extensions\TikTok\Models\TikTokCategoryTemplate;
use Extensions\TikTok\Models\TikTokListing;
use Illuminate\Database\Eloquent\Model;

final class TikTokListingFields extends ChannelListingFields
{
    private array $brands = [];

    private array $keys = [];

    public function channel(): string
    {
        return 'tiktok';
    }

    protected function listingModel(): string
    {
        return TikTokListing::class;
    }

    protected function categoryColumn(): ?string
    {
        return 'tiktok_category_id';
    }

    public function fields(): array
    {
        return [
            $this->categoryField('tiktok_category_id',
                fn ($v) => TikTokCategory::query()->whereKey((string) $v)->value('name'),
                fn ($v) => is_scalar($v) && trim((string) $v) !== '' && TikTokCategory::query()->whereKey((string) $v)->where('is_leaf', 1)->exists()),
            (new BulkField(
                BulkField::BRAND,
                'Brand',
                fn (Model $m) => trim((string) ($m->brand_id ?? '')) !== '' ? [(string) $m->brand_id, $m->brand_name] : null,
                function (Model $m, $value) {
                    [$m->brand_id, $m->brand_name] = $value ?? [null, null];
                },
                fn ($v) => trim((string) ($v[1] ?? '')) !== '' ? (string) $v[1] : 'Brand ' . ($v[0] ?? ''),
                true,
                fn ($v) => is_array($v) && count($v) === 2 && array_is_list($v)
                    && is_scalar($v[0]) && preg_match('/^[0-9A-Za-z_-]{1,64}$/', (string) $v[0]) === 1
                    && ($v[1] === null || (is_string($v[1]) && mb_strlen($v[1]) <= 191)),
            ))->blankAs('No brand'),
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

    public function categoryAttributeKeys(string $categoryId): ?array
    {
        if (! array_key_exists($categoryId, $this->keys)) {
            $template = trim($categoryId) !== '' ? TikTokCategoryTemplate::query()->where('category_id', $categoryId)->first() : null;
            $this->keys[$categoryId] = $template
                ? array_values(array_filter(array_map(fn ($r) => (string) ($r['key'] ?? ''), app(TikTokAttributes::class)->rows($template)), fn ($k) => $k !== ''))
                : null;
        }

        return $this->keys[$categoryId];
    }

    public function catalogBrand(Model $listing, string $brandName): mixed
    {
        $category = trim((string) ($listing->tiktok_category_id ?? ''));
        if ($category === '') {
            return null;
        }
        $memo = $category . '|' . mb_strtolower($brandName);
        if (! array_key_exists($memo, $this->brands)) {
            $row = TikTokListing::query()->withoutGlobalScopes()
                ->where('store_id', $this->storeId)->where('tiktok_category_id', $category)
                ->whereNotNull('brand_id')->where('brand_id', '!=', '')
                ->whereRaw('LOWER(brand_name) = ?', [mb_strtolower($brandName)])
                ->orderBy('id')->first(['brand_id', 'brand_name']);
            $this->brands[$memo] = $row ? [(string) $row->brand_id, (string) $row->brand_name] : null;
        }

        return $this->brands[$memo];
    }

    public function itemPrice(Model $listing, float $catalogPrice, bool $hasVariations): float
    {
        return $listing->priceFor($listing->startingPrice($catalogPrice, $hasVariations));
    }
}

<?php

namespace Extensions\Lazada\Services\Lazada;

use App\Channels\Listings\Bulk\BulkField;
use App\Channels\Listings\Bulk\ChannelListingFields;
use Extensions\Lazada\Models\LazadaBrand;
use Extensions\Lazada\Models\LazadaCategory;
use Extensions\Lazada\Models\LazadaCategoryTemplate;
use Extensions\Lazada\Models\LazadaListing;
use Extensions\Lazada\Models\LazadaListingAttribute;
use Extensions\Lazada\Models\LazadaStore;
use Illuminate\Database\Eloquent\Model;

final class LazadaListingFields extends ChannelListingFields
{
    private ?string $region = null;

    private array $answers = [];

    private array $brands = [];

    private array $keys = [];

    public function channel(): string
    {
        return 'lazada';
    }

    protected function listingModel(): string
    {
        return LazadaListing::class;
    }

    protected function categoryColumn(): ?string
    {
        return 'primary_category_id';
    }

    public function fields(): array
    {
        return [
            $this->categoryField('primary_category_id',
                fn ($v) => LazadaCategory::query()->where('category_id', (int) $v)->value('name'),
                fn ($v) => is_numeric($v) && (int) $v > 0 && LazadaCategory::query()->where('category_id', (int) $v)->where('leaf', 1)->exists()),
            (new BulkField(
                BulkField::BRAND,
                'Brand',
                fn (Model $m) => (int) ($m->brand_id ?? 0) > 0 || trim((string) ($m->brand_name_override ?? '')) !== ''
                    ? [$m->brand_id ? (int) $m->brand_id : null, $m->brand_name_override]
                    : null,
                function (Model $m, $value) {
                    [$m->brand_id, $m->brand_name_override] = $value ?? [null, null];
                },
                fn ($v) => trim((string) ($v[1] ?? '')) !== '' ? (string) $v[1] : (string) (LazadaBrand::query()->where('brand_id', (int) ($v[0] ?? 0))->value('name') ?? 'Brand ' . ($v[0] ?? '')),
                true,
                fn ($v) => $this->brandAccepted($v),
            ))->blankAs('No brand'),
            BulkField::markup(),
            BulkField::watermark($this->channel(), $this->storeId),
            BulkField::descriptionPrefix($this->channel(), $this->storeId),
            BulkField::descriptionSuffix($this->channel(), $this->storeId),
        ];
    }

    public function load(array $productIds, bool $lock = false): array
    {
        $found = parent::load($productIds, $lock);
        $ids = array_map(fn ($l) => (int) $l->id, array_values($found));
        foreach ($ids as $id) {
            $this->answers[$id] = [];
        }
        foreach (array_chunk($ids, 500) as $chunk) {
            foreach (LazadaListingAttribute::query()->whereIn('lazada_listing_id', $chunk)->get(['lazada_listing_id', 'attribute_key', 'value']) as $row) {
                $this->answers[(int) $row->lazada_listing_id][(string) $row->attribute_key] = $row->value;
            }
        }

        return $found;
    }

    public function attributes(Model $listing): array
    {
        if (! $listing->exists) {
            return [];
        }

        return $this->answers[(int) $listing->id]
            ??= LazadaListingAttribute::query()->where('lazada_listing_id', $listing->id)->pluck('value', 'attribute_key')->all();
    }

    public function save(Model $listing, array $attributes): void
    {
        $listing->save();
        $own = $this->attributes($listing);
        $gone = array_diff(array_map('strval', array_keys($own)), array_map('strval', array_keys($attributes)));
        if ($gone !== []) {
            LazadaListingAttribute::query()->where('lazada_listing_id', $listing->id)->whereIn('attribute_key', array_values($gone))->delete();
        }
        foreach ($attributes as $key => $value) {
            $stored = is_array($value) ? json_encode($value) : (string) $value;
            if (! array_key_exists($key, $own) || (string) $own[$key] !== $stored) {
                LazadaListingAttribute::query()->updateOrCreate(
                    ['lazada_listing_id' => $listing->id, 'attribute_key' => (string) $key],
                    ['value' => $stored]
                );
            }
        }
        $this->answers[(int) $listing->id] = array_map(fn ($v) => is_array($v) ? json_encode($v) : (string) $v, $attributes);
    }

    public function hasAnswers(): bool
    {
        return true;
    }

    public function categoryAttributeKeys(string $categoryId): ?array
    {
        if (! array_key_exists($categoryId, $this->keys)) {
            $template = (int) $categoryId > 0
                ? LazadaCategoryTemplate::query()->where('region', $this->region())->where('primary_category_id', (int) $categoryId)->first()
                : null;
            $this->keys[$categoryId] = $template && $template->template_body
                ? array_values(array_filter(array_map(fn ($a) => (string) ($a['key'] ?? ''), app(LazadaAttributes::class)->extractAttributes($template->template_body, false)), fn ($k) => $k !== ''))
                : null;
        }

        return $this->keys[$categoryId];
    }

    public function catalogBrand(Model $listing, string $brandName): mixed
    {
        $memo = mb_strtolower($brandName);
        if (! array_key_exists($memo, $this->brands)) {
            $id = LazadaBrand::query()->where('region', $this->region())
                ->whereRaw('LOWER(name) = ?', [$memo])->orderBy('id')->value('brand_id');
            $this->brands[$memo] = $id === null ? null : [(int) $id, null];
        }

        return $this->brands[$memo];
    }

    public function itemPrice(Model $listing, float $catalogPrice, bool $hasVariations): float
    {
        return $this->variationPrice($listing, $hasVariations ? $catalogPrice : LazadaPushPayload::startingPrice($listing, $catalogPrice));
    }

    public function variationPrice(Model $listing, float $base): float
    {
        return LazadaPushPayload::computeFinalPrice(
            $base,
            $listing->markup_fixed !== null ? (float) $listing->markup_fixed : null,
            $listing->markup_percent !== null ? (float) $listing->markup_percent : null,
        );
    }

    private function region(): string
    {
        return $this->region ??= (string) (LazadaStore::query()->whereKey($this->storeId)->value('region') ?? '');
    }

    private function brandAccepted(mixed $value): bool
    {
        if (! is_array($value) || count($value) !== 2 || ! array_is_list($value)) {
            return false;
        }
        [$id, $override] = $value;
        if ($override !== null && (! is_string($override) || mb_strlen($override) > 255)) {
            return false;
        }
        if ($id === null) {
            return is_string($override) && trim($override) !== '';
        }

        return is_numeric($id) && (int) $id > 0
            && LazadaBrand::query()->where('region', $this->region())->where('brand_id', (int) $id)->exists();
    }
}

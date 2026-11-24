<?php

namespace Extensions\OpenCart\Services\OpenCart;

use App\Channels\Listings\Bulk\BulkField;
use App\Channels\Listings\Bulk\ChannelListingFields;
use Extensions\OpenCart\Models\OpenCartCategory;
use Extensions\OpenCart\Models\OpenCartListing;

final class OpenCartListingFields extends ChannelListingFields
{
    public function channel(): string
    {
        return 'opencart';
    }

    protected function listingModel(): string
    {
        return OpenCartListing::class;
    }

    protected function categoryColumn(): ?string
    {
        return 'opencart_category_id';
    }

    public function fields(): array
    {
        return [
            $this->categoryField('opencart_category_id',
                fn ($v) => OpenCartCategory::query()->where('store_id', $this->storeId)->where('opencart_category_id', (int) $v)->value('name'),
                fn ($v) => is_numeric($v) && (int) $v > 0 && OpenCartCategory::query()->where('store_id', $this->storeId)->where('opencart_category_id', (int) $v)->exists()),
            BulkField::markup(),
            BulkField::watermark($this->channel(), $this->storeId),
            BulkField::descriptionPrefix($this->channel(), $this->storeId),
            BulkField::descriptionSuffix($this->channel(), $this->storeId),
        ];
    }
}

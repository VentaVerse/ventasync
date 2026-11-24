<?php

namespace Extensions\Magento\Services\Magento;

use App\Channels\Listings\Bulk\BulkField;
use App\Channels\Listings\Bulk\ChannelListingFields;
use Extensions\Magento\Models\MagentoCategory;
use Extensions\Magento\Models\MagentoListing;
use Illuminate\Database\Eloquent\Model;

final class MagentoListingFields extends ChannelListingFields
{
    public function channel(): string
    {
        return 'magento';
    }

    protected function listingModel(): string
    {
        return MagentoListing::class;
    }

    protected function categoryColumn(): ?string
    {
        return 'magento_category_id';
    }

    public function fields(): array
    {
        return [
            $this->categoryField('magento_category_id',
                fn ($v) => MagentoCategory::query()->where('store_id', $this->storeId)->where('magento_category_id', (int) $v)->value('name'),
                fn ($v) => is_numeric($v) && (int) $v > 0 && MagentoCategory::query()->where('store_id', $this->storeId)->where('magento_category_id', (int) $v)->exists()),
            BulkField::markup(),
            BulkField::watermark($this->channel(), $this->storeId),
            BulkField::descriptionPrefix($this->channel(), $this->storeId),
            BulkField::descriptionSuffix($this->channel(), $this->storeId),
        ];
    }

    public function itemPrice(Model $listing, float $catalogPrice, bool $hasVariations): float
    {
        return $listing->priceFor(MagentoListing::startingPrice($listing, $catalogPrice, $hasVariations));
    }
}

<?php

namespace Extensions\VentaCart\Services\VentaCart;

use App\Channels\Listings\Bulk\BulkField;
use App\Channels\Listings\Bulk\ChannelListingFields;
use Extensions\VentaCart\Models\VentaCartCategory;
use Extensions\VentaCart\Models\VentaCartListing;
use Illuminate\Database\Eloquent\Model;

final class VentaCartListingFields extends ChannelListingFields
{
    public function channel(): string
    {
        return 'ventacart';
    }

    protected function listingModel(): string
    {
        return VentaCartListing::class;
    }

    protected function categoryColumn(): ?string
    {
        return 'ventacart_category_id';
    }

    public function fields(): array
    {
        return [
            $this->categoryField('ventacart_category_id',
                fn ($v) => VentaCartCategory::query()->where('store_id', $this->storeId)->where('ventacart_category_id', (int) $v)->value('name'),
                fn ($v) => is_numeric($v) && (int) $v > 0 && VentaCartCategory::query()->where('store_id', $this->storeId)->where('ventacart_category_id', (int) $v)->exists()),
            BulkField::markup(),
            BulkField::watermark($this->channel(), $this->storeId),
            BulkField::descriptionPrefix($this->channel(), $this->storeId),
            BulkField::descriptionSuffix($this->channel(), $this->storeId),
        ];
    }

    public function itemPrice(Model $listing, float $catalogPrice, bool $hasVariations): float
    {
        return $listing->priceFor(VentaCartListing::startFor($listing, $catalogPrice, $hasVariations));
    }
}

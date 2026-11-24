<?php

namespace Extensions\OpenCart\Services\OpenCart;

use App\Channels\Listings\Bulk\BulkField;
use App\Channels\Listings\Bulk\ChannelListingFields;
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

    public function fields(): array
    {
        return [
            BulkField::markup(),
            BulkField::watermark($this->channel(), $this->storeId),
            BulkField::descriptionPrefix($this->channel(), $this->storeId),
            BulkField::descriptionSuffix($this->channel(), $this->storeId),
        ];
    }
}

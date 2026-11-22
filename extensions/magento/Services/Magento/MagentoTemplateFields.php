<?php

namespace Extensions\Magento\Services\Magento;

use App\Channels\Listings\Templates\ChannelTemplateFields;
use App\Channels\Listings\Templates\TemplateField;
use Extensions\Magento\Models\MagentoCategory;
use Extensions\Magento\Models\MagentoListing;

final class MagentoTemplateFields extends ChannelTemplateFields
{
    protected function listingModel(): string
    {
        return MagentoListing::class;
    }

    protected function columns(): array
    {
        return ['category' => 'magento_category_id'];
    }

    public function fields(): array
    {
        return [
            $this->category('magento_category_id', fn ($v) => MagentoCategory::query()->where('store_id', $this->storeId)->where('magento_category_id', (int) $v)->value('name')),
            TemplateField::priceRule(),
            TemplateField::watermark(),
        ];
    }
}

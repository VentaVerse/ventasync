<?php

namespace Extensions\Shopee\Services\Shopee;

use App\Channels\Listings\SheetReads;
use Extensions\Shopee\Models\ShopeeCategoryTemplate;
use Extensions\Shopee\Models\ShopeeListing;

class ShopeeSheetReads
{
    public function readMissing(array $auth, ShopeeClient $client, int $limit = SheetReads::PER_RUN): array
    {
        $wanted = ShopeeListing::query()->whereNotNull('shopee_category_id')->distinct()->pluck('shopee_category_id')
            ->merge(\Extensions\Shopee\Models\ShopeeListingTemplate::query()->whereNotNull('shopee_category_id')->distinct()->pluck('shopee_category_id'))
            ->map(fn ($v) => (int) $v)
            ->filter(fn ($v) => $v > 0)
            ->unique()->values()->all();
        $cached = $wanted ? ShopeeCategoryTemplate::query()->whereIn('category_id', $wanted)->pluck('category_id')->all() : [];
        $templates = app(ShopeeCategoryTemplates::class);

        return SheetReads::run($wanted, $cached, function (string $id) use ($templates, $client, $auth) {
            $templates->ensureTemplate((int) $id, $client, $auth);

            return ShopeeCategoryTemplate::query()->where('category_id', (int) $id)->exists();
        }, $limit);
    }
}

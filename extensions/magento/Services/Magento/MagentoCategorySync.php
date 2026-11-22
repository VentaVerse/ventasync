<?php

namespace Extensions\Magento\Services\Magento;

use Extensions\Magento\Models\MagentoCategory;
use Extensions\Magento\Models\MagentoStore;

final class MagentoCategorySync
{
    public function run(MagentoStore $store): array
    {
        $client = MagentoClient::forStore($store);
        $root = $client->rootCategoryId();
        if ($root === null) {
            return ['fetched' => 0, 'message' => 'Categories could not be read: the store view "' . ($store->store_code ?: 'default') . '" or its root category was not found.'];
        }
        $fetched = 0;
        $page = 1;
        do {
            $r = $client->listCategories($page);
            if (! $r['ok'] || ! is_array($r['body'])) {
                return ['fetched' => $fetched, 'message' => 'Categories could not be read: ' . \App\Support\ChannelAnswer::errorText('Magento', $r)];
            }
            $items = (array) ($r['body']['items'] ?? []);
            foreach ($items as $row) {
                $id = (int) ($row['id'] ?? 0);
                $path = explode('/', (string) ($row['path'] ?? ''));
                if ($id <= 0 || $id === $root || ! in_array((string) $root, $path, true)) {
                    continue;
                }
                $parent = (int) ($row['parent_id'] ?? 0);
                MagentoCategory::query()->updateOrCreate(
                    ['store_id' => $store->id, 'magento_category_id' => $id],
                    [
                        'parent_id' => $parent === $root ? 0 : $parent,
                        'name' => html_entity_decode((string) ($row['name'] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                        'slug' => self::urlKey($row),
                        'count' => 0,
                        'synced_at' => now(),
                    ]
                );
                $fetched++;
            }
            $pages = $client->totalPages($r, 300);
            $page++;
        } while ($page <= $pages && $items !== []);
        $store->forceFill(['last_category_sync_at' => now()])->save();

        return [
            'fetched' => $fetched,
            'message' => $fetched > 0
                ? number_format($fetched) . ' ' . \Illuminate\Support\Str::plural('category', $fetched) . ' on file.'
                : 'No categories yet on ' . $store->host() . '. Create them in Magento first.',
        ];
    }

    private static function urlKey(array $row): string
    {
        foreach ((array) ($row['custom_attributes'] ?? []) as $a) {
            if (($a['attribute_code'] ?? null) === 'url_key') {
                return mb_substr((string) $a['value'], 0, 255);
            }
        }

        return '';
    }
}

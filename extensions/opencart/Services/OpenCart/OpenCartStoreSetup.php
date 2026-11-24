<?php

namespace Extensions\OpenCart\Services\OpenCart;

use Extensions\OpenCart\Models\OpenCartCategory;
use Extensions\OpenCart\Models\OpenCartListing;
use Extensions\OpenCart\Models\OpenCartStore;
use Illuminate\Support\Facades\DB;

class OpenCartStoreSetup
{
    public function categories(OpenCartStore $store): array
    {
        $result = (new OpenCartClient($store))->getCategories(true);
        $body = is_array($result['body'] ?? null) ? $result['body'] : [];
        if (! ($result['ok'] ?? false) || ! is_array($body['data'] ?? null)) {
            $why = $body['error'] ?? $body['message'] ?? null;

            return ['ok' => false, 'count' => 0, 'message' => 'The store did not answer with its categories: ' . (is_string($why) && $why !== '' ? $why : 'no answer')];
        }

        $rows = [];
        foreach ($body['data'] as $c) {
            $id = is_array($c) ? (int) ($c['category_id'] ?? 0) : 0;
            if ($id <= 0 || (array_key_exists('status', $c) && ! (int) $c['status'])) {
                continue;
            }
            $rows[$id] = [
                'id' => $id,
                'parent' => (int) ($c['parent_id'] ?? 0),
                'name' => mb_substr(trim(html_entity_decode((string) ($c['name'] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8')), 0, 255),
            ];
        }

        DB::transaction(function () use ($store, $rows) {
            OpenCartCategory::where('store_id', $store->id)->delete();
            foreach ($rows as $row) {
                OpenCartCategory::create([
                    'store_id' => $store->id,
                    'opencart_category_id' => $row['id'],
                    'name' => $row['name'] !== '' ? $row['name'] : 'Category ' . $row['id'],
                    'parent_id' => isset($rows[$row['parent']]) && $row['parent'] !== $row['id'] ? $row['parent'] : 0,
                    'enabled' => true,
                ]);
            }
            OpenCartListing::query()->where('store_id', $store->id)->whereNotNull('opencart_category_id')
                ->whereNotIn('opencart_category_id', array_keys($rows) ?: [0])
                ->update(['opencart_category_id' => null]);
            $store->forceFill(['last_category_sync_at' => now()])->save();
        });
        $n = count($rows);

        return ['ok' => true, 'count' => $n, 'message' => number_format($n) . ' ' . ($n === 1 ? 'category' : 'categories') . ' fetched.'];
    }
}

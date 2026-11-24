<?php

namespace Extensions\OpenCart\Commands;

use Extensions\OpenCart\Models\OpenCartStore;
use Extensions\OpenCart\Services\OpenCart\OpenCartClient;
use Extensions\OpenCart\Services\OpenCart\OpenCartProductPush;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class OpenCartPush extends Command
{
    protected $signature = 'opencart:push
        {--store= : Store ID (ch_opencart_stores.id). Omit to push to all enabled stores}
        {--product-ids= : Comma-separated product IDs to push}
        {--since= : Push products modified since this datetime (Y-m-d H:i:s)}
        {--all : Push all products}';

    protected $description = 'Push product updates from Laravel to OpenCart stores';

    public function handle(): int
    {
        $storeId = $this->option('store');

        if ($storeId) {
            $settings = OpenCartStore::where('id', (int) $storeId)
                ->where('enabled', true)
                ->get();

            if ($settings->isEmpty()) {
                $this->error("Store #{$storeId} not found or disabled.");
                return 1;
            }
        } else {
            $settings = OpenCartStore::where('enabled', true)->get();

            if ($settings->isEmpty()) {
                $this->error('No enabled OpenCart stores configured.');
                return 1;
            }
        }

        $ids = $this->resolveProductIds();
        if ($ids === null) return 1;

        if ($ids === []) {
            $this->warn('No products to push.');
            return 0;
        }

        foreach ($settings as $store) {
            $this->newLine();
            $this->info("=== Pushing to: {$store->store_name} (#{$store->id}) ===");
            $client = new OpenCartClient($store);

            $ping = $client->ping();
            if (!$ping['ok']) {
                $this->error('Cannot connect: ' . json_encode($ping['body']));
                continue;
            }

            $storeIds = is_array($ids) ? $ids : \Extensions\OpenCart\Models\OpenCartListing::query()
                ->where('store_id', $store->id)->whereIn('product_id', $ids)->orderBy('product_id')
                ->pluck('product_id')->map(fn ($v) => (int) $v)->all();
            if ($storeIds === []) {
                $this->warn('  No listings on this store to push.');
                continue;
            }

            $sync = new OpenCartProductPush($client, $store);
            $this->info('Products: ' . count($storeIds));
            $result = $sync->push($storeIds);

            $this->info("  Updated: {$result['updated']}, Created: {$result['created']}, Failed: {$result['failed']}");

            if (!empty($result['errors'])) {
                $shown = array_slice($result['errors'], 0, 5);
                foreach ($shown as $err) {
                    $this->error("  [#{$err['product_id']}] {$err['error']}");
                }
                if (count($result['errors']) > 5) {
                    $this->warn("  ... and " . (count($result['errors']) - 5) . " more errors");
                }
            }
        }

        $this->newLine();
        $this->info('Done.');

        return 0;
    }

    private function resolveProductIds(): array|\Illuminate\Database\Query\Builder|null
    {
        if ($this->option('product-ids')) {
            $requestedIds = array_map('intval', explode(',', $this->option('product-ids')));

            return DB::table('products')
                ->whereIn('product_id', $requestedIds)
                ->where('status', 1)
                ->pluck('product_id')
                ->map(fn ($v) => (int) $v)
                ->all();
        }

        if ($this->option('since')) {
            return DB::table('products')
                ->where('date_modified', '>=', $this->option('since'))
                ->where('status', 1)
                ->select('product_id');
        }

        if ($this->option('all')) {
            return DB::table('products')->where('status', 1)->select('product_id');
        }

        $this->error('Specify --product-ids, --since, or --all.');
        return null;
    }
}

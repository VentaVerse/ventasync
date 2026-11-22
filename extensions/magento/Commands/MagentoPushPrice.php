<?php

namespace Extensions\Magento\Commands;

use Extensions\Magento\Models\MagentoListingLink;
use Extensions\Magento\Models\MagentoStore;
use Extensions\Magento\Services\Magento\MagentoStockPricePush;
use Illuminate\Console\Command;

class MagentoPushPrice extends Command implements \App\Channels\Contracts\SteppableAutomation
{
    protected $signature = 'magento:push-price {--store= : Store ID (ch_magento_stores.id). Omit to push for all enabled stores}';

    protected $description = 'Push catalog prices, through each listing\'s price rule, to every product linked to a Magento store';

    public function handle(): int
    {
        $stores = MagentoStore::query()->where('enabled', true);
        if ($this->option('store')) {
            $stores->where('id', (int) $this->option('store'));
        }
        $stores = $stores->get();
        if ($stores->isEmpty()) {
            $this->error('No enabled Magento stores found.');

            return self::FAILURE;
        }
        foreach ($stores as $store) {
            $this->info("Pushing prices for: {$store->store_name} (#{$store->id})");
            if (! $store->isConnected()) {
                $this->warn('  No keys saved; skipped.');
                continue;
            }
            $ids = MagentoListingLink::query()->where('store_id', $store->id)->whereNull('product_variation_value_id')->whereNotNull('magento_product_id')->pluck('product_id')->map(fn ($v) => (int) $v)->unique()->values()->all();
            if ($ids === []) {
                $this->info('  No linked products. Skipping.');
                continue;
            }
            $r = MagentoStockPricePush::for($store)->push($ids, false, true);
            $this->info("  Done. OK: {$r['ok']}, Failed: {$r['failed']}, Skipped: {$r['skipped']}");
        }

        return self::SUCCESS;
    }

    public function automationUnits(\App\Models\ScheduledJob $job): array
    {
        return ['label' => 'products', 'units' => \Extensions\Magento\Services\Magento\MagentoPushSteps::units($job)];
    }

    public function automationStep(\App\Models\ScheduledJob $job, array $units): array
    {
        return \Extensions\Magento\Services\Magento\MagentoPushSteps::step('price', $units);
    }
}

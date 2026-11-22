<?php

namespace Extensions\Magento\Commands;

use Extensions\Magento\Models\MagentoStore;
use Extensions\Magento\Services\Magento\MagentoListingMirror;
use Illuminate\Console\Command;

class MagentoRefreshListingStatus extends Command
{
    protected $signature = 'magento:refresh-listing-status {--store= : One store id; every enabled store when omitted}';

    protected $description = 'Refresh the mirrored status (published, draft, missing) of every product linked to a Magento store';

    public function handle(): int
    {
        $stores = MagentoStore::query()->where('enabled', true);
        if ($this->option('store')) {
            $stores->where('id', (int) $this->option('store'));
        }
        $failed = 0;
        foreach ($stores->get() as $store) {
            if (! $store->isConnected()) {
                $this->warn($store->store_name . ': no keys saved; skipped.');
                continue;
            }
            $result = MagentoListingMirror::for($store)->refresh();
            if ($result['error'] !== null) {
                $this->error($store->store_name . ': ' . $result['error']);
                $failed++;
                continue;
            }

            $checked = app(\Extensions\Magento\Services\Magento\MagentoLinkCheck::class)->runNext($store);

            $this->info(sprintf('%s: refreshed %d listing(s): %s.%s', $store->store_name, $result['links'],
                implode(', ', array_map(fn ($k, $v) => "{$v} {$k}", array_keys($result['counts']), $result['counts'])) ?: 'nothing linked',
                $checked ? ' ' . $checked['summary'] : ''));
        }

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}

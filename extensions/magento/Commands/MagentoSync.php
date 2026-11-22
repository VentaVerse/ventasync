<?php

namespace Extensions\Magento\Commands;

use Extensions\Magento\Models\MagentoStore;
use Extensions\Magento\Services\Magento\MagentoOrderSync;
use Illuminate\Console\Command;

class MagentoSync extends Command implements \App\Channels\Contracts\SteppableAutomation
{
    protected $signature = 'magento:sync
        {entity : Entity to sync (orders)}
        {--store= : Store ID (ch_magento_stores.id). Omit to sync all enabled stores}
        {--full : Full sync (ignore the last sync timestamp)}
        {--max-pages=0 : Stop after N pages (0 = unlimited)}
        {--no-stock : Skip stock adjustments (use for an initial import)}';

    protected $description = 'Sync orders from Magento stores into VentaSync';

    public function handle(): int
    {
        if ($this->argument('entity') !== 'orders') {
            $this->error("Invalid entity '{$this->argument('entity')}'. Allowed: orders");

            return self::FAILURE;
        }
        $storeId = $this->option('store');
        $stores = $storeId
            ? MagentoStore::query()->where('id', (int) $storeId)->where('enabled', true)->get()
            : MagentoStore::query()->where('enabled', true)->get();
        if ($stores->isEmpty()) {
            $this->error($storeId ? "Store #{$storeId} not found or disabled." : 'No enabled Magento stores configured.');

            return self::FAILURE;
        }

        foreach ($stores as $store) {
            $this->info("=== Store: {$store->store_name} (#{$store->id}) ===");
            if (! $store->isConnected()) {
                $this->warn('  No keys saved; skipped.');
                continue;
            }
            $sync = MagentoOrderSync::for($store);
            if ($this->option('no-stock')) {
                $sync->setSkipStockAdjust(true);
            }
            $log = $sync->pull(full: (bool) $this->option('full'), maxPages: (int) $this->option('max-pages'), onProgress: function ($n) {
                $this->output->write("\r  Orders processed: {$n}");
            });
            $this->newLine();
            if ($log->status === 'failed') {
                $this->error('  Order sync failed: ' . ($log->error_message ?? 'Unknown'));
                continue;
            }
            $parts = [];
            if ($log->records_created > 0) {
                $parts[] = "{$log->records_created} created";
            }
            if ($log->records_updated > 0) {
                $parts[] = "{$log->records_updated} updated";
            }
            if ($log->records_failed > 0) {
                $parts[] = "{$log->records_failed} failed";
            }
            $this->info('  Orders: ' . ($parts ? implode(', ', $parts) : '0 records'));
        }
        $this->info('Done.');

        return self::SUCCESS;
    }

    public function automationUnits(\App\Models\ScheduledJob $job): array
    {
        $stores = MagentoStore::query()->where('enabled', true);
        if ($job->getOption('store')) {
            $stores->where('id', (int) $job->getOption('store'));
        }
        $units = [];
        foreach ($stores->orderBy('id')->get() as $store) {
            if (! $store->isConnected()) {
                continue;
            }
            $units[] = $store->id . ':orders';
        }

        return ['label' => 'stores', 'units' => $units];
    }

    public function automationChunk(): int
    {
        return 1;
    }

    public function automationStep(\App\Models\ScheduledJob $job, array $units): array
    {
        $ok = 0;
        $failed = 0;
        $notes = [];
        foreach ($units as $unit) {
            [$sid] = array_pad(explode(':', (string) $unit, 2), 2, '');
            $store = MagentoStore::query()->where('enabled', true)->find((int) $sid);
            if (! $store || ! $store->isConnected()) {
                $failed++;
                continue;
            }
            $log = MagentoOrderSync::for($store)->pull();
            if ($log->status === 'failed') {
                $failed++;
                $notes[] = ($store->store_name ?: '#' . $store->id) . ': ' . (string) ($log->error_message ?: 'Magento did not answer');
            } else {
                $ok++;
            }
        }

        return ['ok' => $ok, 'failed' => $failed, 'note' => implode('; ', array_slice($notes, 0, 2))];
    }
}

<?php

namespace Extensions\Magento\Services\Magento;

use App\Models\ScheduledJob;
use Extensions\Magento\Models\MagentoListingLink;
use Extensions\Magento\Models\MagentoStore;

final class MagentoPushSteps
{
    public static function units(ScheduledJob $job): array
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
            $pids = MagentoListingLink::query()->where('store_id', $store->id)->whereNull('product_variation_value_id')->whereNotNull('magento_product_id')
                ->orderBy('product_id')->pluck('product_id')->map(fn ($v) => (int) $v)->unique()->values()->all();
            foreach ($pids as $pid) {
                $units[] = $store->id . ':' . $pid;
            }
        }

        return $units;
    }

    public static function step(string $kind, array $units): array
    {
        $byStore = [];
        foreach ($units as $u) {
            [$sid, $pid] = array_pad(explode(':', (string) $u, 2), 2, 0);
            $byStore[(int) $sid][] = (int) $pid;
        }
        $ok = 0;
        $failed = 0;
        $notes = [];
        foreach ($byStore as $storeId => $pids) {
            $store = MagentoStore::query()->find($storeId);
            if (! $store || ! $store->isConnected()) {
                $failed += count($pids);
                continue;
            }
            $r = MagentoStockPricePush::for($store)->push($pids, $kind === 'stock', $kind === 'price');
            $ok += (int) $r['ok'];
            $failed += (int) $r['failed'] + (int) $r['skipped'];
            foreach (array_slice($r['errors'], 0, 2) as $text) {
                $notes[] = (string) $text;
            }
        }

        return ['ok' => $ok, 'failed' => $failed, 'note' => implode('; ', array_slice(array_unique($notes), 0, 2))];
    }
}

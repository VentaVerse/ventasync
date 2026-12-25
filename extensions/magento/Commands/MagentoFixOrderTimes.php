<?php

namespace Extensions\Magento\Commands;

use Extensions\Magento\Models\MagentoOrder;
use Extensions\Magento\Services\Magento\MagentoOrderSync;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class MagentoFixOrderTimes extends Command
{
    protected $signature = 'magento:fix-order-times';

    protected $description = 'Rewrite the placed and updated times of Magento orders already synced, from the store\'s own UTC times into the app\'s time zone; safe to run again';

    public function handle(): int
    {
        $fixed = 0;
        MagentoOrder::query()->orderBy('id')->chunkById(200, function ($orders) use (&$fixed) {
            foreach ($orders as $order) {
                $raw = is_array($order->raw) ? $order->raw : [];
                $created = MagentoOrderSync::when($raw['created_at'] ?? null);
                $updated = MagentoOrderSync::when($raw['updated_at'] ?? null);
                $oldCreated = $order->getRawOriginal('order_created_at');
                $oldUpdated = $order->getRawOriginal('order_updated_at');
                if ($created === $oldCreated && $updated === $oldUpdated) {
                    continue;
                }

                DB::transaction(function () use ($order, $created, $updated, $oldCreated, $oldUpdated) {
                    DB::table($order->getTable())->where('id', $order->id)->update(['order_created_at' => $created, 'order_updated_at' => $updated]);
                    $core = DB::table('orders')->where('channel', 'magento:' . $order->store_id)->where('channel_order_id', (string) $order->magento_order_id);
                    if ($oldCreated !== null && $created !== null) {
                        (clone $core)->where('date_added', $oldCreated)->update(['date_added' => $created]);
                    }
                    if ($oldUpdated !== null && $updated !== null) {
                        (clone $core)->where('date_modified', $oldUpdated)->update(['date_modified' => $updated]);
                    }
                });
                $fixed++;
            }
        });

        $this->info($fixed . ' Magento ' . ($fixed === 1 ? 'order' : 'orders') . ' corrected.');

        return self::SUCCESS;
    }
}

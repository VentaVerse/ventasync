<?php

namespace Extensions\Magento\Services\Magento;

use Extensions\Magento\Models\MagentoStore;

class MagentoLinkCheck
{
    public function runNext(MagentoStore $store): ?array
    {
        $linked = \Extensions\Magento\Models\MagentoListingLink::query()->where('store_id', $store->id)
            ->whereNull('product_variation_value_id')->orderBy('product_id')->pluck('product_id')->map(fn ($v) => (int) $v)->unique()->values()->all();
        $linked = \App\Channels\Support\LinkCheckCursor::rotate('magento:' . (int) $store->id, $linked);

        return $linked !== [] ? $this->run($store, $linked) : null;
    }

    public function run(MagentoStore $store, array $ids): array
    {
        $storeName = $store->store_name ?: 'Unnamed store';
        $push = MagentoProductPush::for($store);
        $states = MagentoListingStates::for((int) $store->id);
        $limit = 200;
        $skippedForSize = max(0, count($ids) - $limit);
        $ids = array_slice(array_values(array_unique(array_map('intval', $ids))), 0, $limit);
        $verdicts = [];
        $clashes = [];
        foreach ($ids as $pid) {
            $verdict = $push->reconcileLink($pid);
            $state = $verdict['state'];
            $verdicts[$state] = ($verdicts[$state] ?? 0) + 1;
            if ($state === 'unreachable') {
                continue;
            }
            if ($state === 'blocked') {
                $clashes[] = "#{$pid}: {$verdict['message']}";
                $states->recordOutcome($pid, (string) $verdict['message']);
                continue;
            }
            if ($state === 'lost') {
                $states->recordOutcome($pid, 'Not found on ' . $storeName . '.');
            }
        }
        $checked = count($ids) - ($verdicts['unreachable'] ?? 0);
        $parts = [];
        if (! empty($verdicts['confirmed'])) {
            $parts[] = $verdicts['confirmed'] . ' still on ' . $storeName;
        }
        if (! empty($verdicts['adopted'])) {
            $parts[] = $verdicts['adopted'] . ' found and linked';
        }
        if (! empty($verdicts['repointed'])) {
            $parts[] = $verdicts['repointed'] . ' pointed at the wrong product and corrected';
        }
        if (! empty($verdicts['lost'])) {
            $parts[] = $verdicts['lost'] . ' no longer on ' . $storeName . ', now marked not pushed';
        }
        if (! empty($verdicts['new'])) {
            $parts[] = $verdicts['new'] . ' not pushed yet';
        }
        if ($clashes) {
            $parts[] = count($clashes) . ' blocked by another product holding the same Magento id';
        }
        if (! empty($verdicts['unreachable'])) {
            $parts[] = $verdicts['unreachable'] . ' could not be checked because ' . $storeName . ' did not answer';
        }
        $msg = "Checked {$checked} against {$storeName}. " . ($parts ? implode('. ', $parts) . '.' : 'Nothing to report.');
        if ($skippedForSize > 0) {
            $msg .= " {$skippedForSize} further " . ($skippedForSize === 1 ? 'product was' : 'products were') . ' not checked this time. Run it again to continue.';
        }
        if ($clashes) {
            $msg .= ' ' . implode('; ', array_slice($clashes, 0, 2)) . (count($clashes) > 2 ? ' (and ' . (count($clashes) - 2) . ' more)' : '');
        }
        $problems = count($clashes) + ($verdicts['unreachable'] ?? 0);

        return ['tone' => $problems === 0 ? 'status' : ($checked > 0 ? 'warning' : 'error'), 'summary' => $msg];
    }
}

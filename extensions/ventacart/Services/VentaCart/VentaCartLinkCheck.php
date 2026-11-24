<?php

namespace Extensions\VentaCart\Services\VentaCart;

use Extensions\VentaCart\Models\VentaCartStore;

class VentaCartLinkCheck
{
    public function runNext(VentaCartStore $store): ?array
    {
        $linked = \Extensions\VentaCart\Models\VentaCartListingLink::query()->where('store_id', $store->id)
            ->orderBy('product_id')->pluck('product_id')->map(fn ($v) => (int) $v)->unique()->values()->all();
        $linked = \App\Channels\Support\LinkCheckCursor::rotate('ventacart:' . (int) $store->id, $linked);

        return $linked !== [] ? $this->run($store, $linked) : null;
    }

    public function run(VentaCartStore $store, array $ids): array
    {
        $storeId = (int) $store->id;
        $storeName = $store->store_name ?: 'Unnamed store';
        $push = VentaCartProductPush::for($store);

        $verdicts = [];
        $clashes = [];

        $limit = 200;
        $skippedForSize = max(0, count($ids) - $limit);
        $ids = array_slice($ids, 0, $limit);

        $storeName = $store->store_name ?: 'Unnamed store';
        $client = new VentaCartClient($store);

        $verdicts = [];
        $clashes = [];
        $states = VentaCartListingStates::for($storeId);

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
                $states->recordOutcome($pid, 'No longer on ' . $storeName . ', so its link was removed.');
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
            $parts[] = count($clashes) . ' blocked by another product holding the same VentaCart id';
        }
        if (! empty($verdicts['unreachable'])) {
            $parts[] = $verdicts['unreachable'] . ' could not be checked because ' . $storeName . ' did not answer';
        }

        $msg = "Checked {$checked} against {$storeName}. " . ($parts ? implode('. ', $parts) . '.' : 'Nothing to report.');

        if ($skippedForSize > 0) {
            $msg .= " {$skippedForSize} further " . ($skippedForSize === 1 ? 'product was' : 'products were')
                . ' not checked this time. Run it again to continue.';
        }

        if ($clashes) {
            $msg .= ' ' . implode('; ', array_slice($clashes, 0, 2));
            if (count($clashes) > 2) {
                $msg .= ' (and ' . (count($clashes) - 2) . ' more)';
            }
        }

        $problems = count($clashes) + ($verdicts['unreachable'] ?? 0);
        $tone = $problems === 0 ? 'status' : ($checked > 0 ? 'warning' : 'error');

        return ['tone' => $tone, 'summary' => $msg];
    }
}

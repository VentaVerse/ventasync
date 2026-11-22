<?php

namespace Extensions\Magento\Services\Magento;

use Extensions\Magento\Models\MagentoListing;
use Extensions\Magento\Models\MagentoListingLink;
use Extensions\Magento\Models\MagentoStore;
use Illuminate\Support\Collection;

class MagentoListingMirror
{
    public const TABS = [
        'all' => ['All', null],
        'publish' => ['Published', MagentoListing::STATUS_PUBLISH],
        'draft' => ['Draft', MagentoListing::STATUS_DRAFT],
        'pending' => ['Pending review', MagentoListing::STATUS_PENDING],
        'private' => ['Private', MagentoListing::STATUS_PRIVATE],
        'missing' => ['Not on the store', MagentoListing::STATUS_MISSING],
    ];

    public const STATUS_MAP = [
        MagentoListing::STATUS_PUBLISH => ['Published', 'success'],
        MagentoListing::STATUS_DRAFT => ['Draft', 'warning'],
        MagentoListing::STATUS_PENDING => ['Pending review', 'info'],
        MagentoListing::STATUS_PRIVATE => ['Private', 'neutral'],
        MagentoListing::STATUS_MISSING => ['Not on the store', 'danger'],
    ];

    public function __construct(private readonly MagentoStore $store, private readonly MagentoClient $client) {}

    public static function for(MagentoStore $store): self
    {
        return new self($store, MagentoClient::forStore($store));
    }

    public function refresh(): array
    {
        $byId = [];
        $bySku = [];
        $page = 1;
        do {
            $r = $this->client->get('wc/v3/products', ['per_page' => 100, 'page' => $page, 'status' => 'any', '_fields' => 'id,sku,status,price,stock_quantity,type']);
            if (! $r['ok'] || ! is_array($r['body'])) {
                return ['error' => (int) $r['status'] === 0
                    ? 'The store could not be reached, so the statuses were not refreshed.'
                    : MagentoProductPush::failureText($r), 'counts' => [], 'links' => 0];
            }
            foreach ($r['body'] as $item) {
                if (! is_array($item) || empty($item['id'])) {
                    continue;
                }
                $facts = ['status' => (string) ($item['status'] ?? 'publish')];
                $byId[(int) $item['id']] = $facts;
                if (! empty($item['sku'])) {
                    $bySku[mb_strtolower(trim((string) $item['sku']))] = $facts;
                }
            }
            $pages = $this->client->totalPages($r);
            $page++;
        } while ($page <= $pages && count($r['body']) > 0);

        $now = now();
        $counts = [];
        $states = MagentoListingStates::for((int) $this->store->id);
        $links = MagentoListingLink::query()->where('store_id', $this->store->id)->whereNull('product_variation_value_id')->get();
        foreach ($links as $link) {
            $facts = $byId[(int) $link->magento_product_id] ?? $bySku[mb_strtolower(trim((string) $link->sku))] ?? null;
            $status = $facts['status'] ?? MagentoListing::STATUS_MISSING;
            MagentoListing::query()->updateOrCreate(
                ['store_id' => $this->store->id, 'product_id' => (int) $link->product_id],
                ['live_status' => $status, 'live_checked_at' => $now]
            );
            if ($facts === null) {
                $states->recordOutcome((int) $link->product_id, 'Not found on ' . ($this->store->store_name ?: 'the store') . '.');
            }
            $counts[$status] = ($counts[$status] ?? 0) + 1;
        }

        return ['error' => null, 'counts' => $counts, 'links' => $links->count()];
    }

    public function fillBlanks(Collection $links, int $limit = 10, ?string &$error = null): int
    {
        $store = (int) $this->store->id;
        $checked = MagentoListing::query()->where('store_id', $store)
            ->whereIn('product_id', $links->keys()->all() ?: [0])->whereNotNull('live_status')
            ->pluck('product_id')->map(fn ($v) => (int) $v)->all();
        $push = new MagentoProductPush($this->store, $this->client);
        $filled = 0;
        foreach ($links as $productId => $link) {
            if (in_array((int) $productId, $checked, true)) {
                continue;
            }
            if ($filled >= $limit) {
                break;
            }
            $live = $push->read((int) $productId);
            if ($live['state'] === 'unreachable') {
                $error = (string) ($live['message'] ?? '');
                break;
            }
            MagentoListing::query()->firstOrNew(['store_id' => $store, 'product_id' => (int) $productId])
                ->mirror($live['status']);
            if ($live['state'] === 'found' && $live['variations_read']) {
                $push->rememberHeld((int) $productId, array_column($live['variations'], 'sku'));
            }
            $filled++;
        }

        return $filled;
    }

    public function counts(): array
    {
        $store = (int) $this->store->id;
        $linked = MagentoListingLink::query()->where('store_id', $store)->whereNull('product_variation_value_id')->pluck('product_id')->map(fn ($v) => (int) $v)->all();
        $byStatus = MagentoListing::query()->where('store_id', $store)->whereIn('product_id', $linked ?: [0])
            ->whereNotNull('live_status')->selectRaw('live_status, COUNT(*) as n')->groupBy('live_status')->pluck('n', 'live_status');
        $out = [];
        foreach (self::TABS as $key => [$label, $status]) {
            if ($status !== null) {
                $out[$key] = (int) ($byStatus[$status] ?? 0);
            }
        }

        return $out;
    }

    public function checkedAt(): ?\Illuminate\Support\Carbon
    {
        $max = MagentoListing::query()->where('store_id', $this->store->id)->max('live_checked_at');

        return $max ? \Illuminate\Support\Carbon::parse($max) : null;
    }
}

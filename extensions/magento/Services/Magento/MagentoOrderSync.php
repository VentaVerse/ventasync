<?php

namespace Extensions\Magento\Services\Magento;

use App\Models\Catalog\Order;
use App\Services\ActivityLogger;
use App\Events\OrderStatusChanged;
use App\Services\OrderCurrencyService;
use App\Services\OrderStockService;
use Extensions\Magento\Models\MagentoOrder;
use Extensions\Magento\Models\MagentoOrderProduct;
use Extensions\Magento\Models\MagentoOrderStatusMap;
use Extensions\Magento\Models\MagentoStore;
use Extensions\Magento\Models\MagentoSyncLog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class MagentoOrderSync
{
    private bool $skipStockAdjust = false;

    public function __construct(private readonly MagentoClient $client, private readonly MagentoStore $store) {}

    public static function for(MagentoStore $store): self
    {
        return new self(MagentoClient::forStore($store), $store);
    }

    public function setSkipStockAdjust(bool $skip = true): self
    {
        $this->skipStockAdjust = $skip;

        return $this;
    }

    public ?int $lastTotalPages = null;

    public function pull(?string $since = null, ?callable $onProgress = null, bool $full = false, int $maxPages = 0, int $startPage = 1): MagentoSyncLog
    {
        $log = MagentoSyncLog::create([
            'store_id' => $this->store->id,
            'entity_type' => 'order',
            'direction' => 'pull',
            'status' => 'started',
            'started_at' => now(),
        ]);

        try {
            $sinceDate = $full ? null : ($since ?? $this->resolveSinceDate());
            $page = max(1, $startPage);
            $created = 0;
            $updated = 0;
            $failed = 0;
            $errors = [];
            $statusMap = $this->buildStatusMap();

            do {
                $query = ['per_page' => 100, 'page' => $page, 'orderby' => 'modified', 'order' => 'asc', 'status' => 'any'];
                if ($sinceDate) {
                    $query['modified_after'] = $sinceDate;
                    $query['dates_are_gmt'] = 'true';
                }
                $result = $this->client->get('wc/v3/orders', $query);
                if (! $result['ok'] || ! is_array($result['body'])) {
                    throw new \RuntimeException(\App\Support\ChannelAnswer::errorText('Magento', $result));
                }
                foreach ($result['body'] as $raw) {
                    try {
                        $this->upsertOrder($raw, $statusMap) ? $created++ : $updated++;
                    } catch (\Throwable $e) {
                        $failed++;
                        if (count($errors) < 50) {
                            $errors[] = ['order_id' => $raw['id'] ?? '?', 'error' => $e->getMessage()];
                        }
                    }
                }
                if ($onProgress) {
                    $onProgress($created + $updated + $failed);
                }
                $pages = $this->client->totalPages($result);
                $this->lastTotalPages = $pages;
                $page++;
                $hasMore = $page <= $pages && count($result['body']) > 0;
                if ($maxPages > 0 && ($page - max(1, $startPage)) >= $maxPages) {
                    $hasMore = false;
                }
            } while ($hasMore);

            $this->store->forceFill(['last_order_sync_at' => now()])->save();
            $log->update([
                'status' => 'completed',
                'records_processed' => $created + $updated + $failed,
                'records_created' => $created,
                'records_updated' => $updated,
                'records_failed' => $failed,
                'details' => $errors ?: null,
                'completed_at' => now(),
            ]);
        } catch (\Throwable $e) {
            $log->update(['status' => 'failed', 'error_message' => $e->getMessage(), 'completed_at' => now()]);
            Log::error('Magento order sync failed', ['store' => $this->store->store_name, 'error' => $e->getMessage()]);
        }

        return $log;
    }

    public function pullOne(int $magentoOrderId): ?MagentoOrder
    {
        $res = $this->client->get('wc/v3/orders/' . $magentoOrderId);
        $raw = $res['body'] ?? [];
        if (! ($res['ok'] ?? false) || ! is_array($raw) || (int) ($raw['id'] ?? 0) !== $magentoOrderId) {
            return null;
        }
        $this->upsertOrder($raw, $this->buildStatusMap());

        return MagentoOrder::query()->where('store_id', $this->store->id)->where('magento_order_id', $magentoOrderId)->first();
    }

    private function resolveSinceDate(): ?string
    {
        if ($this->store->sync_last_days && $this->store->sync_last_days > 0) {
            return now()->utc()->subDays($this->store->sync_last_days)->startOfDay()->format('Y-m-d\TH:i:s');
        }
        if ($this->store->sync_orders_from) {
            return $this->store->sync_orders_from->copy()->utc()->startOfDay()->format('Y-m-d\TH:i:s');
        }

        return null;
    }

    private function buildStatusMap(): array
    {
        $byStatus = [];
        foreach (MagentoOrderStatusMap::query()->where('store_id', $this->store->id)->get() as $row) {
            $byStatus[strtolower((string) $row->magento_status)] = (int) $row->order_status_id;
        }
        $byName = [];
        $rows = DB::table('order_statuses')->where('language_id', (int) config('catalog.default_language_id'))->get(['order_status_id', 'name']);
        foreach ($rows as $row) {
            $byName[strtolower(trim((string) $row->name))] = (int) $row->order_status_id;
        }

        return ['by_status' => $byStatus, 'by_name' => $byName];
    }

    private const NAME_ALIASES = [
        'pending' => ['pending', 'pending payment'],
        'on-hold' => ['on hold', 'on-hold', 'pending'],
        'processing' => ['processing'],
        'completed' => ['complete', 'completed'],
        'cancelled' => ['cancelled', 'canceled'],
        'refunded' => ['refunded'],
        'failed' => ['failed'],
    ];

    private function resolveOrderStatus(array $statusMap, string $magentoStatus): int
    {
        $magentoStatus = strtolower(trim($magentoStatus));
        if (isset($statusMap['by_status'][$magentoStatus])) {
            return $statusMap['by_status'][$magentoStatus];
        }
        foreach (self::NAME_ALIASES[$magentoStatus] ?? [$magentoStatus] as $name) {
            if (isset($statusMap['by_name'][$name])) {
                return $statusMap['by_name'][$name];
            }
        }

        return $statusMap['by_name']['pending'] ?? 1;
    }

    private function upsertOrder(array $raw, array $statusMap): bool
    {
        $magentoOrderId = (int) ($raw['id'] ?? 0);
        if ($magentoOrderId <= 0) {
            throw new \RuntimeException('Missing order id');
        }
        $status = strtolower(trim((string) ($raw['status'] ?? '')));
        $coreStatusId = $this->resolveOrderStatus($statusMap, $status);
        $billing = is_array($raw['billing'] ?? null) ? $raw['billing'] : [];
        $shipping = is_array($raw['shipping'] ?? null) ? $raw['shipping'] : [];
        $shippingLines = is_array($raw['shipping_lines'] ?? null) ? $raw['shipping_lines'] : [];
        $name = trim(($shipping['first_name'] ?? '') . ' ' . ($shipping['last_name'] ?? ''));
        if ($name === '') {
            $name = trim(($billing['first_name'] ?? '') . ' ' . ($billing['last_name'] ?? ''));
        }

        $order = MagentoOrder::query()->updateOrCreate(
            ['store_id' => $this->store->id, 'magento_order_id' => $magentoOrderId],
            [
                'magento_order_number' => (string) ($raw['number'] ?? $magentoOrderId),
                'status' => $status,
                'currency' => (string) ($raw['currency'] ?? ''),
                'total' => (float) ($raw['total'] ?? 0),
                'shipping_total' => (float) ($raw['shipping_total'] ?? 0),
                'discount_total' => (float) ($raw['discount_total'] ?? 0),
                'total_tax' => (float) ($raw['total_tax'] ?? 0),
                'payment_method' => (string) ($raw['payment_method'] ?? ''),
                'payment_method_title' => (string) ($raw['payment_method_title'] ?? ''),
                'shipping_method' => (string) ($shippingLines[0]['method_title'] ?? ''),
                'customer_name' => $name,
                'customer_email' => (string) ($billing['email'] ?? ''),
                'customer_telephone' => (string) ($billing['phone'] ?? ''),
                'billing_address' => $billing ?: null,
                'shipping_address' => $shipping ?: null,
                'shipping_lines' => $shippingLines ?: null,
                'tracking_number' => self::trackingFrom($raw),
                'customer_note' => (string) ($raw['customer_note'] ?? ''),
                'order_created_at' => self::when($raw['date_created_gmt'] ?? $raw['date_created'] ?? null),
                'order_updated_at' => self::when($raw['date_modified_gmt'] ?? $raw['date_modified'] ?? null),
                'raw' => $raw,
            ]
        );
        $wasCreated = $order->wasRecentlyCreated;

        MagentoOrderProduct::query()->where('magento_order_id', $order->id)->delete();
        foreach ((array) ($raw['line_items'] ?? []) as $item) {
            $qty = (int) ($item['quantity'] ?? 1);
            $total = (float) ($item['total'] ?? 0);
            MagentoOrderProduct::query()->create([
                'magento_order_id' => $order->id,
                'magento_line_id' => (int) ($item['id'] ?? 0),
                'magento_product_id' => (int) ($item['product_id'] ?? 0),
                'magento_variation_id' => (int) ($item['variation_id'] ?? 0),
                'name' => (string) ($item['name'] ?? ''),
                'sku' => (string) ($item['sku'] ?? ''),
                'variation_label' => self::variationLabel($item),
                'quantity' => $qty,
                'price' => $qty > 0 ? round($total / $qty, 2) : (float) ($item['price'] ?? 0),
                'subtotal' => (float) ($item['subtotal'] ?? 0),
                'total' => $total,
                'meta' => is_array($item['meta_data'] ?? null) ? $item['meta_data'] : null,
            ]);
        }

        $this->syncToCatalog($order, $raw, $coreStatusId);

        return $wasCreated;
    }

    private static function when($value): ?string
    {
        if (! $value) {
            return null;
        }
        try {
            return Carbon::parse((string) $value, 'UTC')->format('Y-m-d H:i:s');
        } catch (\Throwable $e) {
            return null;
        }
    }

    public static function trackingFrom(array $raw): string
    {
        foreach ((array) ($raw['meta_data'] ?? []) as $m) {
            $key = strtolower((string) ($m['key'] ?? ''));
            if (in_array($key, ['_tracking_number', 'tracking_number', '_wc_shipment_tracking_number'], true) && is_scalar($m['value'] ?? null)) {
                return mb_substr(trim((string) $m['value']), 0, 190);
            }
            if ($key === '_wc_shipment_tracking_items' && is_array($m['value'] ?? null)) {
                $first = $m['value'][0] ?? null;
                if (is_array($first) && ! empty($first['tracking_number'])) {
                    return mb_substr(trim((string) $first['tracking_number']), 0, 190);
                }
            }
        }

        return '';
    }

    public static function trackingLinkFrom(array $raw): ?string
    {
        foreach ((array) ($raw['meta_data'] ?? []) as $m) {
            $key = strtolower((string) ($m['key'] ?? ''));
            $value = $m['value'] ?? null;
            if (in_array($key, ['_tracking_url', 'tracking_url', '_tracking_link', 'tracking_link'], true)) {
                if ($link = \App\Models\Catalog\Order::cleanTrackingUrl($value)) {
                    return $link;
                }
            }
            if ($key === '_wc_shipment_tracking_items' && is_array($value) && is_array($value[0] ?? null)) {
                $first = $value[0];
                $link = \App\Models\Catalog\Order::cleanTrackingUrl($first['custom_tracking_link'] ?? ($first['tracking_link'] ?? null));
                if ($link) {
                    return $link;
                }
            }
        }

        return null;
    }

    public static function variationLabel(array $item): string
    {
        $parts = [];
        foreach ((array) ($item['meta_data'] ?? []) as $m) {
            $key = (string) ($m['display_key'] ?? $m['key'] ?? '');
            $value = $m['display_value'] ?? $m['value'] ?? '';
            if ($key === '' || str_starts_with($key, '_') || ! is_scalar($value) || trim((string) $value) === '') {
                continue;
            }
            $parts[] = ucfirst(str_replace(['pa_', '_', '-'], ['', ' ', ' '], $key)) . ': ' . trim(strip_tags((string) $value));
        }

        return mb_substr(implode(', ', $parts), 0, 255);
    }

    private function syncToCatalog(MagentoOrder $magentoOrder, array $raw, int $coreStatusId): void
    {
        $orderChannel = 'magento:' . $this->store->id;
        $magentoOrderId = (string) $magentoOrder->magento_order_id;
        $billing = is_array($raw['billing'] ?? null) ? $raw['billing'] : [];
        $shipping = is_array($raw['shipping'] ?? null) ? $raw['shipping'] : [];
        if (trim(($shipping['first_name'] ?? '') . ($shipping['last_name'] ?? '') . ($shipping['address_1'] ?? '')) === '') {
            $shipping = $billing;
        }
        $firstname = trim((string) ($shipping['first_name'] ?? $billing['first_name'] ?? ''));
        $lastname = trim((string) ($shipping['last_name'] ?? $billing['last_name'] ?? ''));
        $email = trim((string) ($billing['email'] ?? ''));
        $phone = trim((string) ($billing['phone'] ?? $shipping['phone'] ?? ''));

        $oldStatusId = 0;
        $coreOrderId = null;
        $created = false;

        DB::transaction(function () use ($raw, $magentoOrderId, $coreStatusId, $orderChannel, $firstname, $lastname, $email, $phone, $shipping, $billing, $magentoOrder, &$oldStatusId, &$coreOrderId, &$created) {
            $existing = DB::table('orders')
                ->where('channel', $orderChannel)
                ->where('channel_order_id', $magentoOrderId)
                ->first();

            $currencySvc = app(OrderCurrencyService::class);
            $code = strtoupper(trim((string) ($raw['currency'] ?? '')));
            try {
                $currency = $currencySvc->resolve($code !== '' ? $code : $currencySvc->defaultCode());
            } catch (\Throwable $e) {
                $currency = $currencySvc->resolve($currencySvc->defaultCode());
            }
            $rate = $currency['rate'];
            $isDefault = $currency['is_default'];
            if ($existing && ! $isDefault && $existing->foreign_total !== null) {
                $rate = (float) $existing->currency_value;
            }
            $moneyScale = OrderCurrencyService::MONEY_SCALE;
            $total = (float) ($raw['total'] ?? 0);
            $shippingCost = (float) ($raw['shipping_total'] ?? 0);
            $shippingLines = is_array($raw['shipping_lines'] ?? null) ? $raw['shipping_lines'] : [];

            $orderData = [
                'store_id' => (int) $this->store->id,
                'store_name' => (string) $this->store->store_name,
                'firstname' => $firstname,
                'lastname' => $lastname,
                'email' => $email,
                'telephone' => $phone,
                'payment_firstname' => trim((string) ($billing['first_name'] ?? $firstname)),
                'payment_lastname' => trim((string) ($billing['last_name'] ?? $lastname)),
                'payment_company' => trim((string) ($billing['company'] ?? '')),
                'payment_address_1' => trim((string) ($billing['address_1'] ?? '')),
                'payment_address_2' => trim((string) ($billing['address_2'] ?? '')),
                'payment_city' => trim((string) ($billing['city'] ?? '')),
                'payment_postcode' => trim((string) ($billing['postcode'] ?? '')),
                'payment_country' => trim((string) ($billing['country'] ?? '')),
                'payment_zone' => trim((string) ($billing['state'] ?? '')),
                'payment_method' => (string) ($raw['payment_method_title'] ?: ($raw['payment_method'] ?? '')),
                'payment_cost' => 0,
                'shipping_firstname' => $firstname,
                'shipping_lastname' => $lastname,
                'shipping_company' => trim((string) ($shipping['company'] ?? '')),
                'shipping_address_1' => trim((string) ($shipping['address_1'] ?? '')),
                'shipping_address_2' => trim((string) ($shipping['address_2'] ?? '')),
                'shipping_city' => trim((string) ($shipping['city'] ?? '')),
                'shipping_postcode' => trim((string) ($shipping['postcode'] ?? '')),
                'shipping_country' => trim((string) ($shipping['country'] ?? '')),
                'shipping_zone' => trim((string) ($shipping['state'] ?? '')),
                'shipping_method' => (string) ($shippingLines[0]['method_title'] ?? ''),
                'shipping_cost' => 0,
                'customer_note' => (string) ($raw['customer_note'] ?? ''),
                'total' => OrderCurrencyService::toBase($total, $rate),
                'foreign_total' => $isDefault ? null : round($total, $moneyScale),
                'extra_cost' => 0,
                'order_status_id' => $coreStatusId,
                'currency_id' => $currency['id'],
                'currency_code' => $currency['code'],
                'currency_value' => $rate,
                'ip' => (string) ($raw['customer_ip_address'] ?? ''),
                'courier_id' => 0,
                'tracking_number' => (string) $magentoOrder->tracking_number,
                'tracking_url' => self::trackingLinkFrom($raw),
                'channel' => $orderChannel,
                'channel_order_id' => $magentoOrderId,
                'date_modified' => $magentoOrder->order_updated_at?->format('Y-m-d H:i:s') ?? now()->toDateTimeString(),
            ];

            if ($existing) {
                $coreOrderId = (int) $existing->order_id;
                $oldStatusId = (int) $existing->order_status_id;
                if ((int) ($existing->sync_override ?? 0) === 1) {
                    $orderData['order_status_id'] = $oldStatusId;
                    $oldStatusId = $coreStatusId;
                }
                $orderData['date_added'] = $existing->date_added;
                unset($orderData['shipping_cost']);
                DB::table('orders')->where('order_id', $coreOrderId)->update(\App\Support\OrderSnapshot::keepOnOrder($existing, $orderData));
            } else {
                $orderData['date_added'] = $magentoOrder->order_created_at?->format('Y-m-d H:i:s') ?? now()->toDateTimeString();
                \App\Plans\Quota::refuseOrder();
                $coreOrderId = DB::table('orders')->insertGetId($orderData, 'order_id');
                $created = true;
            }

            $snapshot = \App\Support\OrderSnapshot::take((int) $coreOrderId);
            DB::table('order_products')->where('order_id', $coreOrderId)->delete();
            DB::table('order_variations')->where('order_id', $coreOrderId)->delete();
            $subTotal = 0;
            foreach ($magentoOrder->products()->get() as $line) {
                $sku = trim((string) $line->sku);
                $qty = max(1, (int) $line->quantity);
                $lineTotal = (float) ($line->subtotal ?: $line->total);
                $price = $qty > 0 ? $lineTotal / $qty : (float) $line->price;
                $subTotal += $lineTotal;
                [$productId, $variationValueId] = $this->resolveLine($sku, (int) $line->magento_product_id, (int) $line->magento_variation_id);
                $line->forceFill(['product_id' => $productId ?: null, 'product_variation_value_id' => $variationValueId ?: null])->save();
                $cost = $snapshot->cost($sku, (string) $line->name, (int) $productId, (int) $variationValueId);
                $opId = DB::table('order_products')->insertGetId([
                    'order_id' => $coreOrderId,
                    'product_id' => $productId,
                    'name' => (string) $line->name,
                    'sku'   => $sku,
                    'quantity' => $qty,
                    'price' => OrderCurrencyService::toBase($price, $rate),
                    'foreign_price' => $isDefault ? null : round($price, $moneyScale),
                    'total' => OrderCurrencyService::toBase($lineTotal, $rate),
                    'foreign_total' => $isDefault ? null : round($lineTotal, $moneyScale),
                    'cost' => $cost,
                ]);
                foreach ($snapshot->variations($sku, (string) $line->name, (string) $line->variation_label, (int) $variationValueId) as $v) {
                    DB::table('order_variations')->insert($v + ['order_id' => $coreOrderId, 'order_product_id' => $opId]);
                }
            }

            DB::table('order_totals')->where('order_id', $coreOrderId)
                ->whereNotIn('code', array_column(\App\Services\Orders\ChannelFeeNormalizer::CODES, 0))->delete();
            $sort = 1;
            foreach (MagentoSaleLines::lines(is_array($raw) ? $raw : [], $subTotal, $shippingCost) as $line) {
                DB::table('order_totals')->insert(['order_id' => $coreOrderId, 'code' => $line['code'], 'title' => $line['title'], 'value' => OrderCurrencyService::toBase($line['value'], $rate), 'sort_order' => $sort++]);
            }
            app(\App\Services\Orders\ChannelFeeNormalizer::class)->forOrder($coreOrderId);

            if ($created || $oldStatusId !== $coreStatusId) {
                DB::table('order_history')->insert([
                    'order_id' => $coreOrderId,
                    'order_status_id' => $coreStatusId,
                    'notify' => 0,
                    'note' => 'Synced from Magento (status: ' . ($raw['status'] ?? 'unknown') . ')',
                    'date_added' => now()->toDateTimeString(),
                    'user_id' => null,
                    'user_name' => 'Magento Sync',
                ]);
            }
            $magentoOrder->forceFill(['sales_order_id' => $coreOrderId])->save();
        });

        if ($coreOrderId && $oldStatusId !== $coreStatusId) {
            ActivityLogger::log('updated', 'Order', $coreOrderId, 'Magento #' . $magentoOrder->magento_order_number, [
                'order_status_id' => [(string) $oldStatusId, (string) $coreStatusId],
            ], source: 'system');
            OrderStatusChanged::fire($coreOrderId, $oldStatusId, $coreStatusId);
            if (! $this->skipStockAdjust) {
                try {
                    $order = Order::where('order_id', $coreOrderId)->first();
                    if ($order) {
                        OrderStockService::adjustStock($order, $oldStatusId, $coreStatusId);
                    }
                } catch (\Throwable $e) {
                    Log::warning('Magento order sync stock adjustment failed', ['order_id' => $coreOrderId, 'error' => $e->getMessage()]);
                }
            }
        }
    }

    private function resolveLine(string $sku, int $magentoProductId, int $magentoVariationId): array
    {
        if ($magentoVariationId > 0 || $magentoProductId > 0) {
            $link = DB::table('ch_magento_listing_links')->where('store_id', $this->store->id)
                ->when($magentoVariationId > 0, fn ($q) => $q->where('magento_variation_id', $magentoVariationId), fn ($q) => $q->where('magento_product_id', $magentoProductId)->whereNull('magento_variation_id'))
                ->first();
            if ($link) {
                return [(int) $link->product_id, (int) ($link->product_variation_value_id ?? 0)];
            }
        }
        if ($sku === '') {
            return [0, 0];
        }
        $pov = DB::table('product_variation_values')->where('sku', $sku)->first(['product_id', 'product_variation_value_id']);
        if ($pov) {
            return [(int) $pov->product_id, (int) $pov->product_variation_value_id];
        }
        $combo = DB::table('product_variations as poc')->where('poc.sku', $sku)->first(['poc.product_id', 'poc.id as product_variation_id']);
        if ($combo) {
            $value = DB::table('product_variation_parts')->where('product_variation_id', $combo->product_variation_id)->first(['product_variation_value_id']);

            return [(int) $combo->product_id, (int) ($value->product_variation_value_id ?? 0)];
        }
        $prod = DB::table('products')->where('sku', $sku)->first(['product_id']);
        if ($prod) {
            return [(int) $prod->product_id, 0];
        }
        $link = DB::table('ch_magento_listing_links')->where('store_id', $this->store->id)->where('sku', $sku)->first();

        return $link ? [(int) $link->product_id, (int) ($link->product_variation_value_id ?? 0)] : [0, 0];
    }
}

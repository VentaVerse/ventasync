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
    private const PAGE_SIZE = 100;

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
            $sinceDate = $full ? null : self::magentoTime($since ?? $this->resolveSinceDate());
            $viewId = $this->client->storeViewId();
            if ($viewId === null) {
                throw new \RuntimeException($this->client->storeViewsRefusal()
                    ?? $this->store->store_name . ' has no store view called "' . ((string) $this->store->store_code ?: 'default') . '".');
            }
            $page = max(1, $startPage);
            $created = 0;
            $updated = 0;
            $failed = 0;
            $errors = [];
            $statusMap = $this->buildStatusMap();
            $filters = $sinceDate ? [['updated_at', $sinceDate, 'gteq']] : [];
            $filters[] = ['store_id', $viewId, 'eq'];

            do {
                $result = $this->client->get('orders', MagentoClient::search($filters, $page, self::PAGE_SIZE, [['updated_at', 'ASC'], ['entity_id', 'ASC']]));
                if (! $result['ok'] || ! is_array($result['body']) || ! is_array($result['body']['items'] ?? [])) {
                    throw new \RuntimeException(MagentoAnswer::text($result));
                }
                $items = array_values(array_filter((array) ($result['body']['items'] ?? []), 'is_array'));
                foreach ($items as $raw) {
                    try {
                        $this->upsertOrder($raw, $statusMap) ? $created++ : $updated++;
                    } catch (\Throwable $e) {
                        $failed++;
                        if (count($errors) < 50) {
                            $errors[] = ['order_id' => $raw['entity_id'] ?? '?', 'error' => $e->getMessage()];
                        }
                    }
                }
                if ($onProgress) {
                    $onProgress($created + $updated + $failed);
                }
                $pages = $this->client->totalPages($result, self::PAGE_SIZE);
                $this->lastTotalPages = $pages;
                $page++;
                $hasMore = $page <= $pages && count($items) > 0;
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
        $res = $this->client->get('orders/' . $magentoOrderId);
        $raw = $res['body'] ?? [];
        if (! ($res['ok'] ?? false) || ! is_array($raw) || (int) ($raw['entity_id'] ?? 0) !== $magentoOrderId) {
            return null;
        }
        $this->upsertOrder($raw, $this->buildStatusMap());

        return MagentoOrder::query()->where('store_id', $this->store->id)->where('magento_order_id', $magentoOrderId)->first();
    }

    private function resolveSinceDate(): ?string
    {
        if ($this->store->sync_last_days && $this->store->sync_last_days > 0) {
            return now()->utc()->subDays($this->store->sync_last_days)->startOfDay()->format('Y-m-d H:i:s');
        }
        if ($this->store->sync_orders_from) {
            return $this->store->sync_orders_from->copy()->utc()->startOfDay()->format('Y-m-d H:i:s');
        }

        return null;
    }

    private static function magentoTime(?string $value): ?string
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        return Carbon::parse($value, 'UTC')->utc()->format('Y-m-d H:i:s');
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
        'pending' => ['pending'],
        'pending_payment' => ['pending payment', 'pending'],
        'processing' => ['processing'],
        'holded' => ['on hold', 'on-hold', 'pending'],
        'complete' => ['complete', 'completed'],
        'closed' => ['closed', 'refunded'],
        'canceled' => ['canceled', 'cancelled'],
        'fraud' => ['suspected fraud', 'fraud', 'pending'],
        'payment_review' => ['payment review', 'pending'],
    ];

    private function resolveOrderStatus(array $statusMap, string $magentoStatus): int
    {
        $magentoStatus = strtolower(trim($magentoStatus));
        if (isset($statusMap['by_status'][$magentoStatus])) {
            return $statusMap['by_status'][$magentoStatus];
        }
        foreach (self::NAME_ALIASES[$magentoStatus] ?? array_unique([$magentoStatus, str_replace(['_', '-'], ' ', $magentoStatus)]) as $name) {
            if (isset($statusMap['by_name'][$name])) {
                return $statusMap['by_name'][$name];
            }
        }

        return $statusMap['by_name']['pending'] ?? 1;
    }

    private function upsertOrder(array $raw, array $statusMap): bool
    {
        $magentoOrderId = (int) ($raw['entity_id'] ?? 0);
        if ($magentoOrderId <= 0) {
            throw new \RuntimeException('Missing order id');
        }
        $status = strtolower(trim((string) ($raw['status'] ?? '')));
        $coreStatusId = $this->resolveOrderStatus($statusMap, $status);
        $billing = self::billingAddress($raw);
        $shipping = self::shippingAddress($raw);
        $payment = is_array($raw['payment'] ?? null) ? $raw['payment'] : [];
        $paymentMethod = (string) ($payment['method'] ?? '');
        $info = is_array($payment['additional_information'] ?? null) ? ($payment['additional_information'][0] ?? null) : null;
        $shippingDescription = (string) ($raw['shipping_description'] ?? '');

        $values = [
            'magento_order_number' => (string) ($raw['increment_id'] ?? $magentoOrderId),
            'status' => $status,
            'currency' => (string) ($raw['base_currency_code'] ?? ''),
            'total' => (float) ($raw['base_grand_total'] ?? 0),
            'shipping_total' => (float) ($raw['base_shipping_amount'] ?? 0),
            'discount_total' => abs((float) ($raw['base_discount_amount'] ?? 0)),
            'total_tax' => (float) ($raw['base_tax_amount'] ?? 0),
            'payment_method' => mb_substr($paymentMethod, 0, 64),
            'payment_method_title' => mb_substr(is_string($info) && trim($info) !== '' ? trim($info) : $paymentMethod, 0, 128),
            'shipping_method' => mb_substr($shippingDescription, 0, 128),
            'customer_name' => mb_substr(self::customerName($raw, $shipping, $billing), 0, 191),
            'customer_email' => mb_substr((string) ($raw['customer_email'] ?? ($billing['email'] ?? '')), 0, 191),
            'customer_telephone' => mb_substr((string) ($billing['telephone'] ?? ($shipping['telephone'] ?? '')), 0, 64),
            'billing_address' => $billing ?: null,
            'shipping_address' => $shipping ?: null,
            'shipping_lines' => [[
                'method' => (string) (self::shippingAssignment($raw)['method'] ?? ''),
                'title' => $shippingDescription,
                'total' => (float) ($raw['base_shipping_amount'] ?? 0),
            ]],
            'customer_note' => (string) ($raw['customer_note'] ?? ''),
            'order_created_at' => self::when($raw['created_at'] ?? null),
            'order_updated_at' => self::when($raw['updated_at'] ?? null),
            'raw' => $raw,
        ];
        $tracking = $this->trackingFor($magentoOrderId, $raw);
        if ($tracking !== null) {
            $values['tracking_number'] = $tracking;
        }

        $order = MagentoOrder::query()->updateOrCreate(['store_id' => $this->store->id, 'magento_order_id' => $magentoOrderId], $values);
        $wasCreated = $order->wasRecentlyCreated;

        MagentoOrderProduct::query()->where('magento_order_id', $order->id)->delete();
        foreach (self::orderLines($raw) as [$item, $child]) {
            $qty = (int) round((float) ($item['qty_ordered'] ?? 1));
            $subtotal = (float) ($item['base_row_total'] ?? 0);
            $total = round($subtotal - abs((float) ($item['base_discount_amount'] ?? 0)), 2);
            MagentoOrderProduct::query()->create([
                'magento_order_id' => $order->id,
                'magento_line_id' => (int) ($item['item_id'] ?? 0),
                'magento_product_id' => (int) ($item['product_id'] ?? 0),
                'magento_variation_id' => $child ? (int) ($child['product_id'] ?? 0) : 0,
                'name' => mb_substr((string) ($item['name'] ?? ''), 0, 255),
                'sku' => mb_substr((string) ($item['sku'] ?? ''), 0, 128),
                'variation_label' => self::variationLabel($item, $child),
                'quantity' => $qty,
                'price' => $qty > 0 ? round($total / $qty, 2) : (float) ($item['base_price'] ?? 0),
                'subtotal' => $subtotal,
                'total' => $total,
                'meta' => is_array($item['product_option'] ?? null) ? $item['product_option'] : null,
            ]);
        }

        $this->syncToCatalog($order, $raw, $coreStatusId);

        return $wasCreated;
    }

    public static function topLevelItems(array $raw): array
    {
        return array_values(array_filter(
            is_array($raw['items'] ?? null) ? $raw['items'] : [],
            fn ($item) => is_array($item) && empty($item['parent_item_id']),
        ));
    }

    private static function orderLines(array $raw): array
    {
        $children = [];
        foreach (is_array($raw['items'] ?? null) ? $raw['items'] : [] as $item) {
            if (is_array($item) && ! empty($item['parent_item_id'])) {
                $children[(int) $item['parent_item_id']] ??= $item;
            }
        }
        $lines = [];
        foreach (self::topLevelItems($raw) as $item) {
            $child = ($item['product_type'] ?? '') === 'configurable' ? ($children[(int) ($item['item_id'] ?? 0)] ?? null) : null;
            $lines[] = [$item, $child];
        }

        return $lines;
    }

    private static function shippingAssignment(array $raw): array
    {
        $shipping = $raw['extension_attributes']['shipping_assignments'][0]['shipping'] ?? null;

        return is_array($shipping) ? $shipping : [];
    }

    private static function billingAddress(array $raw): array
    {
        return is_array($raw['billing_address'] ?? null) ? $raw['billing_address'] : [];
    }

    private static function shippingAddress(array $raw): array
    {
        $address = self::shippingAssignment($raw)['address'] ?? null;

        return is_array($address) && $address !== [] ? $address : self::billingAddress($raw);
    }

    private static function personName(array $address): string
    {
        return trim(trim((string) ($address['firstname'] ?? '')) . ' ' . trim((string) ($address['lastname'] ?? '')));
    }

    private static function customerName(array $raw, array $shipping, array $billing): string
    {
        foreach ([self::personName($shipping), self::personName($billing)] as $name) {
            if ($name !== '') {
                return $name;
            }
        }

        return trim(trim((string) ($raw['customer_firstname'] ?? '')) . ' ' . trim((string) ($raw['customer_lastname'] ?? '')));
    }

    private static function streetLines(array $address): array
    {
        $street = $address['street'] ?? [];
        $parts = array_values(array_filter(array_map(fn ($line) => is_scalar($line) ? trim((string) $line) : '', is_array($street) ? $street : [$street]), fn ($line) => $line !== ''));

        return [$parts[0] ?? '', implode(', ', array_slice($parts, 1))];
    }

    private static function region(array $address): string
    {
        $region = $address['region'] ?? '';

        return is_scalar($region) ? trim((string) $region) : '';
    }

    public static function when($value): ?string
    {
        if (! $value) {
            return null;
        }
        try {
            return Carbon::parse((string) $value, 'UTC')->setTimezone((string) config('app.timezone'))->format('Y-m-d H:i:s');
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function trackingFor(int $magentoOrderId, array $raw): ?string
    {
        $shipped = false;
        foreach (self::topLevelItems($raw) as $item) {
            if ((float) ($item['qty_shipped'] ?? 0) > 0) {
                $shipped = true;
                break;
            }
        }
        if (! $shipped) {
            return null;
        }
        $r = $this->client->get('shipments', MagentoClient::search([['order_id', $magentoOrderId, 'eq']], 1, 50, [['entity_id', 'ASC']]));
        if (! $r['ok'] || ! is_array($r['body'])) {
            return null;
        }

        return self::trackingFrom($r['body']);
    }

    public static function trackingFrom(array $shipments): string
    {
        $number = '';
        foreach (is_array($shipments['items'] ?? null) ? $shipments['items'] : [] as $shipment) {
            foreach (is_array($shipment['tracks'] ?? null) ? $shipment['tracks'] : [] as $track) {
                $value = is_array($track) ? trim((string) ($track['track_number'] ?? '')) : '';
                if ($value !== '') {
                    $number = $value;
                }
            }
        }

        return mb_substr($number, 0, 190);
    }

    public static function variationLabel(array $item, ?array $child): string
    {
        if (! $child) {
            return '';
        }
        $name = trim((string) ($child['name'] ?? ''));

        return $name !== '' && $name !== trim((string) ($item['name'] ?? '')) ? mb_substr($name, 0, 255) : '';
    }

    private function syncToCatalog(MagentoOrder $magentoOrder, array $raw, int $coreStatusId): void
    {
        $orderChannel = 'magento:' . $this->store->id;
        $magentoOrderId = (string) $magentoOrder->magento_order_id;
        $billing = self::billingAddress($raw);
        $shipping = self::shippingAddress($raw);
        $person = self::personName($shipping) !== '' ? $shipping : (self::personName($billing) !== '' ? $billing : ['firstname' => $raw['customer_firstname'] ?? '', 'lastname' => $raw['customer_lastname'] ?? '']);
        $firstname = trim((string) ($person['firstname'] ?? ''));
        $lastname = trim((string) ($person['lastname'] ?? ''));
        $email = trim((string) ($raw['customer_email'] ?? ($billing['email'] ?? '')));
        $phone = trim((string) ($billing['telephone'] ?? ($shipping['telephone'] ?? '')));

        $oldStatusId = 0;
        $coreOrderId = null;
        $created = false;

        DB::transaction(function () use ($raw, $magentoOrderId, $coreStatusId, $orderChannel, $firstname, $lastname, $email, $phone, $shipping, $billing, $magentoOrder, &$oldStatusId, &$coreOrderId, &$created) {
            $existing = DB::table('orders')
                ->where('channel', $orderChannel)
                ->where('channel_order_id', $magentoOrderId)
                ->first();

            $currencySvc = app(OrderCurrencyService::class);
            $code = strtoupper(trim((string) ($raw['base_currency_code'] ?? '')));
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
            $total = (float) ($raw['base_grand_total'] ?? 0);
            $shippingCost = (float) ($raw['base_shipping_amount'] ?? 0);
            [$billing1, $billing2] = self::streetLines($billing);
            [$shipping1, $shipping2] = self::streetLines($shipping);

            $orderData = [
                'store_id' => (int) $this->store->id,
                'store_name' => (string) $this->store->store_name,
                'firstname' => $firstname,
                'lastname' => $lastname,
                'email' => $email,
                'telephone' => $phone,
                'payment_firstname' => trim((string) ($billing['firstname'] ?? $firstname)),
                'payment_lastname' => trim((string) ($billing['lastname'] ?? $lastname)),
                'payment_company' => trim((string) ($billing['company'] ?? '')),
                'payment_address_1' => $billing1,
                'payment_address_2' => $billing2,
                'payment_city' => trim((string) ($billing['city'] ?? '')),
                'payment_postcode' => trim((string) ($billing['postcode'] ?? '')),
                'payment_country' => trim((string) ($billing['country_id'] ?? '')),
                'payment_zone' => self::region($billing),
                'payment_method' => (string) ($magentoOrder->payment_method_title ?: $magentoOrder->payment_method),
                'payment_cost' => 0,
                'shipping_firstname' => trim((string) ($shipping['firstname'] ?? $firstname)),
                'shipping_lastname' => trim((string) ($shipping['lastname'] ?? $lastname)),
                'shipping_company' => trim((string) ($shipping['company'] ?? '')),
                'shipping_address_1' => $shipping1,
                'shipping_address_2' => $shipping2,
                'shipping_city' => trim((string) ($shipping['city'] ?? '')),
                'shipping_postcode' => trim((string) ($shipping['postcode'] ?? '')),
                'shipping_country' => trim((string) ($shipping['country_id'] ?? '')),
                'shipping_zone' => self::region($shipping),
                'shipping_method' => (string) ($raw['shipping_description'] ?? ''),
                'shipping_cost' => 0,
                'customer_note' => (string) ($raw['customer_note'] ?? ''),
                'total' => OrderCurrencyService::toBase($total, $rate),
                'foreign_total' => $isDefault ? null : round($total, $moneyScale),
                'extra_cost' => 0,
                'order_status_id' => $coreStatusId,
                'currency_id' => $currency['id'],
                'currency_code' => $currency['code'],
                'currency_value' => $rate,
                'ip' => (string) ($raw['remote_ip'] ?? ''),
                'courier_id' => 0,
                'tracking_number' => (string) $magentoOrder->tracking_number,
                'tracking_url' => null,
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

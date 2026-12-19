<?php

namespace Extensions\Lazada\Models;

use App\Models\Catalog\Order;
use Illuminate\Database\Eloquent\Model;
use Extensions\Lazada\Models\Concerns\BelongsToLazadaStore;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LazadaOrder extends Model
{
    use BelongsToLazadaStore;

    protected $table = 'ch_lazada_orders';

    protected $fillable = [
        'store_id',
        'region',
        'order_id',
        'status',
        'order_created_at',
        'order_updated_at',
        'raw',
        'fees',
        'payout_status',
        'paid_at',
        'sales_order_id',
    ];

    protected $hidden = ['raw'];

    protected $casts = [
        'raw' => 'array',
        'fees' => 'array',
        'order_created_at' => 'datetime',
        'order_updated_at' => 'datetime',
        'paid_at' => 'datetime',
    ];

    public function pickRaw(array $keys): ?string
    {
        $raw = is_array($this->raw) ? $this->raw : [];
        $detail = is_array($raw['_detail'] ?? null) ? $raw['_detail'] : [];
        $first = $this->products?->first()?->raw;

        foreach ([is_array($first) ? $first : [], $detail, $raw] as $src) {
            foreach ($keys as $k) {
                $v = $src[$k] ?? null;
                if (is_array($v)) {
                    $v = implode(', ', $v);
                }
                if (is_string($v) && trim($v) !== '') {
                    return trim($v);
                }
            }
        }

        return null;
    }

    public function courier(): string
    {
        return (string) $this->pickRaw(['shipment_provider', 'shipping_provider', 'shipping_provider_name']);
    }

    public function trackingNumber(): string
    {
        return (string) $this->pickRaw(['tracking_code', 'tracking_number', 'tracking_code_pre']);
    }

    public function shipBy(): int
    {
        $pick = fn (array $keys): ?string => $this->pickRaw($keys);

        $stamp = $pick(['sla_time_stamp', 'promised_shipping_time']);
        if (is_numeric($stamp) && (int) $stamp > 0) {
            $at = (int) $stamp;

            return $at > 1000000000000 ? (int) ($at / 1000) : $at;
        }
        $text = $pick(['fulfillment_sla']);
        if ($text && preg_match('/(\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}:\d{2})/', $text, $m)) {
            return (int) strtotime(str_replace('T', ' ', $m[1]));
        }

        return 0;
    }

    public function products(): HasMany
    {
        return $this->hasMany(LazadaOrderProduct::class, 'lazada_order_id');
    }

    public function salesOrder(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'sales_order_id', 'order_id');
    }
}

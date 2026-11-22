<?php

namespace Extensions\Magento\Models;

use Extensions\Magento\Support\MagentoScheduledJobs;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MagentoStore extends Model
{
    use \App\Plans\CountsAsStore;

    protected $table = 'ch_magento_stores';

    protected $fillable = [
        'store_name', 'base_url', 'store_code', 'website_id', 'consumer_key', 'consumer_secret', 'access_token', 'access_token_secret',
        'connected_at', 'magento_version', 'currency', 'enabled', 'warehouse_id', 'sync_last_days', 'sync_orders_from',
        'last_order_sync_at', 'last_category_sync_at', 'last_stock_push_at', 'api_log_mode', 'sync_log_level',
    ];

    protected $casts = [
        'enabled' => 'boolean',
        'sync_last_days' => 'integer',
        'sync_orders_from' => 'date',
        'website_id' => 'integer',
        'connected_at' => 'datetime',
        'last_order_sync_at' => 'datetime',
        'last_category_sync_at' => 'datetime',
        'last_stock_push_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::created(fn (self $s) => MagentoScheduledJobs::ensureFor((int) $s->id));
    }

    public static function defaultStore(): ?self
    {
        if (app()->bound('magento.route-store')) {
            return app('magento.route-store');
        }

        return static::query()->where('enabled', true)->orderBy('id')->first()
            ?? static::query()->orderBy('id')->first();
    }

    public function setConsumerSecretAttribute($value): void
    {
        $this->attributes['consumer_secret'] = ($value === null || $value === '') ? null : encrypt($value);
    }

    public function getConsumerSecretAttribute($value): ?string
    {
        return self::plain($value);
    }

    public function setAccessTokenAttribute($value): void
    {
        $this->attributes['access_token'] = ($value === null || $value === '') ? null : encrypt($value);
    }

    public function getAccessTokenAttribute($value): ?string
    {
        return self::plain($value);
    }

    public function setAccessTokenSecretAttribute($value): void
    {
        $this->attributes['access_token_secret'] = ($value === null || $value === '') ? null : encrypt($value);
    }

    public function getAccessTokenSecretAttribute($value): ?string
    {
        return self::plain($value);
    }

    private static function plain($value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        try {
            return decrypt($value);
        } catch (\Throwable $e) {
            return $value;
        }
    }

    public function isConnected(): bool
    {
        return trim((string) $this->consumer_key) !== '' && trim((string) $this->consumer_secret) !== ''
            && trim((string) $this->access_token) !== '' && trim((string) $this->access_token_secret) !== '';
    }

    public function scheme(): string
    {
        return strtolower((string) (parse_url((string) $this->base_url, PHP_URL_SCHEME) ?: 'https'));
    }

    public function host(): string
    {
        return (string) (parse_url((string) $this->base_url, PHP_URL_HOST) ?: $this->base_url);
    }

    public function categories(): HasMany
    {
        return $this->hasMany(MagentoCategory::class, 'store_id');
    }

    public function productGroups(): HasMany
    {
        return $this->hasMany(MagentoProductGroup::class, 'store_id');
    }

    public function statusMaps(): HasMany
    {
        return $this->hasMany(MagentoOrderStatusMap::class, 'store_id');
    }

    public function syncLogs(): HasMany
    {
        return $this->hasMany(MagentoSyncLog::class, 'store_id');
    }
}

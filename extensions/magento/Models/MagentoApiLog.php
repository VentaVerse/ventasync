<?php

namespace Extensions\Magento\Models;

use Illuminate\Database\Eloquent\Model;

class MagentoApiLog extends Model
{
    use Concerns\BelongsToMagentoStore;

    protected $table = 'ch_magento_api_logs';

    protected $fillable = ['store_id', 'method', 'endpoint', 'status_code', 'response_time_ms', 'request_body', 'response_body', 'ok'];

    protected $casts = ['request_body' => 'array', 'response_body' => 'array', 'ok' => 'boolean'];

    public static function safeCreate(array $data): void
    {
        try {
            $store = isset($data['store_id']) ? MagentoStore::query()->find($data['store_id']) : MagentoStore::defaultStore();
            if (! \App\Support\ApiLogMode::shouldLog($store?->api_log_mode, (bool) ($data['ok'] ?? true))) {
                return;
            }
            static::create($data);
        } catch (\Throwable $e) {
        }
    }
}

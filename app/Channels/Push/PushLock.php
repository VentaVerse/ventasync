<?php

namespace App\Channels\Push;

use Closure;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Support\Facades\Cache;

final class PushLock
{
    public const SECONDS = 120;

    public const BUSY = 'Already being sent. Try again in a minute.';

    public static function key(string $channel, int $storeId, int $productId): string
    {
        return "push:{$channel}:{$storeId}:{$productId}";
    }

    public static function hold(string $channel, int $storeId, int $productId): ?Lock
    {
        $lock = Cache::lock(self::key($channel, $storeId, $productId), self::SECONDS);

        return $lock->get() ? $lock : null;
    }

    public static function run(string $channel, int $storeId, int $productId, Closure $work, Closure $busy): mixed
    {
        $lock = self::hold($channel, $storeId, $productId);
        if ($lock === null) {
            return $busy();
        }
        try {
            return $work();
        } finally {
            $lock->release();
        }
    }
}

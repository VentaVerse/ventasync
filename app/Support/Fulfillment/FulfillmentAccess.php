<?php

namespace App\Support\Fulfillment;

use App\Models\User;
use App\Services\PermissionCatalog;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class FulfillmentAccess
{
    public const ORDERS = 'orders';

    public const PACK = 'pack';

    public const LEVELS = [self::ORDERS, self::PACK];

    private const TABLE = 'fulfillment_access';

    public static function level(User $user, string $channel, int $storeId): ?string
    {
        $root = self::rootLevel($user, $channel);
        $assigned = self::assignedLevel($user, $channel, $storeId);

        return in_array(self::PACK, [$root, $assigned], true) ? self::PACK : ($root ?? $assigned);
    }

    public static function allows(?User $user, string $channel, ?int $storeId, bool $needPack): bool
    {
        if ($user === null) {
            return false;
        }

        $root = self::rootLevel($user, $channel);

        if ($root !== null && self::satisfies($root, $needPack)) {
            return true;
        }

        return self::assigned($user, $channel, $storeId, $needPack);
    }

    public static function assigned(User $user, string $channel, ?int $storeId, bool $needPack): bool
    {
        foreach (self::rows($user) as $row) {
            if ($row['channel'] === $channel
                && ($storeId === null || $row['store_id'] === $storeId)
                && self::satisfies($row['level'], $needPack)) {
                return true;
            }
        }

        return false;
    }

    public static function assignments(): array
    {
        if (! Schema::hasTable(self::TABLE)) {
            return [];
        }

        $out = [];

        foreach (DB::table(self::TABLE)->whereIn('level', self::LEVELS)->get(['user_id', 'channel', 'store_id', 'level']) as $row) {
            $out[$row->channel . ':' . $row->store_id][(int) $row->user_id] = (string) $row->level;
        }

        return $out;
    }

    public static function hasAny(?User $user): bool
    {
        return $user !== null && self::rows($user) !== [];
    }

    public static function routeAllows(?User $user, Route $route, array $parameters, string $method): bool
    {
        if ($user === null || ! self::marks($route)) {
            return false;
        }

        $channel = self::channelOf($route, $parameters);

        if ($channel === null) {
            return self::hasAny($user);
        }

        $store = $parameters['store'] ?? null;
        $storeId = is_object($store) && method_exists($store, 'getKey') ? (int) $store->getKey()
            : (is_scalar($store) && ctype_digit((string) $store) ? (int) $store : null);
        $tier = app(PermissionCatalog::class)->tierFor($route, $method);

        return self::assigned($user, $channel, $storeId, $tier === 'manage');
    }

    public static function marks(Route $route): bool
    {
        return ! empty($route->getAction('fulfillment'));
    }

    public static function storeOf(Request $request, string $channel): ?int
    {
        if (app()->bound($channel . '.route-store')) {
            $store = app($channel . '.route-store');

            return is_object($store) && method_exists($store, 'getKey') ? (int) $store->getKey() : null;
        }

        $attribute = $request->attributes->get('channel.store');

        if (is_int($attribute)) {
            return $attribute;
        }

        $store = $request->route('store');

        if (is_object($store) && method_exists($store, 'getKey')) {
            return (int) $store->getKey();
        }

        return is_scalar($store) && ctype_digit((string) $store) ? (int) $store : null;
    }

    public static function saveStores(array $wanted, array $stores, array $people): array
    {
        $known = [];

        foreach ($stores as $channel => $list) {
            foreach ($list as $store) {
                $known[$channel . ':' . $store['store_id']] = true;
            }
        }

        $wanted = array_intersect_key($wanted, $known);
        $ids = array_map('intval', array_keys($people));

        if ($wanted === [] || $ids === []) {
            return [];
        }

        $channels = array_values(array_unique(array_map(fn (string $key) => explode(':', $key, 2)[0], array_keys($wanted))));
        $changes = [];

        DB::transaction(function () use ($wanted, $ids, $channels, &$changes) {
            $held = [];

            foreach (DB::table(self::TABLE)->whereIn('user_id', $ids)->whereIn('channel', $channels)->whereIn('level', self::LEVELS)
                ->lockForUpdate()->get(['id', 'user_id', 'channel', 'store_id', 'level']) as $row) {
                $held[$row->channel . ':' . $row->store_id][(int) $row->user_id] = ['id' => (int) $row->id, 'level' => (string) $row->level];
            }

            $drop = [];
            $put = [];
            $now = now();

            foreach ($wanted as $key => $levels) {
                [$channel, $storeId] = explode(':', $key, 2);

                foreach ($ids as $userId) {
                    $before = $held[$key][$userId]['level'] ?? null;
                    $after = $levels[$userId] ?? null;
                    $after = in_array($after, self::LEVELS, true) ? $after : null;

                    if ($before === $after) {
                        continue;
                    }

                    if ($after === null) {
                        $drop[] = $held[$key][$userId]['id'];
                    } else {
                        $put[] = ['user_id' => $userId, 'channel' => $channel, 'store_id' => (int) $storeId, 'level' => $after,
                            'created_at' => $now, 'updated_at' => $now];
                    }

                    $changes[] = [$userId, $key, $before, $after];
                }
            }

            foreach (array_chunk($drop, 500) as $chunk) {
                DB::table(self::TABLE)->whereIn('id', $chunk)->delete();
            }

            foreach (array_chunk($put, 500) as $chunk) {
                DB::table(self::TABLE)->upsert($chunk, ['user_id', 'channel', 'store_id'], ['level', 'updated_at']);
            }
        });

        foreach (array_unique(array_column($changes, 0)) as $userId) {
            self::forget($people[$userId]);
            \App\Support\FulfillmentBadge::forget($people[$userId]);
        }

        return $changes;
    }

    public static function forget(User $user): void
    {
        request()->attributes->remove(self::memoKey($user));
    }

    private static function channelOf(Route $route, array $parameters): ?string
    {
        $channel = $parameters['channel'] ?? null;

        if (is_string($channel) && $channel !== '') {
            return explode(':', $channel, 2)[0];
        }

        if (preg_match('/^ext\.([a-z0-9_]+)\./', (string) $route->getName(), $m)) {
            return $m[1];
        }

        return null;
    }

    private static function rootLevel(User $user, string $channel): ?string
    {
        if ($user->isAdministrator() || $user->hasPermission('manage_channel/' . $channel)) {
            return self::PACK;
        }

        return $user->hasPermission('view_channel/' . $channel) ? self::ORDERS : null;
    }

    private static function assignedLevel(User $user, string $channel, int $storeId): ?string
    {
        foreach (self::rows($user) as $row) {
            if ($row['channel'] === $channel && $row['store_id'] === $storeId) {
                return $row['level'];
            }
        }

        return null;
    }

    private static function satisfies(string $level, bool $needPack): bool
    {
        return $needPack ? $level === self::PACK : in_array($level, self::LEVELS, true);
    }

    private static function rows(User $user): array
    {
        $request = request();
        $key = self::memoKey($user);

        if ($request->attributes->has($key)) {
            return $request->attributes->get($key);
        }

        $rows = [];

        try {
            if (Schema::hasTable(self::TABLE)) {
                $rows = DB::table(self::TABLE)
                    ->where('user_id', $user->getKey())
                    ->whereIn('level', self::LEVELS)
                    ->orderBy('channel')->orderBy('store_id')
                    ->get(['channel', 'store_id', 'level'])
                    ->map(fn ($r) => ['channel' => (string) $r->channel, 'store_id' => (int) $r->store_id, 'level' => (string) $r->level])
                    ->all();
            }
        } catch (\Throwable) {
            $rows = [];
        }

        $request->attributes->set($key, $rows);

        return $rows;
    }

    private static function memoKey(User $user): string
    {
        return 'fulfillment_access.' . $user->getKey();
    }
}

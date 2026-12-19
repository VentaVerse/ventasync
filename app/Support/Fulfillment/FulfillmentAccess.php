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

    public const APP_STORES = 'fulfillment.stores';

    private const TABLE = 'fulfillment_access';

    public static function level(User $user, string $channel, int $storeId): ?string
    {
        if ($user->isAdministrator()) {
            return self::PACK;
        }

        $door = self::doorLevel($user);
        $assigned = self::assignedLevel($user, $channel, $storeId);

        if ($door === null || $assigned === null) {
            return null;
        }

        return $door === self::PACK && $assigned === self::PACK ? self::PACK : self::ORDERS;
    }

    public static function allows(?User $user, string $channel, ?int $storeId, bool $needPack): bool
    {
        if ($user === null) {
            return false;
        }

        if ($user->isAdministrator()) {
            return true;
        }

        $door = self::doorLevel($user);

        if ($door === null || ! self::satisfies($door, $needPack)) {
            return false;
        }

        return self::assigned($user, $channel, $storeId, $needPack);
    }

    public static function door(?User $user, bool $needPack = false): bool
    {
        if ($user === null) {
            return false;
        }

        if ($user->isAdministrator()) {
            return true;
        }

        $door = self::doorLevel($user);

        return $door !== null && self::satisfies($door, $needPack);
    }

    public static function stores(User $user, string $channel, bool $needPack = false): ?array
    {
        if ($user->isAdministrator()) {
            return null;
        }

        $door = self::doorLevel($user);

        if ($door === null || ! self::satisfies($door, $needPack)) {
            return [];
        }

        $ids = [];

        foreach (self::rows($user) as $row) {
            if ($row['channel'] === $channel && self::satisfies($row['level'], $needPack)) {
                $ids[] = $row['store_id'];
            }
        }

        return $ids;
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

    public static function routeAllows(?User $user, Route $route, array $parameters, string $method): bool
    {
        if ($user === null || ! self::marks($route)) {
            return false;
        }

        $needPack = app(PermissionCatalog::class)->tierFor($route, $method) === 'manage';
        $channel = self::channelOf($route, $parameters);

        if ($channel === null) {
            return self::door($user, $needPack);
        }

        $store = $parameters['store'] ?? null;
        $storeId = is_object($store) && method_exists($store, 'getKey') ? (int) $store->getKey()
            : (is_scalar($store) && ctype_digit((string) $store) ? (int) $store : null);

        return self::allows($user, $channel, $storeId, $needPack);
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
        request()->attributes->remove('fulfillment_door.' . $user->getKey() . '.' . (int) $user->user_group_id);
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

    private static function doorLevel(User $user): ?string
    {
        $request = request();
        $key = 'fulfillment_door.' . $user->getKey() . '.' . (int) $user->user_group_id;

        if ($request->attributes->has($key)) {
            return $request->attributes->get($key);
        }

        $level = match (true) {
            $user->hasPermission('manage_fulfillment') => self::PACK,
            $user->hasPermission('view_fulfillment') => self::ORDERS,
            default => null,
        };

        $request->attributes->set($key, $level);

        return $level;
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

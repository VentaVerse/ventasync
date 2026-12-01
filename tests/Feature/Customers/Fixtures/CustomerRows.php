<?php

namespace Tests\Feature\Customers\Fixtures;

use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\SkippedWithMessageException;

/**
 * Per app: VentaSync's version of the shared fixture, over its own tables.
 *
 *   customer(array $core = []): int, group(string $name, bool $default = false): int,
 *   order(int $customer, ?int $group, string $total, string $placedAt): int,
 *   discount(int $group): int, visibility(int $group): int, customerCount(): int
 *
 * VentaSync registers only the customers kind. Its orders carry no customer (VENT2-256), and
 * it has no group discounts or group visibility, so a test that needs one is skipped.
 */
final class CustomerRows
{
    private static int $sequence = 0;

    public static function customer(array $core = []): int
    {
        $n = ++self::$sequence;

        return DB::table('customers')->insertGetId(array_merge([
            'first_name' => 'Juan',
            'last_name' => 'Dela Cruz',
            'email' => "customer{$n}@example.test",
            'enabled' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ], $core));
    }

    public static function group(string $name, bool $default = false): int
    {
        if ($default) {
            DB::table('customer_groups')->update(['is_default' => false]);
        }

        return DB::table('customer_groups')->insertGetId([
            'name' => $name,
            'is_default' => $default,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public static function order(int $customer, ?int $group, string $total, string $placedAt): int
    {
        throw new SkippedWithMessageException('VentaSync orders carry no customer yet (VENT2-256).');
    }

    public static function discount(int $group): int
    {
        throw new SkippedWithMessageException('VentaSync has no customer group discounts.');
    }

    public static function visibility(int $group): int
    {
        throw new SkippedWithMessageException('VentaSync has no product visibility by customer group.');
    }

    public static function customerCount(): int
    {
        return DB::table('customers')->count();
    }
}

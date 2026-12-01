<?php

namespace Tests\Feature\Customers\Fixtures;

use App\Models\Admin\Permission;
use App\Models\Admin\UserGroup;
use App\Models\User;
use App\Providers\CustomerServiceProvider;

/**
 * Per app: VentaSync's version of the shared fixture.
 *
 *   CustomerUser::make(string $name = 'Juan Dela Cruz'): Authenticatable
 *     a user whose group holds Read/Write on Customers and Customer groups
 *
 * with() is VentaSync's own, behind BuildsCustomerAccess::customerUser(): each ability is its
 * page key, view for Read and manage for Read/Write.
 */
class CustomerUser
{
    public const ABILITIES = ['customers.view', 'customers.edit', 'customer-groups.view', 'customer-groups.edit'];

    public static function make(string $name = 'Juan Dela Cruz'): User
    {
        return self::with(self::ABILITIES, $name);
    }

    /** @param  list<string>  $abilities */
    public static function with(array $abilities, string $name = 'Maria Santos'): User
    {
        $group = UserGroup::create(['name' => 'Customers '.uniqid('', true)]);
        $group->permissions()->sync(collect($abilities)
            ->map(fn (string $ability): int => Permission::firstOrCreate(['key' => CustomerServiceProvider::ABILITIES[$ability]])->id)
            ->all());

        return User::factory()->create(['name' => $name, 'user_group_id' => $group->id]);
    }
}

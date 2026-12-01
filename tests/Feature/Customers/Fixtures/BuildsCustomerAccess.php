<?php

namespace Tests\Feature\Customers\Fixtures;

use App\Models\User;

/**
 * Per app: VentaSync's version of the shared fixture.
 *
 * customerUser(array $abilities, string $name = 'Maria Santos'): Authenticatable
 *   a user whose group holds exactly the page keys behind these abilities (an empty list
 *   holds none)
 */
trait BuildsCustomerAccess
{
    /** @param  list<string>  $abilities */
    protected function customerUser(array $abilities, string $name = 'Maria Santos'): User
    {
        return CustomerUser::with($abilities, $name);
    }
}

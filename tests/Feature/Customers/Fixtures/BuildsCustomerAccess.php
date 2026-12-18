<?php

namespace Tests\Feature\Customers\Fixtures;

use App\Models\User;
use Illuminate\Testing\TestResponse;

/**
 * Per app: VentaSync's version of the shared fixture.
 *
 * customerUser(array $abilities, string $name = 'Maria Santos'): Authenticatable
 *   a user whose group holds exactly the page keys behind these abilities (an empty list
 *   holds none)
 * assertRefused(TestResponse $response): void
 *   the app refused a change: VentaSync answers 403, or returns to the page with the error
 */
trait BuildsCustomerAccess
{
    /** @param  list<string>  $abilities */
    protected function customerUser(array $abilities, string $name = 'Maria Santos'): User
    {
        return CustomerUser::with($abilities, $name);
    }

    protected function assertRefused(TestResponse $response): void
    {
        if ($response->status() === 403) {
            return;
        }

        $response->assertRedirect();
        $response->assertSessionHas('error', "You don't have permission to change this.");
    }
}

<?php

namespace Tests\Feature\Media\Fixtures;

use App\Models\User;

/**
 * Per app: VentaSync's version of the shared fixture.
 *
 *   mediaUser(array $abilities, string $name = 'Maria Santos'): Authenticatable
 *     a signed-in user who holds exactly these library abilities: any of 'view', 'upload',
 *     'edit' and 'delete' (an empty list holds none). See MediaUser::with() for how.
 */
trait BuildsMediaAccess
{
    /** @param  list<string>  $abilities  view, upload, edit, delete */
    protected function mediaUser(array $abilities, string $name = 'Maria Santos'): User
    {
        return MediaUser::with($abilities, $name);
    }
}

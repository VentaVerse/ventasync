<?php

namespace Tests\Feature\Media\Fixtures;

use App\Models\User;

/** People whose user group grants only the library abilities a test names. */
trait BuildsMediaAccess
{
    /** @param  list<string>  $keys */
    protected function userWithKeys(array $keys, string $name = 'Maria Santos', ?string $group = null): User
    {
        return MediaUser::with($keys, $name);
    }
}

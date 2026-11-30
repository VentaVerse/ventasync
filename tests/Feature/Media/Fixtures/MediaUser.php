<?php

namespace Tests\Feature\Media\Fixtures;

use App\Models\Admin\Permission;
use App\Models\Admin\UserGroup;
use App\Models\User;
use App\Providers\MediaServiceProvider;
use Illuminate\Support\Facades\Gate;

/**
 * Per app: VentaSync's version of the shared fixture.
 *
 *   MediaUser::make(string $name = 'Juan Dela Cruz'): Authenticatable
 *     a user whose group holds both tiers of the Media library row, so every door is open
 *
 * with() is VentaSync's own, behind BuildsMediaAccess::mediaUser(). VentaSync's tiers cannot
 * hold edit without delete, so for tests only it narrows the library's abilities for that one
 * user with a Gate::before rule registered here; the app's own gates are untouched.
 */
class MediaUser
{
    public static function make(string $name = 'Juan Dela Cruz'): User
    {
        return self::group(['view', 'manage'], $name);
    }

    /** @param  list<string>  $abilities  view, upload, edit, delete */
    public static function with(array $abilities, string $name = 'Maria Santos'): User
    {
        $abilities = array_values(array_unique($abilities));
        $tiers = [];
        if ($abilities !== []) {
            $tiers[] = 'view';
        }
        if (array_intersect($abilities, ['upload', 'edit', 'delete']) !== []) {
            $tiers[] = 'manage';
        }

        $user = self::group($tiers, $name);
        self::narrow($user, $abilities);

        return $user;
    }

    /** @param  list<string>  $tiers */
    private static function group(array $tiers, string $name): User
    {
        $group = UserGroup::create(['name' => 'Media '.uniqid('', true)]);
        $group->permissions()->sync(collect($tiers)
            ->map(fn (string $tier): int => Permission::firstOrCreate(['key' => $tier.'_'.MediaServiceProvider::PERMISSION])->id)
            ->all());

        return User::factory()->create(['name' => $name, 'user_group_id' => $group->id]);
    }

    /** @param  list<string>  $abilities */
    private static function narrow(User $user, array $abilities): void
    {
        $app = app();
        if (! $app->bound('tests.media.grants')) {
            $app->instance('tests.media.grants', new \ArrayObject);
            Gate::before(function ($who, string $ability) use ($app): ?bool {
                $grants = $app->make('tests.media.grants');
                if (! $who instanceof User || ! str_starts_with($ability, 'media.') || ! isset($grants[$who->getKey()])) {
                    return null;
                }

                return in_array(substr($ability, 6), $grants[$who->getKey()], true);
            });
        }
        $app->make('tests.media.grants')[$user->getKey()] = $abilities;
    }
}

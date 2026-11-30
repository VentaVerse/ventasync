<?php

namespace Tests\Feature\Media\Fixtures;

use App\Models\Admin\Permission;
use App\Models\Admin\UserGroup;
use App\Models\User;
use App\Providers\MediaServiceProvider;

/**
 * A signed-in person for media tests: one who may use every door of the library, or one whose
 * user group holds only the tiers the library abilities given map to (media.view is the view
 * tier of the Media library row, the rest its manage tier).
 */
class MediaUser
{
    public static function make(string $name = 'Juan Dela Cruz'): User
    {
        return self::with(array_keys(MediaServiceProvider::ABILITIES), $name);
    }

    /** @param  list<string>  $abilities */
    public static function with(array $abilities, string $name = 'Maria Santos'): User
    {
        $keys = [];
        foreach ($abilities as $ability) {
            $tier = MediaServiceProvider::ABILITIES[$ability] ?? null;
            if ($tier !== null) {
                $keys[] = $tier.'_'.MediaServiceProvider::PERMISSION;
            }
        }

        $group = UserGroup::create(['name' => 'Media '.uniqid('', true)]);
        $group->permissions()->sync(collect(array_unique($keys))
            ->map(fn (string $key): int => Permission::firstOrCreate(['key' => $key])->id)
            ->all());

        return User::factory()->create(['name' => $name, 'user_group_id' => $group->id]);
    }
}

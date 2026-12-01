<?php

namespace App\Services;

use App\Models\Admin\Permission;
use App\Models\Admin\UserGroup;
use App\Models\User;
use Illuminate\Support\Str;

class GrantLimit
{
    private array $memo = [];

    public function __construct(private PermissionCatalog $catalog)
    {
    }

    public function held(User $editor): array
    {
        $group = $editor->userGroup;

        return $group ? array_flip($group->permissions()->pluck('key')->all()) : [];
    }

    public function holdsEverything(array $held): bool
    {
        if ($held === [] || $this->catalog->all() === []) {
            return false;
        }

        foreach ($this->catalog->all() as $entry) {
            $top = in_array('manage', $entry['tiers'], true) ? 'manage_' : 'view_';

            if (! $this->covers($held, $top . $entry['key'])) {
                return false;
            }
        }

        return true;
    }

    public function covers(array $held, string $key): bool
    {
        if (isset($held[$key])) {
            return true;
        }

        return str_starts_with($key, 'view_') && isset($held['manage_' . substr($key, 5)]);
    }

    public function beyond(User $editor, array $keys): array
    {
        if (! isset($this->memo[$editor->getKey()])) {
            $held = $this->held($editor);
            $this->memo[$editor->getKey()] = [$held, $this->holdsEverything($held)];
        }

        [$held, $all] = $this->memo[$editor->getKey()];

        if ($all) {
            return [];
        }

        return array_values(array_filter(
            array_unique($keys),
            fn ($key) => ! $this->covers($held, (string) $key)
        ));
    }

    public function beyondIds(User $editor, array $permissionIds): array
    {
        $keys = Permission::whereIn('id', array_map('intval', $permissionIds))->pluck('key')->all();

        return $this->beyond($editor, $keys);
    }

    public function groupWithin(User $editor, UserGroup|int|null $group): bool
    {
        if ($group === null) {
            return true;
        }

        $group = $group instanceof UserGroup ? $group : UserGroup::find($group);

        if (! $group) {
            return true;
        }

        return $this->beyond($editor, $group->permissions()->pluck('key')->all()) === [];
    }

    public function grantableTiers(User $editor): callable
    {
        $held = $this->held($editor);
        $all = $this->holdsEverything($held);

        return fn (string $base) => array_values(array_filter(
            ['view', 'manage'],
            fn ($tier) => $all || $this->covers($held, $tier . '_' . $base)
        ));
    }

    public function describe(array $keys): string
    {
        $names = array_map(function ($key) {
            $base = (string) preg_replace('/^(view|manage)_/', '', (string) $key);

            return $this->catalog->areaLabel(Str::before($base, '/')) . ' ' . $this->catalog->rowLabel($base) . ' (' . $key . ')';
        }, $keys);

        sort($names);

        return implode(', ', $names);
    }
}

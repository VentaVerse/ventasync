<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\Admin\UserGroup;
use App\Models\User;
use App\Models\Admin\Permission;
use App\Services\ActivityLogger;
use App\Services\GrantLimit;
use App\Services\PermissionCatalog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UserGroupController extends Controller
{
    private function sections(?UserGroup $group = null, ?array $old = null): array
    {
        $catalog = app(PermissionCatalog::class);
        $held = $group ? array_flip($group->permissions()->pluck('key')->all()) : [];
        $grantable = app(GrantLimit::class)->grantableTiers(auth()->user());
        $locked = $group !== null && $this->isAdministrator($group);
        $sections = [];

        foreach ($catalog->sections() as $section) {
            $rows = [];

            foreach ($section['rows'] as $row) {
                $level = isset($held['manage_' . $row['key']]) ? 'rw' : (isset($held['view_' . $row['key']]) ? 'read' : 'none');

                if ($locked) {
                    $level = in_array('manage', $row['tiers'], true) ? 'rw' : 'read';
                } elseif (is_array($old) && isset($old[$row['key']]) && in_array($old[$row['key']], ['none', 'read', 'rw'], true)) {
                    $level = $old[$row['key']];
                }

                $rows[] = $row + [
                    'level' => $level,
                    'writable' => in_array('manage', $row['tiers'], true),
                    'allow' => $locked ? [] : $grantable($row['key']),
                ];
            }

            $sections[] = array_merge($section, ['rows' => $rows]);
        }

        return $sections;
    }

    private function isAdministrator(UserGroup $group): bool
    {
        return strtolower((string) $group->getOriginal('name', $group->name)) === 'administrator';
    }

    private function keysFor(Request $request, ?UserGroup $group): array
    {
        $catalog = app(PermissionCatalog::class);

        if ($group !== null && $this->isAdministrator($group)) {
            return $catalog->keys();
        }

        $levels = (array) $request->input('perm', []);
        $keys = [];

        foreach ($catalog->available() as $page => $entry) {
            $level = $levels[$page] ?? 'none';

            if ($level === 'rw' && ! in_array('manage', $entry['tiers'], true)) {
                $level = 'read';
            }

            if ($level === 'rw') {
                $keys[] = 'manage_' . $page;
            } elseif ($level === 'read') {
                $keys[] = 'view_' . $page;
            }
        }

        if ($group !== null) {
            $hidden = array_diff_key($catalog->all(), $catalog->available());

            foreach ($group->permissions()->pluck('key') as $key) {
                $page = (string) preg_replace('/^(view|manage)_/', '', $key);

                if (isset($hidden[$page])) {
                    $keys[] = $key;
                }
            }
        }

        return array_values(array_unique($keys));
    }

    private function validated(Request $request, ?UserGroup $group): void
    {
        $request->validate([
            'name' => 'required|string|max:255|unique:user_groups,name' . ($group ? ',' . $group->id : ''),
            'perm' => 'array',
            'perm.*' => 'string|in:none,read,rw',
        ]);
    }

    public function index(Request $request)
    {
        $q = trim((string) $request->get('q',''));
        $groups = UserGroup::query()
            ->withCount('permissions')
            ->when($q !== '', fn($query) => $query->where('name','like','%'.$q.'%'))
            ->orderBy('name')
            ->paginate(50)
            ->withQueryString();

        $members = User::query()
            ->whereIn('user_group_id', $groups->pluck('id'))
            ->selectRaw('user_group_id, COUNT(*) AS n')
            ->groupBy('user_group_id')
            ->pluck('n', 'user_group_id');

        $permissionTotal = Permission::count();

        return view('settings.user_groups.index', compact('groups','q','members','permissionTotal'));
    }

    public function create()
    {
        $sections = $this->sections(null, old('perm'));

        return view('settings.user_groups.edit', ['group' => null, 'sections' => $sections, 'members' => 0]);
    }

    public function store(Request $request)
    {
        $this->validated($request, null);

        $permissionIds = $this->grantable($request, $this->keysFor($request, null));

        $group = DB::transaction(function () use ($request, $permissionIds) {
            $group = UserGroup::create(['name' => $request->name]);
            $group->permissions()->sync($permissionIds);

            return $group;
        });

        ActivityLogger::log('created', 'User Group', $group->id, $group->name);

        return redirect()->route('user_groups.index');
    }

    public function edit($id)
    {
        $group = UserGroup::findOrFail((int)$id);

        if ($refused = $this->refuseStronger($group)) {
            return $refused;
        }
        $sections = $this->sections($group, old('perm'));
        $members = User::where('user_group_id', $group->id)->count();

        return view('settings.user_groups.edit', compact('group', 'sections', 'members'));
    }

    public function duplicate(Request $request, $id)
    {
        $source = UserGroup::findOrFail((int) $id);

        if ($refused = $this->refuseStronger($source)) {
            return $refused;
        }

        $copy = DB::transaction(function () use ($source) {
            $name = $source->name . ' (copy)';
            $n = 2;

            while (UserGroup::where('name', $name)->exists()) {
                $name = $source->name . ' (copy ' . $n++ . ')';
            }

            $copy = UserGroup::create(['name' => $name]);
            $copy->permissions()->attach($source->permissions()->pluck('permissions.id')->all());

            return $copy;
        });

        ActivityLogger::log('duplicated', 'User Group', $copy->id, $copy->name, [
            'source' => $source->name,
            'source_id' => $source->id,
            'permissions_copied' => $copy->permissions()->count(),
        ]);

        return redirect()
            ->route('user_groups.edit', $copy->id)
            ->with('status', "'{$copy->name}' created with {$source->name}'s permissions. Adjust and rename it here.");
    }

    public function update(Request $request, $id)
    {
        $group = UserGroup::findOrFail((int)$id);

        if ($refused = $this->refuseStronger($group)) {
            return $refused;
        }

        $this->validated($request, $group);

        $original = $group->getAttributes();

        $before = $group->permissions()->pluck('key', 'permissions.id');

        $permissionIds = $this->grantable($request, $this->keysFor($request, $group));

        if (! $this->isAdministrator($group)) {
            $group->name = $request->name;
        }

        DB::transaction(function () use ($group, $permissionIds) {
            $group->save();
            $group->permissions()->sync($permissionIds);
        });

        $after = $group->fresh()->permissions()->pluck('key', 'permissions.id');

        $granted = $after->diffKeys($before)->values()->sort()->values()->all();
        $revoked = $before->diffKeys($after)->values()->sort()->values()->all();

        $changes = ActivityLogger::diff($original, $group->getAttributes(), ['name']);

        if ($granted !== []) {
            $changes['permissions_granted'] = $granted;
        }

        if ($revoked !== []) {
            $changes['permissions_revoked'] = $revoked;
        }

        ActivityLogger::log('updated', 'User Group', $group->id, $group->name, $changes);

        if ($granted !== [] || $revoked !== []) {
            $parts = [];

            if ($granted !== []) {
                $parts[] = count($granted) . ' granted';
            }

            if ($revoked !== []) {
                $parts[] = count($revoked) . ' revoked';
            }

            return redirect()->route('user_groups.index')
                ->with('status', $group->name . ': ' . implode(', ', $parts) . '.');
        }

        return redirect()->route('user_groups.index');
    }

    public function destroy($id)
    {
        $group = UserGroup::findOrFail((int)$id);

        if ($refused = $this->refuseStronger($group)) {
            return $refused;
        }

        if (strtolower($group->name) === 'administrator') {
            return redirect()->route('user_groups.index')
                ->with('error', 'Administrator user group cannot be deleted');
        }

        $assigned = User::where('user_group_id', (int) $group->id)->count();

        if ($assigned > 0) {
            return redirect()->route('user_groups.index')
                ->with('error', 'Cannot delete this group because there are '.$assigned.' user(s) assigned to it');
        }

        $groupName = $group->name;

        DB::transaction(function () use ($group) {
            $group->permissions()->detach();
            $group->delete();
        });

        ActivityLogger::log('deleted', 'User Group', (int) $id, $groupName);

        return redirect()->route('user_groups.index');
    }

    private function refuseStronger(UserGroup $group)
    {
        if (app(GrantLimit::class)->groupWithin(auth()->user(), $group)) {
            return null;
        }

        return redirect()->route('user_groups.index')
            ->with('error', $group->name . ' holds rights your own group does not, so you cannot change, copy or delete it.');
    }

    private function grantable(Request $request, array $keys): array
    {
        $limit = app(GrantLimit::class);
        $beyond = $limit->beyond($request->user(), $keys);

        if ($beyond !== []) {
            throw ValidationException::withMessages([
                'perm' => 'You can only grant what your own group holds. Not allowed: ' . $limit->describe($beyond) . '.',
            ]);
        }

        $ids = [];

        foreach ($keys as $key) {
            $ids[] = Permission::firstOrCreate(['key' => $key])->id;
        }

        return $ids;
    }
}

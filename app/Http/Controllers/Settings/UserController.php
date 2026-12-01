<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Admin\UserGroup;
use App\Services\ActivityLogger;
use App\Services\GrantLimit;
use App\Plans\PlanLimitReached;
use App\Plans\Quota;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class UserController extends Controller
{
    public function index(Request $request)
    {
        $q = trim((string) $request->get('q',''));

        $users = User::query()
            ->with('userGroup')
            ->when($q !== '', function ($query) use ($q) {
                $query->where('name','like','%'.$q.'%')
                    ->orWhere('email','like','%'.$q.'%')
                    ->orWhere('username','like','%'.$q.'%');
            })
            ->orderBy('id','desc')
            ->paginate(50)
            ->withQueryString();

        return view('settings.users.index', compact('users','q'));
    }

    public function create()
    {
        if ($full = Quota::refusal('users')) {
            return redirect()->route('users.index')->with('error', $full);
        }

        $groups = $this->assignableGroups();
        return view('settings.users.create', compact('groups'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'username' => 'required|string|max:255|unique:users,username',
            'email' => 'required|email|max:255|unique:users,email',
            'password' => 'required|string|min:6|confirmed',
            'user_group_id' => 'required|integer|exists:user_groups,id',
        ]);

        $this->assertAssignable((int) $request->user_group_id);

        try {
            $user = Quota::within('users', fn () => User::create([
                'name' => $request->name,
                'username' => $request->username,
                'email' => $request->email,
                'user_group_id' => (int) $request->user_group_id,
                'password' => Hash::make($request->password),
            ]));
        } catch (PlanLimitReached $e) {
            return redirect()->route('users.index')->with('error', $e->getMessage());
        }

        ActivityLogger::log('created', 'User', $user->id, $user->name . ' (' . $user->email . ')');

        return redirect()->route('users.index')->with('status','User saved');
    }

    public function edit($id)
    {
        $user = User::findOrFail((int)$id);

        if ($refused = $this->refuseStronger($user)) {
            return $refused;
        }

        $groups = $this->assignableGroups();

        return view('settings.users.edit', compact('user','groups'));
    }

    public function update(Request $request, $id)
    {
        $user = User::findOrFail((int)$id);

        if ($refused = $this->refuseStronger($user)) {
            return $refused;
        }

        $request->validate([
            'name' => 'required|string|max:255',
            'username' => 'required|string|max:255|unique:users,username,'.$user->id,
            'email' => 'required|email|max:255|unique:users,email,'.$user->id,
            'user_group_id' => 'required|integer|exists:user_groups,id',
            'password' => 'nullable|string|min:6|confirmed',
        ]);

        $this->assertAssignable((int) $request->user_group_id);

        $original = $user->getAttributes();

        $user->name = $request->name;
        $user->username = $request->username;
        $user->email = $request->email;
        $user->user_group_id = (int) $request->user_group_id;

        if ($request->filled('password')) {
            $user->password = Hash::make($request->password);
        }

        $user->save();

        $changes = ActivityLogger::diff($original, $user->getAttributes(), ['name', 'username', 'email', 'user_group_id']);
        ActivityLogger::log('updated', 'User', $user->id, $user->name . ' (' . $user->email . ')', $changes);

        return redirect()->route('users.index')->with('status','User updated');
    }

    public function unlock($id)
    {
        $user = User::findOrFail((int) $id);

        if ($refused = $this->refuseStronger($user)) {
            return $refused;
        }

        \App\Support\Auth\AccountLock::unlock($user);

        return redirect()->route('users.index')->with('success', $user->name . ' is unlocked.');
    }

    public function destroy($id)
    {
        $user = User::findOrFail((int)$id);

        if ($refused = $this->refuseStronger($user)) {
            return $refused;
        }

        if (auth()->check() && auth()->id() === $user->id) {
            return redirect()->route('users.index')->with('error', 'You cannot delete your own account');
        }

        $adminGroupId = UserGroup::where('name', 'Administrator')->value('id');
        if ($adminGroupId && (int) $user->user_group_id === (int) $adminGroupId) {
            return redirect()->route('users.index')
                ->with('error', 'Administrator accounts cannot be deleted. Change the user group first if you need to remove access.');
        }

        $userName = $user->name;
        $user->delete();

        ActivityLogger::log('deleted', 'User', (int) $id, $userName);

        return redirect()->route('users.index')->with('status','User deleted');
    }

    private function assignableGroups()
    {
        $limit = app(GrantLimit::class);

        return UserGroup::orderBy('name')->get()
            ->filter(fn (UserGroup $group) => $limit->groupWithin(auth()->user(), $group))
            ->values();
    }

    private function assertAssignable(int $groupId): void
    {
        if (! app(GrantLimit::class)->groupWithin(auth()->user(), $groupId)) {
            throw ValidationException::withMessages([
                'user_group_id' => 'That group holds rights your own group does not, so you cannot put anyone in it.',
            ]);
        }
    }

    private function refuseStronger(User $user)
    {
        if (app(GrantLimit::class)->groupWithin(auth()->user(), $user->user_group_id)) {
            return null;
        }

        return redirect()->route('users.index')
            ->with('error', $user->name . ' is in a group that holds rights your own group does not, so you cannot change this account.');
    }
}

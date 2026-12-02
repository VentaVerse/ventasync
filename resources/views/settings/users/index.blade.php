@php
    $list = route('users.index');
    $canManage = auth()->user()?->hasPermission('manage_settings/user') ?? false;
    $me = (int) auth()->id();
    $filtered = ($q ?? '') !== '';
    $total = $users->total();
    [, $maxUsers] = \App\Plans\Quota::standing('users');
    $planFull = \App\Plans\Quota::refusal('users') !== null;
    $hasAudit = Route::has('ext.audit.activity-log.index');
    $line = $maxUsers !== null
        ? number_format($total).' of '.number_format($maxUsers).' users on your plan.'
        : ($total === 1 ? '1 person can sign in.' : number_format($total).' people can sign in.');
@endphp
<x-settings.shell active="users" :line="$line" wide>
    @if ($canManage)
        <x-slot:actions>
            @if ($planFull)
                <x-ui.button variant="primary" icon="plus" disabled>New user</x-ui.button>
            @else
                <x-ui.button variant="primary" icon="plus" :href="route('users.create')">New user</x-ui.button>
            @endif
        </x-slot:actions>
    @endif

    @if ($total > 0 || $filtered)
        <div class="ltools">
            <form class="ltools__search" method="GET" action="{{ $list }}" role="search" aria-label="Users">
                <label class="lsearch">
                    <span class="sr-only">Search users</span>
                    <x-ui.icon name="search" />
                    <input class="input" type="search" name="q" value="{{ $q }}" placeholder="Name, username or email" maxlength="200">
                </label>
            </form>
            @if ($filtered && $total > 0)
                <x-ui.button variant="ghost" class="ltools__clear" :href="$list">Clear search</x-ui.button>
            @endif
        </div>
    @endif

    @if ($total === 0)
        <section class="sheet" aria-label="Users">
            @if ($filtered)
                <x-ui.empty icon="search" title="No users match this search" line="Try another name, username or email.">
                    <x-ui.button :href="$list">Clear search</x-ui.button>
                </x-ui.empty>
            @else
                <x-ui.empty icon="users" title="No users yet" line="Add the people who sign in, each in the group that fits their job.">
                    @if ($canManage && ! $planFull)
                        <x-ui.button variant="primary" icon="plus" :href="route('users.create')">New user</x-ui.button>
                    @endif
                </x-ui.empty>
            @endif
        </section>
    @else
        <x-ui.table caption="Users" class="table-users">
            <x-slot:head>
                <tr>
                    <th>Name</th>
                    <th class="hide-phone">Email</th>
                    <th class="hide-phone">Group</th>
                    <th class="col-status">Last sign-in</th>
                    <th class="col-menu"><span class="sr-only">Actions</span></th>
                </tr>
            </x-slot:head>
            @foreach ($users as $u)
                @php
                    $id = (int) $u->id;
                    $isAdmin = ($u->userGroup->name ?? '') === 'Administrator';
                    $isSelf = $me === $id;
                    $locked = \App\Support\Auth\AccountLock::isLocked($u);
                    $edit = route('users.edit', $id);
                @endphp
                <tr data-user="{{ $id }}">
                    <td class="who">
                        @if ($canManage)
                            <a class="rowlink" href="{{ $edit }}">{{ $u->name }}</a>
                        @else
                            {{ $u->name }}
                        @endif
                        <span class="who__sub">
                            <span class="mono">{{ $u->username }}</span>
                            @if ($isSelf)<span class="rowsub">You</span>@endif
                        </span>
                    </td>
                    <td class="hide-phone">{{ $u->email }}</td>
                    <td class="hide-phone">
                        @if ($u->userGroup)
                            <x-ui.badge :state="$isAdmin ? 'info' : 'neutral'">{{ $u->userGroup->name }}</x-ui.badge>
                        @else
                            <span class="note">No group</span>
                        @endif
                    </td>
                    <td class="col-status">
                        @if ($locked)
                            <x-ui.badge state="bad">Locked until {{ $u->locked_until->format('H:i') }}</x-ui.badge>
                        @elseif ($u->last_login_at)
                            <span class="mono">{{ $u->last_login_at->format('Y-m-d H:i') }}</span>
                        @else
                            <span class="note">Never</span>
                        @endif
                    </td>
                    <td class="col-menu">
                        @if ($canManage)
                            <x-ui.row-menu :label="'Actions for '.$u->name" :id="'user-menu-'.$id">
                                <x-ui.menu-item icon="pencil" :href="$edit">Edit</x-ui.menu-item>
                                @if ($locked)
                                    <form method="POST" action="{{ route('users.unlock', $id) }}">
                                        @csrf
                                        <x-ui.menu-item icon="lock" type="submit">Unlock</x-ui.menu-item>
                                    </form>
                                @endif
                                @if ($hasAudit)
                                    <x-ui.menu-item icon="history" :href="route('ext.audit.activity-log.index', ['user_id' => $id])">Activity log</x-ui.menu-item>
                                @endif
                                @unless ($isAdmin || $isSelf)
                                    <hr class="menu__sep">
                                    <form method="POST" action="{{ route('users.destroy', $id) }}" id="st-user-del-{{ $id }}">
                                        @csrf
                                        @method('DELETE')
                                        <x-ui.menu-item icon="trash" type="submit" danger
                                            :data-confirm="'Delete '.$u->name.'?'"
                                            data-confirm-text="Their sign-in stops working at once. This cannot be undone."
                                            data-confirm-label="Delete">Delete</x-ui.menu-item>
                                    </form>
                                @endunless
                            </x-ui.row-menu>
                        @endif
                    </td>
                </tr>
            @endforeach
        </x-ui.table>
        <x-ui.pager class="fixed-pager" :paginator="$users" :default="50" />
    @endif
</x-settings.shell>

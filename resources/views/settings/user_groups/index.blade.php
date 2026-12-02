@php
    $list = route('user_groups.index');
    $canManage = auth()->user()?->hasPermission('manage_settings/user_group') ?? false;
    $filtered = ($q ?? '') !== '';
    $total = $groups->total();
    $line = $filtered || $total === 0 ? null : ($total === 1 ? '1 group.' : number_format($total).' groups.').' A group decides what everyone in it may open and change.';
@endphp
<x-settings.shell active="user_groups" :line="$line" wide>
    @if ($canManage && ($total > 0 || $filtered))
        <x-slot:actions>
            <x-ui.button variant="primary" icon="plus" :href="route('user_groups.create')">New user group</x-ui.button>
        </x-slot:actions>
    @endif

    @if ($total > 0 || $filtered)
        <div class="ltools">
            <form class="ltools__search" method="GET" action="{{ $list }}" role="search" aria-label="User groups">
                <label class="lsearch">
                    <span class="sr-only">Search groups</span>
                    <x-ui.icon name="search" />
                    <input class="input" type="search" name="q" value="{{ $q }}" placeholder="Group name" maxlength="200">
                </label>
            </form>
            @if ($filtered && $total > 0)
                <x-ui.button variant="ghost" class="ltools__clear" :href="$list">Clear search</x-ui.button>
            @endif
        </div>
    @endif

    @if ($total === 0)
        <section class="sheet" aria-label="User groups">
            @if ($filtered)
                <x-ui.empty icon="search" title="No groups match this search" line="Try another name.">
                    <x-ui.button :href="$list">Clear search</x-ui.button>
                </x-ui.empty>
            @else
                <x-ui.empty icon="shield" title="No user groups yet" line="Make a group for each kind of job, then set what it may do.">
                    @if ($canManage)
                        <x-ui.button variant="primary" icon="plus" :href="route('user_groups.create')">New user group</x-ui.button>
                    @endif
                </x-ui.empty>
            @endif
        </section>
    @else
        <x-ui.table caption="User groups" class="table-user-groups">
            <x-slot:head>
                <tr>
                    <th>Group</th>
                    <th class="num col-count">Users</th>
                    <th class="num col-count hide-phone">Permissions</th>
                    <th class="col-menu"><span class="sr-only">Actions</span></th>
                </tr>
            </x-slot:head>
            @foreach ($groups as $g)
                @php
                    $id = (int) $g->id;
                    $isAdmin = strtolower((string) $g->name) === 'administrator';
                    $count = (int) ($members[$id] ?? 0);
                    $edit = route('user_groups.edit', $id);
                @endphp
                <tr data-group="{{ $id }}">
                    <td class="who">
                        <span class="who__line">
                            @if ($canManage)
                                <a class="rowlink" href="{{ $edit }}">{{ $g->name }}</a>
                            @else
                                {{ $g->name }}
                            @endif
                            @if ($isAdmin)<x-ui.badge state="info" data-full-access>Full access</x-ui.badge>@endif
                        </span>
                        @if ($isAdmin)
                            <span class="who__desc">Always keeps settings, users and user groups. Cannot be deleted.</span>
                        @endif
                    </td>
                    <td class="num">
                        @if ($count > 0)<span class="mono">{{ number_format($count) }}</span>@else<span class="mono ink-3">0</span>@endif
                    </td>
                    <td class="num hide-phone"><span class="mono">{{ number_format((int) $g->permissions_count) }}</span> <span class="mono ink-3">of {{ number_format($permissionTotal) }}</span></td>
                    <td class="col-menu">
                        @if ($canManage)
                            <x-ui.row-menu :label="'Actions for '.$g->name" :id="'group-menu-'.$id">
                                <x-ui.menu-item icon="pencil" :href="$edit">Edit</x-ui.menu-item>
                                <form method="POST" action="{{ route('user_groups.duplicate', $id) }}">
                                    @csrf
                                    <x-ui.menu-item icon="copy" type="submit">Duplicate</x-ui.menu-item>
                                </form>
                                @if (! $isAdmin && $count === 0)
                                    <hr class="menu__sep">
                                    <form method="POST" action="{{ route('user_groups.destroy', $id) }}">
                                        @csrf
                                        @method('DELETE')
                                        <x-ui.menu-item icon="trash" type="submit" danger
                                            :data-confirm="'Delete '.$g->name.'?'"
                                            data-confirm-text="This cannot be undone."
                                            data-confirm-label="Delete">Delete</x-ui.menu-item>
                                    </form>
                                @endif
                            </x-ui.row-menu>
                        @endif
                    </td>
                </tr>
            @endforeach
        </x-ui.table>
        <x-ui.pager class="fixed-pager" :paginator="$groups" :default="50" />
    @endif
</x-settings.shell>

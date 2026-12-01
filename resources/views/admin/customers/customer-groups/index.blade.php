{{-- The customer group list: search, then each group with its Default badge and description under
     its name, a count for each kind of thing that uses a group (left out on a phone; the group's
     page names them), the row menu and the pager. A kind no group on the page uses gets no column.
     New, make default and delete are offered only with customer-groups.edit. A delete or default
     change the writer refuses comes back with its own message above the list. --}}
@use('App\Support\Customers\Customers')
@php
    $list = Customers::url('customer-groups.index');
    $firstUse = $groups->total() === 0 && ! $filtered;
    $refusal = $errors->first('group') ?: ($errors->first('is_default') ?: null);
@endphp
<x-dynamic-component :component="config('customers.layout')" title="Customer groups" :header="true" :styles="['resources/css/pages/customers.css']">
    @if ($mayEdit && ! $firstUse)
        <x-slot:actions>
            <x-ui.button variant="primary" icon="plus" :href="Customers::url('customer-groups.create')">New customer group</x-ui.button>
        </x-slot:actions>
    @endif
    @if ($refusal !== null)
        <x-slot:banners>
            <x-ui.banner state="bad" data-refusal><strong>{{ $refusal }}</strong></x-ui.banner>
        </x-slot:banners>
    @endif

    @unless ($firstUse)
        <div class="ltools">
            <form class="ltools__search ltools__search--wide" method="GET" action="{{ $list }}" role="search" aria-label="Customer groups">
                <x-ui.page-size-kept :default="$perPage" />
                <label class="lsearch">
                    <span class="sr-only">Search customer groups</span>
                    <x-ui.icon name="search" />
                    <input class="input" type="search" name="q" value="{{ $search }}" placeholder="Group name" maxlength="200">
                </label>
            </form>
            @if ($filtered && $groups->total() > 0)
                <x-ui.button variant="ghost" class="ltools__clear" :href="$list">Clear search</x-ui.button>
            @endif
        </div>
    @endunless

    @if ($groups->total() === 0)
        <section class="sheet" aria-label="Customer groups">
            @if ($filtered)
                <x-ui.empty icon="search" title="No customer groups match this search" line="Try another name.">
                    <x-ui.button :href="$list">Clear search</x-ui.button>
                </x-ui.empty>
            @else
                <x-ui.empty icon="users" title="No customer groups yet" line="A customer group is a set of buyers that can have its own prices.">
                    @if ($mayEdit)
                        <x-ui.button variant="primary" icon="plus" :href="Customers::url('customer-groups.create')">New customer group</x-ui.button>
                    @endif
                </x-ui.empty>
            @endif
        </section>
    @else
        <x-ui.table caption="Customer groups" class="table-groups">
            <x-slot:head>
                <tr>
                    <th>Group</th>
                    @foreach ($kinds as $kind => [, $many])
                        <th class="num col-count hide-phone" data-use-head="{{ $kind }}">{{ ucfirst($many) }}</th>
                    @endforeach
                    <th class="col-menu"><span class="sr-only">Actions</span></th>
                </tr>
            </x-slot:head>
            @foreach ($groups as $group)
                @php
                    $id = (int) $group->getKey();
                    $edit = Customers::url('customer-groups.edit', $id);
                @endphp
                <tr data-group="{{ $id }}">
                    <td class="who">
                        <span class="who__line">
                            <a class="rowlink" href="{{ $edit }}">{{ $group->name }}</a>
                            @if ($group->is_default)<x-ui.badge state="info" data-default>Default</x-ui.badge>@endif
                        </span>
                        @if (filled($group->description))
                            <span class="who__desc">{{ \Illuminate\Support\Str::limit((string) $group->description, 160) }}</span>
                        @endif
                    </td>
                    @foreach ($kinds as $kind => $nouns)
                        <td class="num hide-phone"><span class="mono" data-use="{{ $kind }}">{{ number_format((int) ($usage[$id][$kind] ?? 0)) }}</span></td>
                    @endforeach
                    <td class="col-menu">
                        <x-ui.row-menu :label="'Actions for '.$group->name" :id="'group-menu-'.$id">
                            <x-ui.menu-item :icon="$mayEdit ? 'pencil' : 'eye'" :href="$edit">{{ $mayEdit ? 'Edit' : 'View' }}</x-ui.menu-item>
                            @if ($mayEdit && ! $group->is_default)
                                <form method="POST" action="{{ Customers::url('customer-groups.default', $id) }}">
                                    @csrf
                                    <x-ui.menu-item icon="check-circle" type="submit">Make default</x-ui.menu-item>
                                </form>
                                <hr class="menu__sep">
                                <form method="POST" action="{{ Customers::url('customer-groups.destroy', $id) }}">
                                    @csrf
                                    @method('DELETE')
                                    <x-ui.menu-item icon="trash" type="submit" danger
                                        :data-confirm="'Delete '.$group->name.'?'"
                                        data-confirm-text="A group that anything still uses cannot be deleted."
                                        data-confirm-label="Delete">Delete</x-ui.menu-item>
                                </form>
                            @endif
                        </x-ui.row-menu>
                    </td>
                </tr>
            @endforeach
        </x-ui.table>
        <x-ui.pager :paginator="$groups" :default="$perPage" />
    @endif
</x-dynamic-component>

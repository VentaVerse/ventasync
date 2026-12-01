{{-- The customer list: search by name, email or telephone, the group and enabled filters, the
     table with each row's menu, and the pager. On a phone the email moves under the name and the
     group and date step aside. New and Delete are offered only with customers.edit. A delete the
     writer refuses comes back with its own message above the list. --}}
@use('App\Support\Customers\Customers')
@use('App\Support\Customers\Http\CustomerPagesController')
@php
    $list = Customers::url('customers.index');
    $firstUse = $customers->total() === 0 && ! $filtered;
    $mayCreate = $mayEdit && Customers::hasRoute('customers.create');
    $refusal = $errors->first('customer') ?: null;
@endphp
<x-dynamic-component :component="config('customers.layout')" title="Customers" :header="true" :styles="['resources/css/pages/customers.css']">
    @if ($mayCreate && ! $firstUse)
        <x-slot:actions>
            <x-ui.button variant="primary" icon="plus" :href="Customers::url('customers.create')">New customer</x-ui.button>
        </x-slot:actions>
    @endif
    @if ($refusal !== null)
        <x-slot:banners>
            <x-ui.banner state="bad" data-refusal><strong>{{ $refusal }}</strong></x-ui.banner>
        </x-slot:banners>
    @endif

    @unless ($firstUse)
        <div class="ltools">
            <form class="ltools__search ltools__search--wide" method="GET" action="{{ $list }}" role="search" aria-label="Customers">
                <x-ui.page-size-kept :default="$perPage" />
                <label class="lsearch">
                    <span class="sr-only">Search customers</span>
                    <x-ui.icon name="search" />
                    <input class="input" type="search" name="q" value="{{ $search }}" placeholder="Name, email or phone" maxlength="200">
                </label>
                <label class="lfilter">
                    <span class="sr-only">Group</span>
                    <select class="select" name="group" data-list-filter="group">
                        <option value="">Every group</option>
                        <option value="{{ CustomerPagesController::NO_GROUP }}" @selected($group === CustomerPagesController::NO_GROUP)>No group</option>
                        @foreach ($groupNames as $id => $name)
                            <option value="{{ $id }}" @selected($group === (string) $id)>{{ $name }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="lfilter">
                    <span class="sr-only">Enabled</span>
                    <select class="select" name="enabled" data-list-filter="enabled">
                        <option value="">Any</option>
                        <option value="1" @selected($enabled === '1')>Enabled</option>
                        <option value="0" @selected($enabled === '0')>Disabled</option>
                    </select>
                </label>
                <x-ui.button type="submit">Filter</x-ui.button>
            </form>
            {{-- With no rows the empty state offers Clear filters instead. --}}
            @if ($filtered && $customers->total() > 0)
                <x-ui.button variant="ghost" class="ltools__clear" :href="$list">Clear filters</x-ui.button>
            @endif
        </div>
    @endunless

    @if ($customers->total() === 0)
        <section class="sheet" aria-label="Customers">
            @if ($filtered)
                <x-ui.empty icon="search" title="No matches" line="Try another name or fewer filters.">
                    <x-ui.button :href="$list">Clear filters</x-ui.button>
                </x-ui.empty>
            @else
                <x-ui.empty icon="users" title="No customers" line="Customers who sign up in the store, and the ones you add, show here.">
                    @if ($mayCreate)
                        <x-ui.button variant="primary" icon="plus" :href="Customers::url('customers.create')">New customer</x-ui.button>
                    @endif
                </x-ui.empty>
            @endif
        </section>
    @else
        <x-ui.table caption="Customers" class="table-customers">
            <x-slot:head>
                <tr>
                    <th>Name</th>
                    <th class="hide-phone">Email</th>
                    <th class="hide-phone">Group</th>
                    <th class="num">Orders</th>
                    <th class="hide-phone col-added">Added</th>
                    <th class="col-menu"><span class="sr-only">Actions</span></th>
                </tr>
            </x-slot:head>
            @foreach ($customers as $customer)
                @php
                    $id = (int) $customer->getKey();
                    $name = trim($customer->first_name.' '.$customer->last_name);
                    $edit = Customers::url('customers.edit', $id);
                @endphp
                <tr data-customer="{{ $id }}">
                    <td>
                        <a class="rowlink" href="{{ $edit }}">{{ $name }}</a>
                        @unless ($customer->enabled)
                            <x-ui.badge data-disabled>Disabled</x-ui.badge>
                        @endunless
                        @if (filled($customer->email))
                            <span class="rowsub rowsub--phone">{{ $customer->email }}</span>
                        @endif
                    </td>
                    <td class="hide-phone">{{ $customer->email }}</td>
                    <td class="hide-phone">{{ $customer->customer_group_id === null ? '' : ($groupNames[$customer->customer_group_id] ?? '') }}</td>
                    <td class="num"><span class="mono">{{ number_format((int) $customer->orders_count) }}</span></td>
                    <td class="hide-phone col-added"><span class="mono">{{ $customer->created_at?->format('Y-m-d') }}</span></td>
                    <td class="col-menu">
                        <x-ui.row-menu :label="'Actions for '.$name" :id="'customer-menu-'.$id">
                            <x-ui.menu-item :icon="$mayEdit ? 'pencil' : 'eye'" :href="$edit">{{ $mayEdit ? 'Edit' : 'View' }}</x-ui.menu-item>
                            @if ($mayEdit)
                                <hr class="menu__sep">
                                <form method="POST" action="{{ Customers::url('customers.destroy', $id) }}">
                                    @csrf
                                    @method('DELETE')
                                    <x-ui.menu-item icon="trash" type="submit" danger
                                        :data-confirm="'Delete '.$name.'?'"
                                        data-confirm-text="This cannot be undone. Their addresses go with them; their orders stay."
                                        data-confirm-label="Delete">Delete</x-ui.menu-item>
                                </form>
                            @endif
                        </x-ui.row-menu>
                    </td>
                </tr>
            @endforeach
        </x-ui.table>
        <x-ui.pager :paginator="$customers" :default="$perPage" />
    @endif
</x-dynamic-component>

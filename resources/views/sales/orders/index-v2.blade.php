{{-- The order list in the kit's shape: search, then the status filter and VentaSync's source
     filter, the table with each row's menu, and the pager. No email or telephone. Under the
     order number sits the store's own order number; the Store column names where it came from. --}}
@php
    $list = route('orders.index');
    $user = auth()->user();
    $mayManage = $user?->hasPermission('manage_sales/order') ?? false;
    $ordersFull = \App\Plans\Quota::refusal('orders_month');
    $filtered = $q !== '' || $statusId > 0 || $source !== '';
    $total = $orders->total();
    $firstUse = $total === 0 && ! $filtered;
    $bulkForm = 'orders-bulk';
    $line = $filtered || $total === 0 ? null : ($total === 1 ? '1 order.' : number_format($total).' orders.');
    $states = ['success' => 'good', 'warning' => 'warn', 'info' => 'info', 'danger' => 'bad', 'neutral' => 'neutral'];
    $sortUrl = fn (string $col) => route('orders.index', array_merge(
        request()->except('sort', 'dir', 'page'),
        ['sort' => $col, 'dir' => ($sort === $col && $dir === 'asc') ? 'desc' : 'asc']
    ));
    $sortMark = fn (string $col) => $sort === $col ? ($dir === 'asc' ? 'ascending' : 'descending') : null;
@endphp
<x-blotter.page title="Orders" :header="true" :line="$line" :legacy-confirm="false" :band="false">
    @if ($mayManage)
        <x-slot:actions>
            @if ($ordersFull)
                <x-ui.button variant="primary" icon="plus" disabled>New order</x-ui.button>
            @else
                <x-ui.button variant="primary" icon="plus" :href="route('orders.create')">New order</x-ui.button>
            @endif
        </x-slot:actions>
    @endif
    @if ($ordersFull)
        <x-slot:banners>
            <x-ui.banner state="bad" data-quota-full>{{ $ordersFull }} This month's are used up, so new orders, channel orders included, are not taken in until the 1st.</x-ui.banner>
        </x-slot:banners>
    @endif

    @unless ($firstUse)
        <div class="ltools">
            <form class="ltools__search ltools__search--wide" method="GET" action="{{ $list }}" role="search" aria-label="Orders" id="orders-filter">
                <label class="lsearch">
                    <span class="sr-only">Search orders</span>
                    <x-ui.icon name="search" />
                    <input class="input" type="search" name="q" value="{{ $q }}" placeholder="Number, customer, product or tracking" maxlength="200">
                </label>
                <label class="lfilter">
                    <span class="sr-only">Status</span>
                    <select class="select" name="status">
                        <option value="0">Every status</option>
                        @foreach ($statuses as $s)
                            <option value="{{ $s->order_status_id }}" @selected($statusId === (int) $s->order_status_id)>{{ $s->name }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="lfilter">
                    <span class="sr-only">Source</span>
                    <select class="select" name="source">
                        <option value="">Every source</option>
                        <option value="manual" @selected($source === 'manual')>Manual</option>
                        @foreach ($sourceOptions as $opt)
                            <option value="{{ $opt['value'] }}" @selected($source === $opt['value'])>{{ $opt['label'] }}</option>
                        @endforeach
                    </select>
                </label>
                <input type="hidden" name="sort" value="{{ $sort }}">
                <input type="hidden" name="dir" value="{{ $dir }}">
                <x-ui.button type="submit">Filter</x-ui.button>
            </form>
            @if ($filtered && $total > 0)
                <x-ui.button variant="ghost" class="ltools__clear" :href="$list">Clear filters</x-ui.button>
            @endif
        </div>
    @endunless

    @if ($total === 0)
        <section class="sheet" aria-label="Orders">
            <x-ui.empty icon="receipt" title="No orders" :line="$filtered ? 'Nothing matches these filters.' : 'Orders you add or take in from a store are listed here.'">
                @if ($filtered)
                    <x-ui.button :href="$list">Clear filters</x-ui.button>
                @elseif ($mayManage && ! $ordersFull)
                    <x-ui.button variant="primary" icon="plus" :href="route('orders.create')">New order</x-ui.button>
                @endif
            </x-ui.empty>
        </section>
    @else
        @if ($mayManage)
            <form id="{{ $bulkForm }}" method="POST" action="{{ route('orders.bulk') }}">@csrf</form>
        @endif
        <x-ui.table caption="Orders" class="table-orders">
            @if ($mayManage)
                <x-slot:bulk>
                    <x-ui.bulk-bar>
                        <x-ui.button size="row" variant="danger" type="submit" :form="$bulkForm"
                            data-confirm="Delete the selected orders?"
                            data-confirm-text="Stock each order took is put back. This cannot be undone."
                            data-confirm-label="Delete">Delete</x-ui.button>
                    </x-ui.bulk-bar>
                </x-slot:bulk>
            @endif
            <x-slot:head>
                <tr>
                    @if ($mayManage)
                        <th class="col-check"><label class="checkcell"><x-ui.checkbox bare label="Select every order on this page" data-all-check /></label></th>
                    @endif
                    <th @if ($sortMark('order_id')) aria-sort="{{ $sortMark('order_id') }}" @endif><a class="osort" href="{{ $sortUrl('order_id') }}">Order @if ($sortMark('order_id'))<x-ui.icon :name="$dir === 'asc' ? 'arrow-up' : 'arrow-down'" />@endif</a></th>
                    <th @if ($sortMark('firstname')) aria-sort="{{ $sortMark('firstname') }}" @endif><a class="osort" href="{{ $sortUrl('firstname') }}">Customer @if ($sortMark('firstname'))<x-ui.icon :name="$dir === 'asc' ? 'arrow-up' : 'arrow-down'" />@endif</a></th>
                    <th class="hide-phone" @if ($sortMark('date_added')) aria-sort="{{ $sortMark('date_added') }}" @endif><a class="osort" href="{{ $sortUrl('date_added') }}">Placed @if ($sortMark('date_added'))<x-ui.icon :name="$dir === 'asc' ? 'arrow-up' : 'arrow-down'" />@endif</a></th>
                    <th class="hide-phone">Store</th>
                    <th class="num" @if ($sortMark('total')) aria-sort="{{ $sortMark('total') }}" @endif><a class="osort" href="{{ $sortUrl('total') }}">Total @if ($sortMark('total'))<x-ui.icon :name="$dir === 'asc' ? 'arrow-up' : 'arrow-down'" />@endif</a></th>
                    <th class="col-status">Status</th>
                    <th class="col-menu"><span class="sr-only">Actions</span></th>
                </tr>
            </x-slot:head>
            @foreach ($orders as $o)
                @php
                    $id = (int) $o->order_id;
                    $src = trim((string) $o->channel);
                    $chanKey = $src === '' ? '' : strtok($src, ':');
                    $chanOpt = $src === '' ? null : ($sourceLabelsMap[$src] ?? null);
                    $chanWord = $chanOpt['channel'] ?? ($chanOpt['label'] ?? ucfirst((string) $chanKey));
                    $storeLabel = $src === '' ? 'Manual'
                        : (trim((string) ($o->store_name ?? '')) !== ''
                            ? \App\Support\StoreLabel::of($chanWord, (string) $o->store_name)
                            : ($chanOpt['label'] ?? $chanWord));
                    $statusName = $o->status->name ?? null;
                    $customer = trim($o->firstname.' '.$o->lastname) ?: 'Guest';
                    $ref = trim((string) $o->channel_order_id);
                @endphp
                <tr data-order="{{ $id }}">
                    @if ($mayManage)
                        <td class="col-check"><label class="checkcell"><x-ui.checkbox bare :label="'Select order #'.$id" name="ids[]" :value="$id" :form="$bulkForm" data-row-check /></label></td>
                    @endif
                    <td>
                        <a class="rowlink mono" href="{{ route('orders.show', $id) }}">#{{ $id }}</a>
                        <span class="orow__sub">@if ($ref !== '')<span class="mono">{{ $ref }}</span>@else<span>Manual</span>@endif</span>
                    </td>
                    <td class="orow__who">{{ $customer }}</td>
                    <td class="hide-phone"><span class="mono">{{ \Illuminate\Support\Carbon::parse($o->date_added)->format('Y-m-d H:i') }}</span></td>
                    <td class="hide-phone orow__store">{{ $storeLabel }}</td>
                    <td class="num"><span class="mono"><x-money :php="(float) $o->total" :foreign="$o->foreign_total" :foreign-code="$o->currency_code" /></span></td>
                    <td class="col-status">
                        @if ($statusName !== null)
                            <x-ui.badge :state="$states[\App\Support\OrderStatusTone::for($statusName)] ?? 'neutral'">{{ $statusName }}</x-ui.badge>
                        @endif
                    </td>
                    <td class="col-menu">
                        <x-ui.row-menu :label="'Actions for order #'.$id" :id="'order-menu-'.$id">
                            <x-ui.menu-item icon="eye" :href="route('orders.show', $id)">View</x-ui.menu-item>
                            @if ($mayManage)
                                <x-ui.menu-item icon="pencil" :href="route('orders.edit', $id)">Edit</x-ui.menu-item>
                                <hr class="menu__sep">
                                <form method="POST" action="{{ route('orders.destroy', $id) }}">
                                    @csrf
                                    @method('DELETE')
                                    <x-ui.menu-item icon="trash" type="submit" danger
                                        :data-confirm="'Delete order #'.$id.'?'"
                                        data-confirm-text="Stock the order took is put back. This cannot be undone."
                                        data-confirm-label="Delete">Delete</x-ui.menu-item>
                                </form>
                            @endif
                        </x-ui.row-menu>
                    </td>
                </tr>
            @endforeach
        </x-ui.table>
        <x-ui.pager class="orders-pager" :paginator="$orders" :default="50" />
    @endif
</x-blotter.page>

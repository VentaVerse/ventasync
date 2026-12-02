@php
    $list = route('order_statuses.index');
    $canManage = auth()->user()?->hasPermission('manage_settings/order_status') ?? false;
    $filtered = ($q ?? '') !== '';
    $total = $statuses->total();
    $bulkForm = 'st-os-bulk-form';
    $line = 'Each channel maps its own statuses onto these in its settings.';
    $tones = ['success' => ['good', 'Done'], 'warning' => ['warn', 'Attention'], 'info' => ['info', 'In progress'], 'danger' => ['bad', 'Stopped'], 'neutral' => ['neutral', 'None']];
@endphp
<x-settings.shell active="order_statuses" :line="$line" wide>
    @if ($canManage)
        <x-slot:actions>
            <x-ui.button variant="primary" icon="plus" :href="route('order_statuses.create')">New status</x-ui.button>
        </x-slot:actions>
    @endif

    @if ($total > 0 || $filtered)
        <div class="ltools">
            <form class="ltools__search" method="GET" action="{{ $list }}" role="search" aria-label="Order statuses">
                <label class="lsearch">
                    <span class="sr-only">Search order statuses</span>
                    <x-ui.icon name="search" />
                    <input class="input" type="search" name="q" value="{{ $q }}" placeholder="Status name" maxlength="200">
                </label>
            </form>
            @if ($filtered && $total > 0)
                <x-ui.button variant="ghost" class="ltools__clear" :href="$list">Clear search</x-ui.button>
            @endif
        </div>
    @endif

    @if ($total === 0)
        <section class="sheet" aria-label="Order statuses">
            @if ($filtered)
                <x-ui.empty icon="search" title="No statuses match this search" line="Try another name.">
                    <x-ui.button :href="$list">Clear search</x-ui.button>
                </x-ui.empty>
            @else
                <x-ui.empty icon="receipt" title="No order statuses yet" line="Add the statuses your orders move through, and which ones take stock and count as revenue.">
                    @if ($canManage)
                        <x-ui.button variant="primary" icon="plus" :href="route('order_statuses.create')">New status</x-ui.button>
                    @endif
                </x-ui.empty>
            @endif
        </section>
    @else
        @if ($canManage)
            <form id="{{ $bulkForm }}" method="POST" action="{{ route('order_statuses.bulk') }}">@csrf</form>
        @endif
        <x-ui.table caption="Order statuses" class="table-order-statuses">
            @if ($canManage)
                <x-slot:bulk>
                    <x-ui.bulk-bar>
                        <x-ui.button size="row" variant="danger" type="submit" :form="$bulkForm"
                            data-confirm="Delete the selected statuses?"
                            data-confirm-text="An order still on one keeps its number but loses the name. This cannot be undone."
                            data-confirm-label="Delete">Delete</x-ui.button>
                    </x-ui.bulk-bar>
                </x-slot:bulk>
            @endif
            <x-slot:head>
                <tr>
                    @if ($canManage)
                        <th class="col-check"><label class="checkcell"><x-ui.checkbox bare label="Select every status on this page" data-all-check /></label></th>
                    @endif
                    <th>Status</th>
                    <th class="col-flag">Subtract stock <button type="button" class="help" data-tip="Stock comes off the product when an order reaches this status." aria-label="About Subtract stock: stock comes off the product when an order reaches this status.">?</button></th>
                    <th class="col-flag hide-phone">Counts as revenue <button type="button" class="help" data-tip="Orders at this status count in sales totals and reports." aria-label="About Counts as revenue: orders at this status count in sales totals and reports.">?</button></th>
                    <th class="col-tone hide-phone">Tone <button type="button" class="help" data-tip="The color this status takes on orders, set by its name: Attention, In progress, Done or Stopped." aria-label="About Tone: the color this status takes on orders, set by its name.">?</button></th>
                    <th class="col-menu"><span class="sr-only">Actions</span></th>
                </tr>
            </x-slot:head>
            @foreach ($statuses as $s)
                @php
                    $id = (int) $s->order_status_id;
                    $edit = route('order_statuses.edit', $id);
                    [$toneState, $toneLabel] = $tones[\App\Support\OrderStatusTone::for($s->name)] ?? $tones['neutral'];
                @endphp
                <tr data-status="{{ $id }}">
                    @if ($canManage)
                        <td class="col-check"><label class="checkcell"><x-ui.checkbox bare :label="'Select '.$s->name" name="ids[]" :value="$id" :form="$bulkForm" data-row-check /></label></td>
                    @endif
                    <td>
                        @if ($canManage)
                            <a class="rowlink" href="{{ $edit }}">{{ $s->name }}</a>
                        @else
                            {{ $s->name }}
                        @endif
                        <span class="rowsub mono">ID {{ $id }}</span>
                    </td>
                    <td class="col-flag"><x-ui.badge :state="$s->subtract_stock ? 'good' : 'neutral'">{{ $s->subtract_stock ? 'Yes' : 'No' }}</x-ui.badge></td>
                    <td class="col-flag hide-phone"><x-ui.badge :state="$s->add_revenue ? 'good' : 'neutral'">{{ $s->add_revenue ? 'Yes' : 'No' }}</x-ui.badge></td>
                    <td class="col-tone hide-phone"><x-ui.badge :state="$toneState">{{ $toneLabel }}</x-ui.badge></td>
                    <td class="col-menu">
                        @if ($canManage)
                            <x-ui.row-menu :label="'Actions for '.$s->name" :id="'status-menu-'.$id">
                                <x-ui.menu-item icon="pencil" :href="$edit">Edit</x-ui.menu-item>
                                <hr class="menu__sep">
                                <form method="POST" action="{{ route('order_statuses.destroy', $id) }}">
                                    @csrf
                                    @method('DELETE')
                                    <x-ui.menu-item icon="trash" type="submit" danger
                                        :data-confirm="'Delete '.$s->name.'?'"
                                        data-confirm-text="Orders on it keep their history, and a channel that maps a status onto it stops finding a name. This cannot be undone."
                                        data-confirm-label="Delete">Delete</x-ui.menu-item>
                                </form>
                            </x-ui.row-menu>
                        @endif
                    </td>
                </tr>
            @endforeach
        </x-ui.table>
        <x-ui.pager class="fixed-pager" :paginator="$statuses" :default="50" />
    @endif
</x-settings.shell>

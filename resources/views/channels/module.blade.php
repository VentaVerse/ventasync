@php
    $user = auth()->user();
    $allowed = fn ($item) => ! $item->permission || ($user && $user->hasPermission($item->permission));
    $visibleMenu = collect($card->menu)->filter($allowed)->values();
    $stores = collect($card->stores);
    $pending = $stores->filter(fn ($s) => ($s->status ?? 'active') === 'setup_pending')->count();
    $line = $stores->isEmpty()
        ? $card->tagline
        : number_format($stores->count()) . ' ' . \Illuminate\Support\Str::plural('store', $stores->count()) . ' connected' . ($pending > 0 ? ', ' . number_format($pending) . ' still needing setup' : '') . '.';
@endphp
<x-blotter.page :title="$card->name" :header="true" :line="$line" :legacy-confirm="false" :band="false" :trail="[['Channels', route('channels.index')]]">
    @if($visibleMenu->isNotEmpty())
        <x-slot:actions>
            @foreach($visibleMenu as $item)
                <x-ui.button :href="route($item->routeName, $item->routeParams)">{{ $item->label }}</x-ui.button>
            @endforeach
        </x-slot:actions>
    @endif

    @if($stores->isEmpty())
        <section class="sheet" aria-label="{{ $card->name }} stores">
            <x-ui.empty icon="plug" title="No stores connected"
                :line="$card->addStore
                    ? 'Nobody has connected a ' . $card->name . ' store yet. Add store on the Channels page connects the first one.'
                    : 'Nobody has connected a ' . $card->name . ' store yet.'">
                @if($card->addStore)
                    <x-ui.button :href="route('channels.index')">Channels</x-ui.button>
                @endif
            </x-ui.empty>
        </section>
    @else
        <x-ui.table :caption="$card->name.' stores'" class="ch-module">
            <x-slot:head>
                <tr>
                    <th>Store</th>
                    <th class="col-status">State</th>
                    <th class="col-menu"><span class="sr-only">Actions</span></th>
                </tr>
            </x-slot:head>
            @foreach($stores as $store)
                @php
                    $storeMenu = collect($store->menu)->filter($allowed)->values();
                    $isPending = ($store->status ?? 'active') === 'setup_pending';
                    $first = $storeMenu->first();
                @endphp
                <tr>
                    <td data-label="Store">
                        @if($first)
                            <a class="rowlink" href="{{ route($first->routeName, $first->routeParams) }}">{{ $store->label }}</a>
                        @else
                            {{ $store->label }}
                        @endif
                    </td>
                    <td class="col-status" data-label="State">
                        <x-ui.badge :state="$isPending ? 'warn' : 'good'">{{ $isPending ? 'Setup pending' : 'Connected' }}</x-ui.badge>
                    </td>
                    <td class="col-menu">
                        @if($storeMenu->isNotEmpty())
                            <x-ui.row-menu :label="$store->label.' actions'" :id="'store-menu-'.$loop->index">
                                @foreach($storeMenu as $item)
                                    <x-ui.menu-item :href="route($item->routeName, $item->routeParams)">{{ $item->label }}</x-ui.menu-item>
                                @endforeach
                            </x-ui.row-menu>
                        @endif
                    </td>
                </tr>
            @endforeach
        </x-ui.table>
    @endif
</x-blotter.page>

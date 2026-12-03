@php
    $states = ['success' => 'good', 'warning' => 'warn', 'danger' => 'bad', 'info' => 'info', 'neutral' => 'neutral'];
    $count = count($channels);
    $line = $count === 0 ? null : ($count === 1 ? '1 store, connection health across every sales channel.' : number_format($count).' stores, connection health across every sales channel.');
@endphp
<x-blotter.page title="Channels" :header="true" :line="$line ?? 'Connection health across every sales channel.'" :legacy-confirm="false" :band="false">
    @if(!empty($addable) && $channels !== [])
        <x-slot:actions>
            <x-ui.button variant="primary" icon="plus" data-add-store-open data-open="add-store-modal">Add store</x-ui.button>
        </x-slot:actions>
    @endif

    @if(empty($channels))
        <section class="sheet" aria-label="Channels">
            <x-ui.empty icon="plug" title="No stores yet"
                :line="! empty($addable)
                    ? 'Press Add store to connect the first one. A channel appears here once it has a store.'
                    : 'Enable a channel on the Extensions page, then add its first store here.'">
                @if(!empty($addable))
                    <x-ui.button variant="primary" icon="plus" data-add-store-open data-open="add-store-modal">Add store</x-ui.button>
                @endif
            </x-ui.empty>
        </section>
    @else
        <x-ui.table caption="Stores" phone="cards" class="ch-board">
            <x-slot:head>
                <tr>
                    <th>Store</th>
                    <th class="col-status">State</th>
                    <th class="hide-phone">Last sync</th>
                    <th class="hide-phone">Token</th>
                    <th class="num hide-phone">Errors, 24h</th>
                    <th class="col-menu"><span class="sr-only">Actions</span></th>
                </tr>
            </x-slot:head>
            @foreach($channels as $c)
                @php
                    $cId = strtok((string) $c['key'], ':');
                    $cMark = \App\Extensions\ExtensionImages::has(strtok((string) $c['key'], ':'), 'logo.png');
                    $badge = \App\Support\ChannelWorkspace::badge($c['state'], $c['stateReason'] ?? null);
                    $cName = $c['store'] ? \App\Support\StoreLabel::of($c['label'], $c['store']) : $c['label'];
                @endphp
                <tr data-channel-card="{{ $c['key'] }}">
                    <td data-label="Store">
                        <span class="ch-board__store">
                            @if($cMark)
                                <span class="store__mark ch-board__mark" aria-hidden="true"><img src="{{ \App\Extensions\ExtensionImages::url($cId, 'logo.png') }}" alt=""></span>
                            @else
                                <span class="store__mark" aria-hidden="true">{{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($c['label'], 0, 1)) }}</span>
                            @endif
                            <span>
                                <a class="rowlink" href="{{ $c['enterUrl'] }}">{{ $c['store'] ?: $c['label'] }}</a>
                                <span class="rowsub ch-board__channel">{{ $c['label'] }}</span>
                            </span>
                        </span>
                    </td>
                    <td class="col-status" data-label="State"><x-ui.badge :state="$states[$badge['tone']] ?? 'neutral'">{{ $badge['label'] }}</x-ui.badge></td>
                    <td class="hide-phone" data-label="Last sync">
                        @if($c['lastSync'] !== null)<span class="mono">{{ $c['lastSync'] }}</span>@else<span class="ink-3">not tracked</span>@endif
                    </td>
                    <td class="hide-phone" data-label="Token">
                        @if($c['tokenExpiry'] !== null)
                            <span @class(['mono', 'ch-board__expired' => $c['tokenExpired'] ?? false])>{{ ($c['tokenExpired'] ?? false) ? 'Token expired' : 'Token expires' }} {{ $c['tokenExpiry'] }}</span>
                        @else
                            <span class="ink-3">not tracked</span>
                        @endif
                    </td>
                    <td class="num hide-phone" data-label="Errors, 24h">
                        @if($c['errors24h'] !== null)<span @class(['mono', 'ch-board__errors' => $c['errors24h'] > 0])>{{ number_format($c['errors24h']) }}</span>@else<span class="ink-3">not tracked</span>@endif
                    </td>
                    <td class="col-menu">
                        <x-ui.row-menu :label="'Actions for '.$cName" :id="'board-menu-'.$loop->index">
                            <x-ui.menu-item icon="chevron-right" :href="$c['enterUrl']">Open</x-ui.menu-item>
                            @if($c['productsUrl'] ?? null)
                                <x-ui.menu-item icon="box" :href="$c['productsUrl']">Products</x-ui.menu-item>
                            @endif
                            @if($c['actionUrl'])
                                <x-ui.menu-item icon="receipt" :href="$c['actionUrl']">{{ $c['actionLabel'] }}</x-ui.menu-item>
                            @endif
                        </x-ui.row-menu>
                    </td>
                </tr>
            @endforeach
        </x-ui.table>
    @endif

    @if(!empty($addable))
        @include('channels._add-store-modal')
    @endif
</x-blotter.page>

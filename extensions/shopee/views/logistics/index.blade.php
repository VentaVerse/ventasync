@php
    $canManageShopee = auth()->user()?->hasPermission('manage_shopee/logistics') ?? false;

    $enabledCount = $channels->filter(fn ($c) => $c->enabled || $c->force_enable)->count();
    $line = $channels->count() === 0
        ? 'No couriers cached yet.'
        : number_format($channels->count()) . ' ' . ($channels->count() === 1 ? 'courier' : 'couriers') . ' on file, ' . number_format($enabledCount) . ' switched on for this shop.';
@endphp
<x-channel.page title="Logistics" :line="$line">
    @if($canManageShopee)
        <x-slot:actions>
            <form method="POST" action="{{ route('ext.shopee.logistics.fetch') }}">
                @csrf
                <x-ui.button type="submit" variant="primary" icon="history"
                    title="Reads the courier list Shopee has switched on for your shop. Presets pick their couriers from this list, so refresh it after changing anything in Seller Centre.">Fetch couriers</x-ui.button>
            </form>
        </x-slot:actions>
    @endif

    @if($channels->count() === 0)
        <section class="sheet" aria-label="Couriers">
            <x-ui.empty icon="truck" title="No couriers here"
                :line="$canManageShopee
                    ? 'Nothing has been cached yet. Click Fetch couriers to read the list from Shopee.'
                    : 'Nothing has been cached yet. Someone with the manage tier needs to read the list from Shopee.'" />
        </section>
    @else
        <x-ui.table caption="Couriers" :rows="false" phone="cards" class="ch-cats ch-couriers">
            <x-slot:head>
                <tr>
                    <th class="ch-cats__id">Channel ID</th>
                    <th>Courier</th>
                    <th class="ch-couriers__stat">Status</th>
                    <th class="ch-couriers__flag">Cash on delivery</th>
                    <th>Weight limit</th>
                    <th>Size limit</th>
                    <th class="ch-couriers__flag">Pre-order</th>
                </tr>
            </x-slot:head>
            @foreach($channels as $ch)
                @php
                    $wl = $ch->weight_limit;
                    $dim = $ch->item_max_dimension;
                    $hasWeight = !empty($wl) && ($wl['item_max_weight'] ?? 0) > 0;
                    $hasDim = !empty($dim) && ($dim['length'] ?? 0) > 0;

                    if ($ch->force_enable) {
                        $statusState = 'info';
                        $statusLabel = 'Always on';
                    } elseif ($ch->enabled) {
                        $statusState = 'good';
                        $statusLabel = 'Enabled';
                    } else {
                        $statusState = 'neutral';
                        $statusLabel = 'Disabled';
                    }
                @endphp
                <tr>
                    <td class="ch-cats__id" data-label="Channel ID"><span class="mono">{{ $ch->logistics_channel_id }}</span></td>
                    <td data-label="Courier">
                        <span class="ch-cats__name">{{ $ch->logistics_channel_name }}</span>
                        @if($ch->mask_channel_id > 0)
                            <span class="ch-cats__sub mono">Stands in for channel {{ $ch->mask_channel_id }}</span>
                        @endif
                    </td>
                    <td class="ch-couriers__stat" data-label="Status"><x-ui.badge :state="$statusState">{{ $statusLabel }}</x-ui.badge></td>
                    <td class="ch-couriers__flag" data-label="Cash on delivery">
                        @if($ch->cod_enabled)Yes @else<span class="ink-3">No</span>@endif
                    </td>
                    <td data-label="Weight limit">
                        @if($hasWeight)
                            <span class="mono">{{ $wl['item_min_weight'] ?? 0 }} to {{ $wl['item_max_weight'] }} kg</span>
                        @else
                            <span class="ink-3">Not stated</span>
                        @endif
                    </td>
                    <td data-label="Size limit">
                        @if($hasDim)
                            <span class="mono">{{ $dim['length'] }} &times; {{ $dim['width'] }} &times; {{ $dim['height'] }} {{ $dim['unit'] ?? 'cm' }}</span>
                            @if(($dim['dimension_sum'] ?? 0) > 0)
                                <span class="ch-cats__sub mono">{{ $dim['dimension_sum'] }} {{ $dim['unit'] ?? 'cm' }} total of all three sides</span>
                            @endif
                        @else
                            <span class="ink-3">Not stated</span>
                        @endif
                    </td>
                    <td class="ch-couriers__flag" data-label="Pre-order">
                        @if($ch->support_pre_order)Yes @else<span class="ink-3">No</span>@endif
                    </td>
                </tr>
            @endforeach
        </x-ui.table>
    @endif
</x-channel.page>

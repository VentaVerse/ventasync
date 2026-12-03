@if(($liveCounts ?? null) !== null)
    @php
        $liveTabDefs = [
            'live' => 'Live',
            'unlisted' => 'Unpublished',
            'violation' => 'Violation',
            'reviewing' => 'Under review',
        ];
        $tabQuery = request()->except('page', 'shopee_tab');
        $scopeLinks = [[
            'label' => 'All',
            'count' => (int) ($catalogTotal ?? $products->total()),
            'url' => route($stripRoute, array_merge($stripParams ?? [], $tabQuery)),
            'current' => ($shopeeTab ?? 'all') === 'all',
        ]];
        foreach ($liveTabDefs as $tabKey => $tabLabel) {
            $scopeLinks[] = [
                'label' => $tabLabel,
                'count' => (int) ($liveCounts[$tabKey] ?? 0),
                'url' => route($stripRoute, array_merge($stripParams ?? [], $tabQuery, ['shopee_tab' => $tabKey])),
                'current' => ($shopeeTab ?? 'all') === $tabKey,
            ];
        }
    @endphp
    <div class="ltools chp-scope">
        <x-fulfillment.segments :links="$scopeLinks" label="Shopee listing status" />
        <span class="chp-scope__when">
            @if($liveCheckedAt ?? null)
                As of <span class="mono">{{ $liveCheckedAt->format('H:i, M j') }}</span>
            @else
                Not refreshed yet
            @endif
        </span>
        @if($canManageShopee)
            <form method="POST" action="{{ route('ext.shopee.products.refresh_status') }}" class="chp-scope__refresh" data-slow-action>
                @csrf
                <x-ui.button type="submit">Refresh from Shopee</x-ui.button>
            </form>
        @endif
    </div>
@endif

@php
    $canManageLazada = auth()->user()?->hasPermission('manage_lazada/brand') ?? false;

    $q = (string) ($q ?? '');
    $hasSearch = $q !== '';
    $indexUrl = route('ext.lazada.brands.index');
    $line = number_format($brands->total()) . ' ' . ($brands->total() === 1 ? 'brand' : 'brands') . ' cached from Lazada.';
@endphp
<x-channel.page title="Brands" :line="$line">
    @if($canManageLazada)
        <x-slot:actions>
            <form method="POST" action="{{ route('ext.lazada.brands.fetch') }}">
                @csrf
                <x-ui.button type="submit" variant="primary" icon="history"
                    title="Reads every brand Lazada offers for the region set on the Settings page and caches it here. Presets and listings pick their brand from this list, so refresh it when a brand you need is missing.">Fetch brands</x-ui.button>
            </form>
        </x-slot:actions>
    @endif

    <div class="ltools">
        <form class="ltools__search" method="GET" action="{{ $indexUrl }}" role="search" aria-label="Brands">
            <label class="lsearch">
                <span class="sr-only">Search brands by name or ID</span>
                <x-ui.icon name="search" />
                <input class="input" type="search" name="q" value="{{ $q }}" placeholder="Brand name or ID" maxlength="200">
            </label>
        </form>
        @if($hasSearch)
            <x-ui.button variant="ghost" class="ltools__clear" :href="$indexUrl">Clear search</x-ui.button>
        @endif
    </div>

    @if($brands->count() === 0)
        <section class="sheet" aria-label="Brands">
            @if($hasSearch)
                <x-ui.empty icon="search" title="No brands here" line="Nothing matches that name or ID. Clear the search to see the whole list.">
                    <x-ui.button :href="$indexUrl">Clear search</x-ui.button>
                </x-ui.empty>
            @else
                <x-ui.empty icon="layers" title="No brands here"
                    :line="$canManageLazada
                        ? 'Nothing has been cached yet. Click Fetch brands to read the list from Lazada.'
                        : 'Nothing has been cached yet. Someone with the manage tier needs to read the list from Lazada.'" />
            @endif
        </section>
    @else
        <x-ui.table caption="Brands" :rows="false" class="ch-cats">
            <x-slot:head>
                <tr>
                    <th class="ch-cats__id">Brand ID</th>
                    <th>Name</th>
                    <th class="ch-cats__id">Region</th>
                </tr>
            </x-slot:head>
            @foreach($brands as $b)
                <tr>
                    <td class="ch-cats__id" data-label="Brand ID"><span class="mono">{{ (int) $b->brand_id }}</span></td>
                    <td data-label="Name"><span class="ch-cats__name">{{ $b->name }}</span></td>
                    <td class="ch-cats__id" data-label="Region">
                        @if($b->region)<span class="mono">{{ strtoupper($b->region) }}</span>@else<span class="ink-3">Not set</span>@endif
                    </td>
                </tr>
            @endforeach
        </x-ui.table>
        @include('partials.channel-pages', ['paginator' => $brands])
    @endif
</x-channel.page>

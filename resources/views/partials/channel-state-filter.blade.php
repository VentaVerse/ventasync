@php
    $bucket = \App\Channels\Listings\ListingTrouble::asked($bucket ?? null);
@endphp
@if($bucket !== null)
    <x-ui.banner state="info" class="chp-trouble">
        {{ \App\Channels\Listings\ListingTrouble::showing($bucket, (int) ($count ?? 0)) }}
        <x-slot:action><x-ui.button variant="ghost" size="row" :href="$clear">Show all</x-ui.button></x-slot:action>
    </x-ui.banner>
@endif

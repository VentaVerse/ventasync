{{-- A channel page drawn with the kit's classes, inside VentaSync's frame with the channel menu in
     the band, as layouts.channel gives a legacy page. header false draws no page header, for a page
     that draws its own (the store settings shell). Slots: actions, banners, savebar. --}}
@props(['title' => null, 'header' => true, 'line' => null, 'trail' => [], 'stamp' => null, 'styles' => [], 'width' => 'page'])
@php
    $chAccent = $channelCard->accent ?? null;
    $chTitle = $title ?? \App\Support\StoreLabel::of($channelCard->name, $channelStoreLabel ?? null);
@endphp
@push('admin-scripts')
    <div class="bl-legacy bl-legacy--overlays" data-confirm-own>
        @stack('forms')
        <x-blotter.palette />
    </div>
    @stack('scripts')
@endpush
<x-layouts::admin :title="$chTitle" :header="$header" :line="$line" :trail="$trail" :stamp="$stamp" :width="$width" :styles="[...\App\Support\AdminShell::legacyStyles(), ...$styles]">
    <x-slot:head>
        <meta name="csrf-token" content="{{ csrf_token() }}">
        @include('partials.extension-assets')
        @stack('styles')
    </x-slot:head>
    <x-slot:band>
        <div class="bl-legacy bl-band x-app x-app--channel" data-confirm-own style="--ch: {{ \App\Support\ChannelAccent::raw($chAccent) }}; --ch-deep: {{ \App\Support\ChannelAccent::deep($chAccent) }}; --ch-cta: {{ \App\Support\ChannelAccent::cta($chAccent) }}; --ch-lift: {{ \App\Support\ChannelAccent::onDark($chAccent) }};">
            @include('partials.shell-tools')
            @include('partials.channel-menubar')
        </div>
    </x-slot:band>
    @isset($actions)
        <x-slot:actions>{{ $actions }}</x-slot:actions>
    @endisset
    <x-slot:banners>
        @include('partials.channel-banners', ['bannerOnly' => ($channelCard ?? null)?->id])
        {{ $banners ?? '' }}
    </x-slot:banners>
    @isset($savebar)
        <x-slot:savebar>{{ $savebar }}</x-slot:savebar>
    @endisset
    <div class="ch-page" data-channel-page>
        {{ $slot }}
    </div>
    <x-slot:foot>
        <p class="bl-version">{{ \App\Support\AppVersion::label() }}@unless(\App\Support\AppVersion::isPro()) <a class="bl-version__pro" href="{{ config('licensing.pricing_url') }}" target="_blank" rel="noopener">Get Pro</a>@endunless</p>
    </x-slot:foot>
</x-layouts::admin>

{{-- A settings page: the Settings list (config/settings-nav.php, only what this user may open)
     beside the page's own content, in the kit's settings shell, inside VentaSync's frame.
     active: the list item this page belongs to; its label and line are the pane's heading
       unless heading and line are given.
     landing: the list's own page, /settings, which shows General beside the list; a phone
       shows the list alone.
     trail: a page under an item (a user, a new currency), [[label, url]]: the pane's header
       carries a back link to it, which on a phone takes the place of the link to the list.
     wide: the pane drops its reading width, for a wide table. --}}
@props([
    'active' => null,
    'landing' => false,
    'heading' => null,
    'line' => null,
    'title' => null,
    'trail' => [],
    'wide' => false,
    'styles' => [],
])
@php
    $setItem = \App\Support\SettingsNav::find($active);
    $setHeading = $heading ?? $setItem['label'] ?? null;
    $setLine = $heading === null ? ($line ?? $setItem['line'] ?? null) : $line;
    $setTitle = $landing ? 'Settings' : ($title ?? $setHeading ?? 'Settings');
    $setOwnHead = $trail !== [] && $setHeading !== null;
    $setClass = trim(($wide ? 'set-wide' : '').($setOwnHead ? ' set-shell--record' : ''));
@endphp
@push('admin-scripts')
    <div class="palette-host" data-confirm-own>
        <x-blotter.palette />
    </div>
    @stack('scripts')
@endpush
<x-layouts::admin :title="$setTitle" :header="false" :styles="[...\App\Support\AdminShell::appStyles(), 'resources/css/pages/settings.css', ...$styles]">
    <x-slot:head>
        <meta name="csrf-token" content="{{ csrf_token() }}">
        @if (\App\Support\Fulfillment\PackingCheck::enabled())
            <meta name="packing-check" content="{{ url('/channels/fulfillment/packing-check') }}">
        @endif
        @include('partials.app-icon')
        @include('partials.extension-assets')
        @stack('styles')
    </x-slot:head>
    @isset($savebar)
        <x-slot:savebar>{{ $savebar }}</x-slot:savebar>
    @endisset
    <x-ui.settings-shell :groups="\App\Support\SettingsNav::shellGroups($active)" :list-url="route('settings.hub')" :landing="$landing"
        :heading="$setOwnHead ? null : $setHeading" :line="$setOwnHead ? null : $setLine" :class="$setClass">
        @if (isset($actions) && ! $setOwnHead)
            <x-slot:actions>{{ $actions }}</x-slot:actions>
        @endif
        @if ($setOwnHead)
            <div class="phead">
                <div class="phead__body">
                    <a class="phead__back" href="{{ $trail[0][1] }}"><x-ui.icon name="chevron-left" />{{ $trail[0][0] }}</a>
                    <h1 class="phead__title">{{ $setHeading }}</h1>
                    @if (filled($setLine))<p class="phead__line">{{ $setLine }}</p>@endif
                </div>
                @isset($actions)
                    <div class="phead__acts">{{ $actions }}</div>
                @endisset
            </div>
        @endif
        @if (isset($banners) && trim((string) $banners) !== '')
            <div class="banners set-banners">{{ $banners }}</div>
        @endif
        {{ $slot }}
    </x-ui.settings-shell>
    <x-slot:foot>
        <p class="bl-version">{{ \App\Support\AppVersion::label() }}@unless(\App\Support\AppVersion::isPro()) <a class="bl-version__pro" href="{{ config('licensing.pricing_url') }}" target="_blank" rel="noopener">Get Pro</a>@endunless</p>
    </x-slot:foot>
</x-layouts::admin>

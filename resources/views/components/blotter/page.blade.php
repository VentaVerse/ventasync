{{-- A kit page that draws its own content with the kit's classes, inside VentaSync's frame:
     the nav, the header search, the breadcrumb band and the version line, as layouts.blotter
     gives a legacy page. config('media.layout') names it for the Media library page. --}}
@props(['title' => config('app.name', 'VentaSync'), 'header' => false])
@push('admin-scripts')
    <div class="bl-legacy bl-legacy--overlays" data-confirm-own>
        @include('partials.confirm-modal')
        <x-blotter.palette />
    </div>
@endpush
<x-layouts::admin :title="$title" :header="$header" :styles="\App\Support\AdminShell::legacyStyles()">
    <x-slot:head>
        <meta name="csrf-token" content="{{ csrf_token() }}">
        @include('partials.extension-assets')
    </x-slot:head>
    <x-slot:band>
        <div class="bl-legacy bl-band" data-confirm-own>
            @include('partials.shell-tools')
        </div>
    </x-slot:band>
    {{ $slot }}
    <x-slot:foot>
        <p class="bl-version">{{ \App\Support\AppVersion::label() }}@unless(\App\Support\AppVersion::isPro()) <a class="bl-version__pro" href="{{ config('licensing.pricing_url') }}" target="_blank" rel="noopener">Get Pro</a>@endunless</p>
    </x-slot:foot>
</x-layouts::admin>

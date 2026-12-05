{{-- A page drawn with the kit's classes inside VentaSync's frame: the nav, the header search and
     the version line. config('customers.layout') and config('media.layout') name it for the shared
     Customers and Media library pages, which draw their own trail.
     header draws the kit's page header with title, line and the actions slot; banners go under it.
     trail, stamp and the savebar slot go to the kit layout as they are.
     styles adds the page's own Vite entries after the shell's. --}}
@props(['title' => config('app.name', 'VentaSync'), 'header' => false, 'line' => null, 'trail' => [], 'stamp' => null, 'styles' => []])
@push('admin-scripts')
    <div class="palette-host" data-confirm-own>
        <x-blotter.palette />
    </div>
@endpush
<x-layouts::admin :title="$title" :header="$header" :line="$line" :trail="$trail" :stamp="$stamp" :styles="[...\App\Support\AdminShell::appStyles(), ...$styles]">
    <x-slot:head>
        <meta name="csrf-token" content="{{ csrf_token() }}">
        @include('partials.app-icon')
        @include('partials.extension-assets')
    </x-slot:head>
    @isset($actions)
        <x-slot:actions>{{ $actions }}</x-slot:actions>
    @endisset
    @isset($banners)
        <x-slot:banners>{{ $banners }}</x-slot:banners>
    @endisset
    @isset($savebar)
        <x-slot:savebar>{{ $savebar }}</x-slot:savebar>
    @endisset
    {{ $slot }}
    <x-slot:foot>
        <p class="bl-version">{{ \App\Support\AppVersion::label() }}@unless(\App\Support\AppVersion::isPro()) <a class="bl-version__pro" href="{{ config('licensing.pricing_url') }}" target="_blank" rel="noopener">Get Pro</a>@endunless</p>
    </x-slot:foot>
</x-layouts::admin>

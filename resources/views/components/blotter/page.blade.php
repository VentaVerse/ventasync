{{-- A kit page that draws its own content with the kit's classes, inside VentaSync's frame:
     the nav, the header search, the breadcrumb band and the version line, as layouts.blotter
     gives a legacy page. config('media.layout') names it for the Media library page.
     header draws the kit's page header with title, line and the actions slot; banners go under it.
     trail, stamp and the savebar slot go to the kit layout as they are.
     legacyConfirm false leaves every data-confirm on the page to the kit's own confirm.
     band false draws no breadcrumb band, as the kit's own pages have none.
     styles adds the page's own Vite entries after the shell's. --}}
@props(['title' => config('app.name', 'VentaSync'), 'header' => false, 'line' => null, 'trail' => [], 'stamp' => null, 'styles' => [], 'legacyConfirm' => true, 'band' => true])
@push('admin-scripts')
    <div class="bl-legacy bl-legacy--overlays" data-confirm-own>
        @if ($legacyConfirm)
            @include('partials.confirm-modal')
        @endif
        <x-blotter.palette />
    </div>
@endpush
<x-layouts::admin :title="$title" :header="$header" :line="$line" :trail="$trail" :stamp="$stamp" :styles="[...\App\Support\AdminShell::legacyStyles(), ...$styles]">
    <x-slot:head>
        <meta name="csrf-token" content="{{ csrf_token() }}">
        @include('partials.extension-assets')
    </x-slot:head>
    @if ($band)
        <x-slot:band>
            <div class="bl-legacy bl-band" data-confirm-own>
                @include('partials.shell-tools')
            </div>
        </x-slot:band>
    @endif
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

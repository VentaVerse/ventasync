@php
    $blTitle = trim($__env->yieldContent('title', config('app.name', 'VentaSync')));
    $blClasses = trim('bl-app bl-legacy x-content '.$__env->yieldContent('body-class').' '.$__env->yieldContent('content-class'));
    $blAttrs = $__env->yieldContent('body-attrs');
@endphp
@push('admin-scripts')
    <script>document.getElementById('admin-confirm')?.remove();</script>
    <div class="bl-legacy bl-legacy--overlays">
        <div class="x-progress" id="x-progress" aria-hidden="true"></div>
        @stack('forms')
        @include('partials.confirm-modal')
        <x-blotter.palette />
    </div>
    @stack('scripts')
@endpush
<x-layouts::admin :title="$blTitle" :styles="\App\Support\AdminShell::legacyStyles()">
    <x-slot:head>
        <meta name="csrf-token" content="{{ csrf_token() }}">
        @if(\App\Support\Fulfillment\PackingCheck::enabled())
            <meta name="packing-check" content="{{ url('/channels/fulfillment/packing-check') }}">
        @endif
        @include('partials.extension-assets')
        @stack('styles')
    </x-slot:head>
    <x-slot:band>
        <div class="bl-legacy bl-band {{ $__env->yieldContent('body-class') }}" {!! $blAttrs !!}>
            @include('partials.shell-tools')
            @yield('shell-band')
        </div>
    </x-slot:band>
    <x-slot:banners>@yield('shell-banners')</x-slot:banners>
    <div class="{{ $blClasses }}" {!! $blAttrs !!}>
        @yield('main-prelude')
        @yield('content')
    </div>
    <p class="bl-version">{{ \App\Support\AppVersion::label() }}@unless(\App\Support\AppVersion::isPro()) <a class="bl-version__pro" href="{{ config('licensing.pricing_url') }}" target="_blank" rel="noopener">Get Pro</a>@endunless</p>
</x-layouts::admin>

{{-- The admin stylesheet and script, then the app's own further entries (styles: plain relative
     paths to .css or .js files; anything else is dropped). One call, so the dev server's client is loaded once.
     Skipped only while neither a build nor the dev server exists (a fresh checkout under test),
     so a page still renders, unstyled, rather than failing. --}}
@props(['styles' => []])
@php
    $entries = array_values(array_unique(array_filter((array) $styles, fn ($entry) => is_string($entry)
        && preg_match('~\A[A-Za-z0-9_-][A-Za-z0-9._-]*(/[A-Za-z0-9._-]+)*\.(css|js)\z~', $entry) === 1
        && ! in_array('..', explode('/', $entry), true) && ! in_array('.', explode('/', $entry), true))));
@endphp
@if (is_file(public_path('hot')) || is_file(public_path('build/manifest.json')))
    @vite(['resources/css/ui/admin.css', 'resources/js/ui/admin.js', ...$entries])
@endif

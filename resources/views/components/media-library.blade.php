{{-- The media library for this page: its script, its stylesheet and the settings it reads, as
     the #media-library-config JSON block. Every page that opens the library includes it; it
     prints once per page however often it is included, and nothing for a guest or while the
     library's routes are off. The settings list only the endpoints and abilities the admin
     holds (App\Support\Media\Http\MediaLibraryConfig). The script and stylesheet print once
     they are built; until then the block alone prints, so a page still renders.

     A page that does not load the admin UI kit says so with `standalone`: the library then
     draws its controls with its own copy of the kit's rules (controls.css) instead of the
     kit's. Only the first include on a page prints, so that page passes it there. --}}
@props(['standalone' => false])
@php
    $mediaConfig = \App\Support\Media\Http\MediaLibraryConfig::for(\App\Support\Media\Http\MediaLibraryConfig::user());
    $mediaAssets = $mediaConfig === null ? [] : \App\Support\Media\Http\MediaLibraryConfig::assets();
    if ($mediaConfig !== null) {
        $mediaConfig['standalone'] = (bool) $standalone;
    }
@endphp
@if ($mediaConfig !== null)
    @once
        @if ($mediaAssets !== [])
            @vite($mediaAssets)
        @endif
        <script type="application/json" id="media-library-config">@json($mediaConfig)</script>
    @endonce
@endif

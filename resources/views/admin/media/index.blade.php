{{-- The Media library page: the library mounted inline in manage mode, with the tools the
     signed-in admin may use (upload, import, folders, rename, move, delete, the details panel).
     The library's script draws everything inside the host from the settings that
     <x-media-library /> prints; the server checks every request anyway. Without the built
     script, or without JavaScript, the host says so instead of a loading line that never ends.
     The layout it sits in is config('media.layout'), asked to draw no page header: the page
     draws its own with the admin UI kit's classes, so the title shows once in either app. --}}
@php
    $mediaBuilt = \App\Support\Media\Http\MediaLibraryConfig::assets() !== [];
@endphp
<x-dynamic-component :component="config('media.layout')" title="Media library" :header="false">
    <x-media-library />
    <div class="media-page">
        <div class="phead">
            <div class="phead__body">
                <h1 class="phead__title">Media library</h1>
            </div>
        </div>

        <div class="media-host" id="media-library" data-media-mount data-media-manage>
            @if ($mediaBuilt)
                <p class="media-host__status" role="status" data-media-status>Loading the media library.</p>
                <noscript><p class="media-host__status">The media library needs JavaScript. Turn it on in this browser and reload the page.</p></noscript>
            @else
                <p class="media-host__status" role="status" data-media-unbuilt>The media library's script is not built. Run the asset build (npm run build), then reload this page.</p>
            @endif
        </div>

        @if ($unused !== null && $unused['count'] > 0)
            {{-- Pictures nothing in the store uses, in the one folder config('media.unused_folder') names. --}}
            <section class="media-unused" aria-labelledby="media-unused-title">
                <h2 class="media-unused__title" id="media-unused-title">Not used by anything</h2>
                <p class="media-unused__text">
                    {{ number_format($unused['count']) }} of {{ number_format($unused['total']) }}
                    {{ $unused['total'] === 1 ? 'file' : 'files' }} in <span class="media-unused__path">{{ $unused['path'] }}</span>
                    {{ $unused['count'] === 1 ? 'is' : 'are' }} not used by anything in the store.
                </p>
                <button type="button" class="btn btn--secondary" data-media-go="{{ $unused['path'] }}">Look through them</button>
            </section>
        @endif
    </div>
</x-dynamic-component>

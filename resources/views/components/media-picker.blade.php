{{--
    An image field that stores media library paths: a preview of what it holds, a way to
    drop it, and a button that opens the library (window.MediaLibrary) to change it. The
    field's behavior is the Alpine component `mediaPicker` (resources/js/media-library/
    picker.js), which the app registers on its own Alpine. The classes of the app's own
    buttons, labels and help come from config('media.picker'), so the field sits in any
    admin's look. Choosing, uploading and managing files all happen in the library.
--}}
@props([
    'name' => 'image',
    'value' => null,
    // The folder the library opens in when the field holds no image and no folder is
    // remembered for this kind of field: "products" or "media/products" alike.
    'root' => 'products',
    // The kind of image the field holds. The library remembers the last folder per kind,
    // so every brand logo field reopens where the last brand logo came from.
    'kind' => null,
    'mode' => 'single',
    // How many images a multi field may hold in all. Null is no limit.
    'limit' => null,
    'label' => null,
    'trigger' => 'Choose image',
    'help' => null,
    'required' => false,
    // Bare renders no field of its own: the caller draws the preview and carries the
    // value, and opens the library with a media:open event.
    'bare' => false,
    // File extensions the field accepts, such as ['png']. Other images stay visible in
    // the library but cannot be chosen. Null accepts any picture.
    'accept' => null,
])
@php
    $mediaRoot = \App\Support\Media\MediaPath::root();
    $mediaFolder = trim((string) $root, '/');
    $mediaFolder = $mediaFolder === '' || $mediaFolder === $mediaRoot || str_starts_with($mediaFolder, $mediaRoot.'/')
        ? ($mediaFolder === '' ? $mediaRoot : $mediaFolder)
        : $mediaRoot.'/'.$mediaFolder;
    $mediaFolder = \App\Support\Media\MediaPath::writable($mediaFolder, false) ?? $mediaRoot;
    $mediaKind = $kind ?: basename($mediaFolder);
    $mediaLook = (array) config('media.picker', []);
    $mediaClass = fn (string $part, string $fallback): string => (string) ($mediaLook[$part] ?? $fallback);

    // Multi carries a JSON array in one hidden input, single carries a path.
    $mediaValue = $mode === 'multi'
        ? array_values(array_filter(is_string($value) ? (json_decode($value, true) ?: []) : (array) ($value ?? []), 'is_string'))
        : (string) ($value ?? '');

    // Addresses for the preview of what the field already holds. Images chosen later
    // bring their own from the library.
    $mediaUrls = collect((array) $mediaValue)
        ->filter(fn ($path) => $path !== '')
        ->mapWithKeys(fn ($path) => [$path => \App\Support\Media\MediaUrl::for($path) ?? ''])
        ->all();
@endphp
<x-media-library />
<div class="media-field {{ $bare ? 'media-field--bare' : '' }}"
     x-data="mediaPicker({
        folder: @js($mediaFolder),
        kind: @js($mediaKind),
        mode: @js($mode),
        limit: @js($limit === null ? null : (int) $limit),
        value: @js($mediaValue),
        urls: @js((object) $mediaUrls),
        accept: @js($accept === null ? null : array_values((array) $accept)),
     })"
     data-kind="{{ $mediaKind }}"
     {{-- Opened from elsewhere on the page by dispatching media:open at this element,
          with the control that asked as detail.from: a table aims one field at one row. --}}
     data-media-picker="{{ $name }}"
     @media:open="show($event.detail?.from)"
     {{ $attributes }}>

    @unless ($bare)
        @if ($label)
            <span class="{{ $mediaClass('label', 'media-field__label') }}">
                {{ $label }}
                @if ($required)<span class="{{ $mediaClass('required', 'media-field__required') }}" aria-hidden="true">*</span>@endif
                @if ($help)
                    @if (! empty($mediaLook['help_component']))
                        <x-dynamic-component :component="$mediaLook['help_component']" :text="$help" />
                    @else
                        <button type="button" class="{{ $mediaClass('help', 'media-field__help') }}" data-tip="{{ $help }}" aria-label="About {{ $label }}: {{ $help }}">?</button>
                    @endif
                @endif
            </span>
        @endif

        <input type="hidden" name="{{ $name }}" value="{{ $mode === 'multi' ? json_encode($mediaValue) : $mediaValue }}" :value="payload">

        {{-- What is chosen, and the way to change or drop it. --}}
        <ul class="media-field__chosen" x-show="chosen.length" x-cloak>
            <template x-for="path in chosen" :key="path">
                <li class="media-field__one">
                    <img class="media-field__thumb" :src="urls[path] || ''" alt="" aria-hidden="true">
                    <span class="media-field__name" x-text="nameOf(path)" :title="path"></span>
                    <button type="button" class="{{ $mediaClass('remove', 'media-field__remove') }}"
                            @click="mode === 'multi' ? drop(path) : clear()"
                            :aria-label="'Remove ' + nameOf(path)">Remove</button>
                </li>
            </template>
        </ul>

        <span class="{{ $mediaClass('row', 'media-field__row') }}">
            <button type="button" class="{{ $mediaClass('button', 'media-field__button') }}" data-media-pick="field" @click="show($el)"
                    x-text="mode === 'single' && chosen.length ? 'Change' : @js($trigger)">{{ $mediaValue !== '' && $mediaValue !== [] && $mode === 'single' ? 'Change' : $trigger }}</button>
        </span>
    @endunless
</div>

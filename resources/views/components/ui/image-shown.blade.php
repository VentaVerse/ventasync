{{-- A record's picture, read only: the preview and its file name, or "No image". thumb is the
     preview's address, given by the page. --}}
@props(['path' => null, 'thumb' => null])
@php $thumb = is_string($thumb) && $thumb !== '' ? $thumb : null; @endphp
@if ($thumb === null)
    <p class="note ink-3">No image</p>
@else
    <div class="imgfield__row">
        <span class="imgfield__pic"><img src="{{ $thumb }}" alt=""></span>
        <span class="imgfield__name mono">{{ basename((string) $path) }}</span>
    </div>
@endif

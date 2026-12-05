{{-- The page's one "please wait" cover, driven by busy-overlay.js: a submit with data-busy="title"
     or from a form marked data-slow-action shows it, as do the busy:show and busy:hide events. --}}
@props(['id', 'title'])
<div id="{{ $id }}" {{ $attributes->class('overlay chp-progress') }} data-busy-overlay hidden>
    <div class="modal chp-progress__box" role="dialog" aria-modal="true" aria-labelledby="{{ $id }}-title" aria-describedby="{{ $id }}-note">
        <div class="chp-progress__in" role="status" aria-live="polite">
            <span class="chp-spinner" aria-hidden="true"></span>
            <div>
                <p class="chp-progress__title" id="{{ $id }}-title" data-busy-title>{{ $title }}</p>
                <p class="chp-progress__note" id="{{ $id }}-note">Please keep this tab open.</p>
            </div>
        </div>
    </div>
</div>

{{-- The wait while a page talks to a store: shown by the page script on a slow submit. --}}
@props(['id', 'title'])
<div id="{{ $id }}" {{ $attributes->class('overlay chp-progress') }} hidden>
    <div class="modal chp-progress__box" role="dialog" aria-modal="true" aria-labelledby="{{ $id }}-title" aria-describedby="{{ $id }}-note">
        <div class="chp-progress__in" role="status" aria-live="polite">
            <span class="chp-spinner" aria-hidden="true"></span>
            <div>
                <p class="chp-progress__title" id="{{ $id }}-title" data-progress-title data-busy-title>{{ $title }}</p>
                <p class="chp-progress__note" id="{{ $id }}-note">Please keep this tab open.</p>
            </div>
        </div>
    </div>
</div>

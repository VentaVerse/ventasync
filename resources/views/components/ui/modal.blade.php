{{-- A modal: 440px (wide: 640px for editors), a bottom sheet on a phone. Opened by
     any button with data-open="<id>"; Escape, the close button and the scrim close it, and focus
     returns to the opener. The foot slot holds the actions: secondary, then primary. open shows
     it on load, as for a form that came back with errors. --}}
@props(['id', 'title', 'size' => null, 'open' => false])
<div class="overlay" id="{{ $id }}" hidden{!! $open ? ' data-open-on-load' : '' !!}>
    <div {{ $attributes->class(['modal', 'modal--'.$size => $size !== null])->merge(['role' => 'dialog', 'aria-modal' => 'true', 'aria-labelledby' => $id.'-title']) }}>
        <div class="modal__head">
            <h2 class="modal__title" id="{{ $id }}-title">{{ $title }}</h2>
            <x-ui.button variant="ghost" icon="x" label="Close" data-close />
        </div>
        <div class="modal__body">{{ $slot }}</div>
        @isset($foot)
            <div class="modal__foot">{{ $foot }}</div>
        @endisset
    </div>
</div>

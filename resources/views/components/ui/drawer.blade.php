{{-- A record drawer from the right, min(520px, 100vw). Opened with data-open="<id>", closed as a
     modal is. Sections in the body are separated by hairlines. --}}
@props(['id', 'title', 'open' => false])
<div class="overlay overlay--drawer" id="{{ $id }}" hidden{!! $open ? ' data-open-on-load' : '' !!}>
    <aside {{ $attributes->class('drawer')->merge(['role' => 'dialog', 'aria-modal' => 'true', 'aria-labelledby' => $id.'-title']) }}>
        <div class="drawer__head">
            <h2 class="drawer__title" id="{{ $id }}-title">{{ $title }}</h2>
            <x-ui.button variant="ghost" icon="x" label="Close" data-close />
        </div>
        <div class="drawer__body">{{ $slot }}</div>
        @isset($foot)
            <div class="drawer__foot">{{ $foot }}</div>
        @endisset
    </aside>
</div>

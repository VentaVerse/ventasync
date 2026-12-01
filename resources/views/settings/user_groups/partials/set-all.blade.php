@php $menuId = 'ug-m-' . $target; @endphp
<div class="menu-wrap ug-setall">
    <button type="button" class="btn btn--ghost btn--row" aria-haspopup="true" aria-expanded="false"
            aria-controls="{{ $menuId }}" data-menu aria-label="{{ $aria }}">{{ $label }}<x-ui.icon name="chevron-down" /></button>
    <div class="menu" id="{{ $menuId }}" hidden>
        <button type="button" class="menu__item" data-ug-setall="none" data-ug-target="{{ $target }}">None</button>
        <button type="button" class="menu__item" data-ug-setall="read" data-ug-target="{{ $target }}">Read</button>
        <button type="button" class="menu__item" data-ug-setall="rw" data-ug-target="{{ $target }}">Read/Write</button>
    </div>
</div>

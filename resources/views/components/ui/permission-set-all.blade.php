{{-- A set-all menu for a permission matrix: picks one level for every row inside the element
     whose id is target. A row that cannot take the level takes Read. --}}
@props(['target', 'label' => 'Set all', 'aria' => null, 'levels' => ['none' => 'None', 'read' => 'Read', 'rw' => 'Read/Write']])
@php $menuId = 'ug-m-' . $target; @endphp
<div class="menu-wrap ug-setall">
    <button type="button" class="btn btn--ghost btn--row" aria-haspopup="true" aria-expanded="false"
            aria-controls="{{ $menuId }}" data-menu aria-label="{{ $aria ?? $label }}">{{ $label }}<x-ui.icon name="chevron-down" /></button>
    <div class="menu" id="{{ $menuId }}" hidden>
        @foreach ($levels as $value => $text)
            <button type="button" class="menu__item" data-ug-setall="{{ $value }}" data-ug-target="{{ $target }}">{{ $text }}</button>
        @endforeach
    </div>
</div>

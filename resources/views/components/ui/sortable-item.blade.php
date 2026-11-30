{{-- One item of a sortable list: its grip, then its content. id is what the new order posts;
     name is read out as the item moves ("Shoes, position 2 of 5"). --}}
@props(['id', 'name'])
<li {{ $attributes->class('sortable__item')->merge(['data-sort-id' => $id]) }}>
    <button type="button" class="sortable__grip" aria-label="Move {{ $name }}" data-sortable-grip data-sortable-name="{{ $name }}"><x-ui.icon name="grip" /></button>
    <div class="sortable__body">{{ $slot }}</div>
</li>

{{-- A list or grid table in its sheet. Hairlines only, the head in caption type, rows that take
     the hover ground. Every table declares its phone layout (719px and below):
     - columns: a set column choice; cells marked hide-phone leave the phone layout;
     - cards: one card per row, each cell labeled from its data-label;
     - scroll: the table scrolls in its own scroller with the first column pinned and a visible edge.
     rows: the whole row passes a click to its rowlink (the name cell's real link).
     grouped: the slot holds one <tbody class="tgroup"> per group, opened by its <tr class="tgroup__head">;
     cells marked tgroup__span sit beside the group's rows, and the head's checkbox picks the group.
     The bulk slot takes the bulk bar; the head slot takes the head row. --}}
@props(['phone' => 'columns', 'rows' => true, 'caption', 'stickyHead' => false, 'grouped' => false])
@php
    if (! in_array($phone, ['columns', 'cards', 'scroll'], true)) {
        throw new InvalidArgumentException("A table declares its phone layout as columns, cards or scroll, not {$phone}.");
    }
@endphp
<div {{ $attributes->class('sheet sheet--table')->merge(['data-bulk-scope' => isset($bulk) ? '' : null]) }}>
    {{ $bulk ?? '' }}
    <div @class(['tscroll', 'tscroll--edge' => $phone === 'scroll']) @if ($phone === 'scroll') tabindex="0" role="region" aria-label="{{ $caption }}" @endif>
        <table @class(['table', 'table--rows' => $rows && ! $grouped, 'table--phone-'.$phone, 'table--pin-first' => $phone === 'scroll', 'table--grouped' => $grouped])>
            <caption class="sr-only">{{ $caption }}</caption>
            <thead @class(['is-sticky' => $stickyHead])>{{ $head }}</thead>
@if ($grouped)
            {{ $slot }}
@else
            <tbody>{{ $slot }}</tbody>
@endif
        </table>
    </div>
</div>

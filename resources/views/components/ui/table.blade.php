{{-- A list or grid table in its sheet. Hairlines only, the head in caption type, rows that take
     the hover ground. Every table declares its phone layout (719px and below):
     - columns: a set column choice; cells marked hide-phone leave the phone layout;
     - cards: one card per row, each cell labeled from its data-label;
     - scroll: the table scrolls in its own scroller with the first column pinned and a visible edge.
     rows: the whole row passes a click to its rowlink (the name cell's real link).
     The bulk slot takes the bulk bar; the head slot takes the head row. --}}
@props(['phone' => 'columns', 'rows' => true, 'caption', 'stickyHead' => false])
@php
    if (! in_array($phone, ['columns', 'cards', 'scroll'], true)) {
        throw new InvalidArgumentException("A table declares its phone layout as columns, cards or scroll, not {$phone}.");
    }
@endphp
<div {{ $attributes->class('sheet sheet--table')->merge(['data-bulk-scope' => isset($bulk) ? '' : null]) }}>
    {{ $bulk ?? '' }}
    <div @class(['tscroll', 'tscroll--edge' => $phone === 'scroll']) @if ($phone === 'scroll') tabindex="0" role="region" aria-label="{{ $caption }}" @endif>
        <table @class(['table', 'table--rows' => $rows, 'table--phone-'.$phone, 'table--pin-first' => $phone === 'scroll'])>
            <caption class="sr-only">{{ $caption }}</caption>
            <thead @class(['is-sticky' => $stickyHead])>{{ $head }}</thead>
            <tbody>{{ $slot }}</tbody>
        </table>
    </div>
</div>

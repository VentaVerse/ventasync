{{-- The search line of a channel's order queue: the search box, what it searches, the other
     filters folded under Filters, Search, then Clear search and the queue's own actions (Sync)
     on the right. The hidden slot carries the inputs that keep the current tab and step. --}}
@props(['action', 'label', 'value' => '', 'placeholder' => 'Order no, customer, product or tracking', 'findLabel' => 'Find an order by order number, customer, product or tracking', 'hint' => 'Searches the order number, the customer, product names and SKUs, and the tracking number.', 'clearUrl' => null, 'filtered' => false])
<div class="fqt-search">
    <form class="fqt-search__form" method="GET" action="{{ $action }}" role="search" aria-label="{{ $label }}" id="orders-filter">
        {{ $hidden ?? '' }}
        <label class="fqt-search__find">
            <span class="sr-only">{{ $findLabel }}</span>
            <input class="input" type="search" name="q" value="{{ $value }}" placeholder="{{ $placeholder }}" maxlength="200">
        </label>
        <button type="button" class="help" data-tip="{{ $hint }}" aria-label="What the search looks in: {{ $hint }}">?</button>
        @if(isset($filters) && trim((string) $filters) !== '')
            <details class="fqt-fold" data-fold @if($filtered) data-filtered @endif>
                <summary class="btn btn--secondary fqt-fold__trigger">Filters @if($filtered)<span class="fqt-fold__dot" aria-label="Filters set"></span>@endif<x-ui.icon name="chevron-down" class="icon fqt-fold__chev" /></summary>
                <div class="fqt-fold__panel">{{ $filters }}</div>
            </details>
        @endif
        <x-ui.button type="submit">Search</x-ui.button>
        @if($clearUrl)
            <x-ui.button variant="ghost" :href="$clearUrl">Clear search</x-ui.button>
        @endif
    </form>
    @if(isset($end) && trim((string) $end) !== '')
        <div class="fqt-search__end">{{ $end }}</div>
    @endif
</div>

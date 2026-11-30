{{-- The pager under a list: "Page X of Y" (or the count of a page past the last), the rows per
     page, then Previous and Next, from a length-aware paginator. Previous and Next always show,
     grayed where there is no page that way, so a list of one page reads "Page 1 of 1". The rows choice is a small GET form that keeps every other
     query value (a list as name[] pairs) and starts again at the first page; its Show button
     applies it, as a select never submits on change. default is the list's own page size, which
     stays among the choices. param is the rows query name, and choices the sizes offered besides
     the default. Nothing renders for a list with no rows. --}}
@props(['paginator', 'default' => null, 'param' => 'per_page', 'choices' => [20, 50, 100]])
@php
    $choices = array_values(array_unique([...array_map('intval', (array) $choices), (int) ($default ?? $paginator->perPage())]));
    sort($choices);
    $sizeId = 'pager-size-'.\Illuminate\Support\Str::random(6);
    $keep = [];
    foreach (request()->query() as $name => $value) {
        if (in_array($name, ['page', $param], true)) {
            continue;
        }
        foreach (is_array($value) ? array_values($value) : [$value] as $one) {
            if (is_string($one) && $one !== '') {
                $keep[] = [is_array($value) ? $name.'[]' : $name, $one];
            }
        }
    }
@endphp
@if ($paginator->total() > 0)
    <nav {{ $attributes->class('pager')->merge(['aria-label' => 'Pages']) }}>
        @if ($paginator->firstItem() !== null)
            <span class="pager__range mono">Page {{ number_format($paginator->currentPage()) }} of {{ number_format($paginator->lastPage()) }}</span>
        @else
            <span class="pager__range mono">None of {{ number_format($paginator->total()) }} on this page</span>
        @endif
        <div class="pager__end">
            <form class="pager__size" method="GET" action="{{ $paginator->path() }}" data-pager-size>
                @foreach ($keep as [$name, $value])
                    <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                @endforeach
                <label class="pager__label" for="{{ $sizeId }}">Rows</label>
                <select class="select select--row" id="{{ $sizeId }}" name="{{ $param }}">
                    @foreach ($choices as $choice)
                        <option value="{{ $choice }}" @selected($choice === $paginator->perPage())>{{ $choice }}</option>
                    @endforeach
                </select>
                <x-ui.button size="row" type="submit">Show</x-ui.button>
            </form>
            @if ($paginator->onFirstPage())
                <x-ui.button size="row" disabled>Previous</x-ui.button>
            @else
                <x-ui.button size="row" :href="$paginator->previousPageUrl()" rel="prev">Previous</x-ui.button>
            @endif
            @if ($paginator->hasMorePages())
                <x-ui.button size="row" :href="$paginator->nextPageUrl()" rel="next">Next</x-ui.button>
            @else
                <x-ui.button size="row" disabled>Next</x-ui.button>
            @endif
        </div>
    </nav>
@endif

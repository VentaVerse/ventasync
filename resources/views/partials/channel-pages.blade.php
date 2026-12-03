{{-- The kit pager's Previous and Next for a list whose page size is fixed. --}}
@if($paginator->lastPage() > 1)
    <nav class="pager" aria-label="Pages">
        <span class="pager__range mono">Page {{ number_format($paginator->currentPage()) }} of {{ number_format($paginator->lastPage()) }}</span>
        <div class="pager__end">
            @if($paginator->onFirstPage())
                <x-ui.button size="row" disabled>Previous</x-ui.button>
            @else
                <x-ui.button size="row" :href="$paginator->previousPageUrl()" rel="prev">Previous</x-ui.button>
            @endif
            @if($paginator->hasMorePages())
                <x-ui.button size="row" :href="$paginator->nextPageUrl()" rel="next">Next</x-ui.button>
            @else
                <x-ui.button size="row" disabled>Next</x-ui.button>
            @endif
        </div>
    </nav>
@endif

<div class="bl-tools">
    <div class="x-topbar__crumb">@include('partials.breadcrumb')</div>
    <button type="button" class="x-search-trigger"
            x-data="{ mac: /Mac|iPod|iPhone|iPad/.test(navigator.platform || navigator.userAgent || '') }"
            @click="$dispatch('ventasync-open-palette')"
            aria-label="Search. Opens the command palette.">
        <x-blotter.icon name="search" size="14" />
        <span class="x-search-trigger__label">Search products, orders, SKUs</span>
        <kbd class="x-search-trigger__hint" x-text="mac ? '&#8984;K' : 'Ctrl K'"></kbd>
    </button>
</div>

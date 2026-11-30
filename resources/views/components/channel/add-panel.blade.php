@props([
    'id',
    'panel',
    'title' => 'Add products',
])
@php
    $fills = $panel['fills'] ?? [];
    $defaultsUrl = $panel['defaultsUrl'] ?? null;
@endphp
<div id="{{ $id }}" class="modal-backdrop cc-addpanel" data-add-panel
     data-search-url="{{ $panel['searchUrl'] }}"
     data-max="{{ (int) ($panel['max'] ?? 5000) }}">
    <div class="cc-addpanel__sheet" role="dialog" aria-modal="true" aria-labelledby="{{ $id }}-title">
        <div class="cc-addpanel__head">
            <h2 id="{{ $id }}-title" class="cc-addpanel__title">{{ $title }}</h2>
            <button type="button" class="cc-addpanel__close" data-add-panel-close aria-label="Close">
                <x-blotter.icon name="x" size="16" />
            </button>
        </div>
        <p class="cc-addpanel__sub">Pick products from your Master Catalog. They join this store with the values below.</p>

        <div class="cc-addpanel__search">
            <input type="search" class="x-input" placeholder="Name or SKU" aria-label="Search your Master Catalog"
                   autocomplete="off" data-add-panel-search>
            <label class="cc-addpanel__toggle">
                <input type="checkbox" class="cc-check" data-add-panel-show-all>
                Show products already on this store
            </label>
        </div>

        <section class="cc-addpanel__fills" aria-labelledby="{{ $id }}-fills">
            <div class="cc-addpanel__fills-head">
                <h3 class="cc-addpanel__fills-title" id="{{ $id }}-fills">What fills in</h3>
                @if($defaultsUrl)
                    <a class="cc-addpanel__fills-edit" href="{{ $defaultsUrl }}">Change the store defaults</a>
                @endif
            </div>
            @if($fills === [])
                <p class="cc-addpanel__fills-none">Nothing: this store has no defaults for new listings.</p>
            @else
                <dl class="cc-addpanel__fills-list">
                    @foreach($fills as $fill)
                        <div class="cc-addpanel__fill">
                            <dt>{{ $fill['label'] }}</dt>
                            <dd>{{ $fill['value'] }}</dd>
                        </div>
                    @endforeach
                </dl>
            @endif
        </section>

        <div class="cc-addpanel__meta">
            <label class="cc-addpanel__all" data-add-panel-all-wrap hidden>
                <input type="checkbox" class="cc-check" data-add-panel-all aria-label="Select all shown">
                Select all shown
            </label>
            <span class="cc-addpanel__count" data-add-panel-meta aria-live="polite"></span>
        </div>
        <ul class="cc-addpanel__list" data-add-panel-list aria-label="Master Catalog products"></ul>

        <form method="POST" action="{{ $panel['addUrl'] }}" class="cc-addpanel__foot" data-add-panel-form>
            @csrf
            <input type="hidden" name="product_list" value="" data-add-panel-ids>
            <span class="cc-addpanel__added" data-add-panel-picked aria-live="polite">None picked</span>
            <button type="button" class="fm-cancel cc-addpanel__cancel" data-add-panel-close>Cancel</button>
            <x-blotter.button type="submit" variant="primary" size="sm" data-add-panel-submit disabled>Add to store</x-blotter.button>
        </form>
    </div>
</div>

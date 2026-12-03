@props([
    'id',
    'panel',
    'title' => 'Add products',
])
@php
    $fills = $panel['fills'] ?? [];
    $defaultsUrl = $panel['defaultsUrl'] ?? null;
@endphp
<div id="{{ $id }}" class="overlay" hidden data-add-panel
     data-search-url="{{ $panel['searchUrl'] }}"
     data-max="{{ (int) ($panel['max'] ?? 5000) }}">
    <div class="modal modal--wide chp-add" role="dialog" aria-modal="true" aria-labelledby="{{ $id }}-title">
        <div class="modal__head">
            <h2 id="{{ $id }}-title" class="modal__title">{{ $title }}</h2>
            <x-ui.button variant="ghost" icon="x" label="Close" data-add-panel-close />
        </div>
        <div class="modal__body chp-add__main">
            <p class="note">Pick products from your Master Catalog. They join this store with the values below.</p>

            <div class="chp-add__search">
                <label class="lsearch">
                    <span class="sr-only">Search your Master Catalog</span>
                    <x-ui.icon name="search" />
                    <input type="search" class="input" placeholder="Name or SKU" autocomplete="off" data-add-panel-search>
                </label>
                <label class="checkline">
                    <input type="checkbox" class="check" data-add-panel-show-all>
                    <span>Show products already on this store</span>
                </label>
            </div>

            <section class="chp-add__fills" aria-labelledby="{{ $id }}-fills">
                <div class="chp-add__fills-head">
                    <h3 class="chp-add__fills-title" id="{{ $id }}-fills">What fills in</h3>
                    @if($defaultsUrl)
                        <a class="link" href="{{ $defaultsUrl }}">Change the store defaults</a>
                    @endif
                </div>
                @if($fills === [])
                    <p class="note">Nothing: this store has no defaults for new listings.</p>
                @else
                    <dl class="chp-add__fill-list">
                        @foreach($fills as $fill)
                            <div class="chp-add__fill">
                                <dt>{{ $fill['label'] }}</dt>
                                <dd>{{ $fill['value'] }}</dd>
                            </div>
                        @endforeach
                    </dl>
                @endif
            </section>

            <div class="chp-add__meta">
                <label class="checkline" data-add-panel-all-wrap hidden>
                    <input type="checkbox" class="check" data-add-panel-all aria-label="Select all shown">
                    <span>Select all shown</span>
                </label>
                <span class="chp-add__count" data-add-panel-meta aria-live="polite"></span>
            </div>
            <ul class="chp-add__list" data-add-panel-list aria-label="Master Catalog products"></ul>
        </div>

        <form method="POST" action="{{ $panel['addUrl'] }}" class="modal__foot chp-add__foot" data-add-panel-form>
            @csrf
            <input type="hidden" name="product_list" value="" data-add-panel-ids>
            <span class="chp-add__picked" data-add-panel-picked aria-live="polite">None picked</span>
            <x-ui.button data-add-panel-close>Cancel</x-ui.button>
            <x-ui.button type="submit" variant="primary" data-add-panel-submit disabled>Add to store</x-ui.button>
        </form>
    </div>
</div>

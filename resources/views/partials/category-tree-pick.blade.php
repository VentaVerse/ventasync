@php
    $ctpValue = (int) ($value ?? 0);
    $ctpRequired = (bool) ($required ?? false);

    $ctpPath = $ctpValue > 0 && ! empty($channel)
        ? \App\Channels\Listings\CategoryTree::path($channel, (int) ($storeId ?? 0), $ctpValue)
        : [];
    $ctpName = (string) ($valueLabel ?? '') !== ''
        ? (string) $valueLabel
        : implode(' / ', array_column($ctpPath, 'name'));

    $ctpRoots = ! empty($channel)
        ? \App\Channels\Listings\CategoryTree::children($channel, (int) ($storeId ?? 0))
        : [];
    $ctpChosenRoot = (int) ($ctpPath[0]['id'] ?? 0);
@endphp
<x-ui.field :label="$label" :for="$id" :error="$errors->first($name) ?: null" :error-id="$id.'-error'" :required="$ctpRequired">
    <div class="ctp" data-category-pick
         @if($ctpRequired) data-combo-required="{{ $requiredWord ?? 'Pick a category from the list.' }}" @endif
         data-children-url="{{ $childrenUrl }}"
         data-path-url="{{ $pathUrl }}"
         @if(! empty($searchUrl)) data-search-url="{{ $searchUrl }}" @endif
         @if(! empty($channel) && \App\Channels\Listings\CategoryTree::anyLevel($channel)) data-any-level @endif
         @if($ctpValue > 0) data-chosen="{{ $ctpValue }}" @endif>

        <input type="hidden" id="{{ $id }}-value" name="{{ $name }}" data-ctp-value data-combo-value
               value="{{ $ctpValue > 0 ? $ctpValue : '' }}">

        <button type="button" class="ctp__field" id="{{ $id }}" data-ctp-open @disabled(!$canManage)>
            <span class="ctp__field-text{{ $ctpName === '' ? ' ctp__field-text--none' : '' }}" data-ctp-field-text>{{ $ctpName !== '' ? $ctpName : 'No category picked' }}</span>
            <x-ui.icon name="pencil" class="icon ctp__pencil" />
        </button>

        <p class="ctp__say" role="status" aria-live="polite" data-ctp-say hidden></p>

        <div class="overlay ctp-modal" data-ctp-modal hidden>
            <div class="modal modal--wide ctp-box" role="dialog" aria-modal="true" aria-labelledby="{{ $id }}-pick-title">
                <div class="modal__head ctp-box__head">
                    <h2 class="modal__title" id="{{ $id }}-pick-title">{{ $label }}</h2>
                    <span class="ctp-box__msg" role="status" aria-live="polite" data-ctp-msg></span>
                    <div class="ctp-box__acts">
                        @unless($ctpRequired)
                            <x-ui.button size="row" data-ctp-clear>Clear</x-ui.button>
                        @endunless
                        @if(! empty($refreshUrl))
                            <x-ui.button size="row" data-ctp-refresh data-refresh-url="{{ $refreshUrl }}">Refresh</x-ui.button>
                        @endif
                        <x-ui.button size="row" data-ctp-cancel>Cancel</x-ui.button>
                        <x-ui.button size="row" variant="primary" data-ctp-confirm disabled>Confirm</x-ui.button>
                    </div>
                </div>
                <div class="modal__body ctp-box__body">
                    <div class="ctp-box__tools">
                        <label class="lsearch ctp__find">
                            <span class="sr-only">Search categories</span>
                            <x-ui.icon name="search" />
                            <input type="search" class="input ctp__search" data-ctp-search placeholder="Search categories">
                        </label>
                        <span class="ctp__picked" data-ctp-picked></span>
                    </div>

                    <div class="ctp__cols" data-ctp-cols>
                        <div class="ctp__col">
                            <div class="ctp__col-head">All categories</div>
                            <div class="ctp__list">
                                @forelse($ctpRoots as $ctpRoot)
                                    <button type="button" class="ctp__row{{ $ctpChosenRoot === $ctpRoot['id'] ? ' is-on' : '' }}"
                                            @if($ctpChosenRoot === $ctpRoot['id']) aria-current="true" @endif>
                                        <span class="ctp__row-name">{{ $ctpRoot['name'] }}</span>
                                        <span class="ctp__row-mark" aria-hidden="true">{{ $ctpRoot['leaf'] ? '' : '›' }}</span>
                                    </button>
                                @empty
                                    <p class="ctp__none">No categories yet.</p>
                                @endforelse
                            </div>
                        </div>
                    </div>

                    <div class="ctp__results" data-ctp-results role="listbox" aria-label="Matching categories" hidden></div>
                </div>
            </div>
        </div>
    </div>
</x-ui.field>

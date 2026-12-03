@php
    $count = $listedCount;
    $category = $controls['category'] ?? null;
    $brand = $controls['brand'] ?? null;
    $couriers = $controls['couriers'] ?? [];
    $shared = (string) ($controls['sharedCategory'] ?? '');
    $sendLabel = 'Send new values to ' . $storeName . ' now';
    $line = 'Tick what to change. Anything left unticked stays as each listing has it.';
@endphp
<x-channel.page :title="'Edit ' . number_format($count) . ' ' . ($count === 1 ? 'listing' : 'listings') . ' on ' . $storeName" :line="$line" :trail="[['Products', $backUrl]]">
    <x-slot:actions>
        <x-ui.button :href="$backUrl" variant="ghost">Cancel</x-ui.button>
        <x-ui.button type="submit" name="save_only" value="1" form="be-form">Save only</x-ui.button>
        <x-ui.button type="submit" variant="primary" form="be-form" data-be-save :disabled="! $connected">Save and send</x-ui.button>
    </x-slot:actions>
    @if($missingCount > 0)
        <x-slot:banners>
            <x-ui.banner state="warn">{{ number_format($missingCount) }} of the selected products {{ $missingCount === 1 ? 'is not on this store, so it is' : 'are not on this store, so they are' }} left out.</x-ui.banner>
        </x-slot:banners>
    @endif

<div class="be-page">
    <form method="POST" action="{{ $applyUrl }}" class="be-form" id="be-form" novalidate
          data-bulk-edit
          data-preview-url="{{ $previewUrl }}"
          data-connected="{{ $connected ? '1' : '0' }}">
        @csrf
        <input type="hidden" name="product_list" value="{{ implode(',', $productIds) }}">
        <input type="hidden" name="_return" value="{{ $backUrl }}">

        <div class="pform pform--record pform--main-first">
            <div class="pform__main">
                <section class="sheet sheet--flush be-fields" role="group" aria-label="Fields to change">
                    @foreach($fieldRows as $key => $row)
                        @php $ticked = ($focus ?? null) === $key; @endphp
                        <section @class(['be-field', 'is-on' => $ticked]) data-be-field="{{ $key }}">
                            <label class="be-field__head">
                                <input type="checkbox" class="check be-field__tick" name="changes[{{ $key }}][on]" value="1"
                                       aria-controls="be-body-{{ $key }}" aria-expanded="{{ $ticked ? 'true' : 'false' }}" @checked($ticked)>
                                <span class="be-field__label">{{ $row['label'] }}</span>
                                <span class="be-field__now">{{ $row['now'] !== '' ? $row['now'] : 'Not set' }}</span>
                            </label>
                            <div class="be-field__body" id="be-body-{{ $key }}">
                                @switch($key)
                                @case('markup')
                                    <div class="seg be-seg" role="radiogroup" aria-label="How to change the markup">
                                        <label class="seg__opt be-seg__item"><input type="radio" class="be-seg__radio" name="changes[markup][op]" value="set" checked>Set percent</label>
                                        <label class="seg__opt be-seg__item"><input type="radio" class="be-seg__radio" name="changes[markup][op]" value="add_points">Add points</label>
                                        <label class="seg__opt be-seg__item"><input type="radio" class="be-seg__radio" name="changes[markup][op]" value="set_fixed">Set fixed amount</label>
                                    </div>
                                    <div class="be-row">
                                        <label class="label be-markup__label" for="be-markup-value">
                                            <span class="be-when be-when--set">Percent becomes</span>
                                            <span class="be-when be-when--add_points">Points to add</span>
                                            <span class="be-when be-when--set_fixed">Fixed amount becomes</span>
                                        </label>
                                        <div class="be-row__control">
                                            <span class="be-unit be-when be-when--set_fixed" aria-hidden="true">{{ $currency }}</span>
                                            <input id="be-markup-value" type="number" step="0.01" inputmode="decimal"
                                                   name="changes[markup][value]" class="input mono num be-narrow" autocomplete="off">
                                            <span class="be-unit be-when be-when--set be-when--add_points" aria-hidden="true">%</span>
                                        </div>
                                    </div>
                                    @error('markup')<p class="field__error"><x-ui.icon name="alert" />{{ $message }}</p>@enderror
                                    @break

                                @case('category')
                                    @if($category)
                                        @include('partials.category-tree-pick', [
                                            'name' => 'changes[category][value]',
                                            'id' => 'be-category',
                                            'label' => $storeName . ' category',
                                            'value' => (int) $shared,
                                            'valueLabel' => '',
                                            'channel' => $category['channel'],
                                            'storeId' => (int) $category['storeId'],
                                            'searchUrl' => $category['searchUrl'] ?? null,
                                            'childrenUrl' => $category['childrenUrl'],
                                            'pathUrl' => $category['pathUrl'],
                                            'refreshUrl' => $category['refreshUrl'] ?? null,
                                            'canManage' => true,
                                            'required' => false,
                                        ])
                                        @if(! empty($category['attributesUrl']))
                                            <div class="be-answers"
                                                 data-attributes-fetch
                                                 data-attributes-url="{{ $category['attributesUrl'] }}"
                                                 data-attributes-field="{{ $category['attributesField'] }}"
                                                 data-attributes-source="#be-category-value"
                                                 hidden>
                                                <h3 class="be-answers__title">Answers every product in this category shares</h3>
                                                <div data-attributes-target></div>
                                            </div>
                                        @endif
                                    @endif
                                    @error('category')<p class="field__error"><x-ui.icon name="alert" />{{ $message }}</p>@enderror
                                    @break

                                @case('brand')
                                    <div class="be-brand">
                                        <div class="be-brand__op">
                                            <select class="select" name="changes[brand][op]" aria-label="Brand" data-be-brand-op>
                                                <option value="catalog_brand">Each product's brand in the Master Catalog</option>
                                                <option value="set">Pick a brand</option>
                                                <option value="none">No brand</option>
                                            </select>
                                        </div>
                                        @if(($brand['kind'] ?? '') === 'lazada')
                                            <div class="be-brand__pick" data-be-brand-pick hidden data-brand-picker data-brand-url="{{ $brand['searchUrl'] }}">
                                                <input type="hidden" name="changes[brand][value]" data-brand-id value="">
                                                <input type="hidden" data-brand-none-flag value="0">
                                                <input id="be-brand" class="input" list="be-brand-list" autocomplete="off"
                                                       data-brand-input placeholder="Type to search {{ $storeName }} brands" aria-label="{{ $storeName }} brand">
                                                <datalist id="be-brand-list" data-brand-list></datalist>
                                            </div>
                                        @elseif($brand)
                                            <div class="be-brand__pick gf-combo" data-be-brand-pick hidden
                                                 data-be-combo data-combo-mode="remote" data-combo-plain-label
                                                 data-combo-search-url="{{ $brand['searchUrl'] }}"
                                                 @if(! empty($brand['extraParam']))
                                                     data-combo-extra-param="{{ $brand['extraParam'] }}"
                                                     data-combo-extra-source="#be-category-value"
                                                     data-combo-extra-empty="Pick a category first. Each category has its own brands."
                                                 @endif
                                                 @if(! empty($brand['warm'])) data-combo-warm @endif>
                                                <div class="gf-combo__field">
                                                    <input type="hidden" name="changes[brand][value]" data-combo-value value="">
                                                    <input id="be-brand" type="search" class="input" autocomplete="off" data-combo-input placeholder="Type to search {{ $storeName }} brands" aria-label="{{ $storeName }} brand">
                                                    <div class="gf-combo__results" data-combo-results role="listbox" aria-label="{{ $storeName }} brands" hidden></div>
                                                    <div class="gf-combo__progress" data-combo-progress role="status" aria-live="polite" hidden>
                                                        <span class="gf-combo__bar" aria-hidden="true"></span>
                                                        <span data-combo-progress-text></span>
                                                    </div>
                                                </div>
                                            </div>
                                        @endif
                                    </div>
                                    @error('brand')<p class="field__error"><x-ui.icon name="alert" />{{ $message }}</p>@enderror
                                    @break

                                @case('couriers')
                                    @if($couriers === [])
                                        <p class="note">No couriers yet. Refresh them on the listing page first.</p>
                                    @else
                                        <div class="ch-nl__checks" role="group" aria-label="Couriers">
                                            @foreach($couriers as $c)
                                                <label class="checkline">
                                                    <input type="checkbox" class="check" name="changes[couriers][value][]" value="{{ $c['id'] }}">
                                                    <span>{{ $c['name'] }} <span class="mono ink-3">{{ $c['id'] }}</span></span>
                                                </label>
                                            @endforeach
                                        </div>
                                    @endif
                                    @error('couriers')<p class="field__error"><x-ui.icon name="alert" />{{ $message }}</p>@enderror
                                    @break

                                @default
                                    <div>
                                        <select class="select" name="changes[{{ $key }}][value]" aria-label="{{ $row['label'] }}">
                                            <option value="">None</option>
                                            @foreach($row['options'] ?? [] as $option)
                                                <option value="{{ $option['id'] }}">{{ $option['name'] }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    @error($key)<p class="field__error"><x-ui.icon name="alert" />{{ $message }}</p>@enderror
                            @endswitch
                            </div>
                        </section>
                    @endforeach
                </section>
            </div>

            <aside class="pform__side be-side" aria-label="Preview and save">
                <section class="sheet card be-preview" id="be-preview" tabindex="-1" data-be-preview aria-live="polite" aria-busy="false">
                    @include('channels.bulk-edit._preview')
                </section>
                <section class="sheet card be-sendcard" aria-label="Send">
                    <label @class(['checkline', 'be-check', 'is-off' => ! $connected])>
                        <input type="checkbox" class="check" name="send" value="1" data-be-send @checked($connected) @disabled(! $connected)>
                        <span>{{ $connected ? $sendLabel : $storeName . ' is not connected, so nothing is sent' }}</span>
                    </label>
                    <p class="field__error be-say" role="alert" data-be-say hidden></p>
                </section>
            </aside>
        </div>

        <a class="be-dock" href="#be-preview" data-be-dock>
            <span data-be-dock-text>{{ $dock }}</span>
            <span class="be-dock__go">Preview</span>
        </a>
    </form>

    <div class="modal-backdrop be-run" data-be-run>
        <div class="modal co-modal co-modal--sm ar-modal" role="dialog" aria-modal="true" aria-live="polite" aria-labelledby="be-run-title" data-be-run-modal data-state="running">
            <div class="ar-modal__mark" aria-hidden="true">
                <span class="ar-modal__ring" data-be-run-spinner></span>
                <svg class="ar-modal__glyph ar-modal__glyph--done" data-be-run-done hidden viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.25" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>
                <svg class="ar-modal__glyph ar-modal__glyph--failed" data-be-run-failed hidden viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.25" stroke-linecap="round"><path d="M7 7l10 10M17 7L7 17"/></svg>
            </div>
            <div class="ar-modal__title" id="be-run-title" data-be-run-title>Sending to {{ $storeName }}</div>
            <div class="ar-modal__text" data-be-run-saved></div>
            <div class="ar-modal__text" data-be-run-text></div>
            <div class="ar-modal__foot">
                <button type="button" class="btn btn--secondary" data-be-run-stop>Stop</button>
                <button type="button" class="btn btn--primary" data-be-run-ok hidden>Back to Products</button>
            </div>
        </div>
    </div>
</div>
</div>
</x-channel.page>

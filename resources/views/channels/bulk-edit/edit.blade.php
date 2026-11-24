@extends('layouts.channel')
@section('title', 'Edit listings, ' . $channelName)
@section('breadcrumb', 'Edit listings')

@section('content')
@php
    $count = $listedCount;
    $category = $controls['category'] ?? null;
    $brand = $controls['brand'] ?? null;
    $couriers = $controls['couriers'] ?? [];
    $shared = (string) ($controls['sharedCategory'] ?? '');
    $sendLabel = 'Send new values to ' . $storeName . ' now';
@endphp
<div class="fm-page be-page">
    <div class="fm-head">
        <div class="fm-head__main">
            <a class="fm-back" href="{{ $backUrl }}">
                <x-ui.icon name="chevron-left" size="14" /> Products
            </a>
            <h1 class="fm-title">Edit {{ number_format($count) }} {{ $count === 1 ? 'listing' : 'listings' }} on {{ $storeName }}</h1>
            @if($missingCount > 0)
                <p class="be-page__left-out">{{ number_format($missingCount) }} of the selected {{ $missingCount === 1 ? 'product is' : 'products are' }} not on this store and {{ $missingCount === 1 ? 'is' : 'are' }} left out.</p>
            @endif
        </div>
    </div>

    <form method="POST" action="{{ $applyUrl }}" class="be-form" id="be-form"
          data-bulk-edit
          data-preview-url="{{ $previewUrl }}"
          data-connected="{{ $connected ? '1' : '0' }}">
        @csrf
        <input type="hidden" name="product_list" value="{{ implode(',', $productIds) }}">
        <input type="hidden" name="_return" value="{{ $backUrl }}">

        <div class="be-layout">
            <div class="be-fields" role="group" aria-label="Fields to change">
                @foreach($fieldRows as $key => $row)
                    <section class="be-field" data-be-field="{{ $key }}">
                        <label class="be-field__head">
                            <input type="checkbox" class="cc-check be-field__tick" name="changes[{{ $key }}][on]" value="1"
                                   aria-controls="be-body-{{ $key }}">
                            <span class="be-field__label">{{ $row['label'] }}</span>
                            <span class="be-field__now">{{ $row['now'] !== '' ? $row['now'] : 'Not set' }}</span>
                        </label>
                        <div class="be-field__body" id="be-body-{{ $key }}">
                            @switch($key)
                                @case('markup')
                                    <div class="x-segment be-seg" role="radiogroup" aria-label="How to change the markup">
                                        <label class="x-segment__item be-seg__item"><input type="radio" class="be-seg__radio" name="changes[markup][op]" value="set" checked>Set percent</label>
                                        <label class="x-segment__item be-seg__item"><input type="radio" class="be-seg__radio" name="changes[markup][op]" value="add_points">Add points</label>
                                        <label class="x-segment__item be-seg__item"><input type="radio" class="be-seg__radio" name="changes[markup][op]" value="set_fixed">Set fixed amount</label>
                                    </div>
                                    <div class="be-row">
                                        <label class="fm-label be-markup__label" for="be-markup-value">
                                            <span class="be-when be-when--set">Percent becomes</span>
                                            <span class="be-when be-when--add_points">Points to add</span>
                                            <span class="be-when be-when--set_fixed">Fixed amount becomes</span>
                                        </label>
                                        <div class="be-row__control">
                                            <span class="be-unit be-when be-when--set_fixed" aria-hidden="true">₱</span>
                                            <input id="be-markup-value" type="number" step="0.01" inputmode="decimal"
                                                   name="changes[markup][value]" class="x-input fm-input--num be-narrow" autocomplete="off">
                                            <span class="be-unit be-when be-when--set be-when--add_points" aria-hidden="true">%</span>
                                        </div>
                                    </div>
                                    @error('markup')<div class="fm-error">{{ $message }}</div>@enderror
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
                                                <h3 class="fm-sub__title">Answers every product in this category shares</h3>
                                                <div data-attributes-target></div>
                                            </div>
                                        @endif
                                    @endif
                                    @error('category')<div class="fm-error">{{ $message }}</div>@enderror
                                    @break

                                @case('brand')
                                    <div class="be-brand">
                                        <div class="x-select-wrap be-brand__op">
                                            <select class="x-input" name="changes[brand][op]" aria-label="Brand" data-be-brand-op>
                                                <option value="catalog_brand">Each product's brand in the Master Catalog</option>
                                                <option value="set">Pick a brand</option>
                                                <option value="none">No brand</option>
                                            </select>
                                            <x-ui.icon name="chevron-down" size="14" class="x-select-wrap__chevron" />
                                        </div>
                                        @if(($brand['kind'] ?? '') === 'lazada')
                                            <div class="be-brand__pick" data-be-brand-pick hidden data-brand-picker data-brand-url="{{ $brand['searchUrl'] }}">
                                                <input type="hidden" name="changes[brand][value]" data-brand-id value="">
                                                <input type="hidden" data-brand-none-flag value="0">
                                                <input id="be-brand" class="x-input" list="be-brand-list" autocomplete="off"
                                                       data-brand-input placeholder="Type to search {{ $storeName }} brands" aria-label="{{ $storeName }} brand">
                                                <datalist id="be-brand-list" data-brand-list></datalist>
                                            </div>
                                        @elseif($brand)
                                            <div class="be-brand__pick gf-combo" data-be-brand-pick hidden
                                                 data-category-combo data-combo-mode="remote" data-combo-plain-label
                                                 data-combo-search-url="{{ $brand['searchUrl'] }}"
                                                 @if(! empty($brand['extraParam']))
                                                     data-combo-extra-param="{{ $brand['extraParam'] }}"
                                                     data-combo-extra-source="#be-category-value"
                                                     data-combo-extra-empty="Pick a category first. Each category has its own brands."
                                                 @endif
                                                 @if(! empty($brand['warm'])) data-combo-warm @endif>
                                                <div class="gf-combo__field">
                                                    <input type="hidden" name="changes[brand][value]" data-combo-value value="">
                                                    @if(! empty($brand['labelStore']))
                                                        <input type="hidden" name="changes[brand][name]" value="" data-combo-label-store>
                                                    @endif
                                                    <x-ui.input id="be-brand" type="search" autocomplete="off" data-combo-input
                                                                placeholder="Type to search {{ $storeName }} brands" aria-label="{{ $storeName }} brand" />
                                                    <div class="gf-combo__results" data-combo-results role="listbox" aria-label="{{ $storeName }} brands" hidden></div>
                                                    <div class="gf-combo__progress" data-combo-progress role="status" aria-live="polite" hidden>
                                                        <span class="gf-combo__bar" aria-hidden="true"></span>
                                                        <span data-combo-progress-text></span>
                                                    </div>
                                                </div>
                                            </div>
                                        @endif
                                    </div>
                                    @error('brand')<div class="fm-error">{{ $message }}</div>@enderror
                                    @break

                                @case('couriers')
                                    @if($couriers === [])
                                        <p class="be-none">No couriers yet. Refresh them on the listing page first.</p>
                                    @else
                                        <div class="gf-checks" role="group" aria-label="Couriers">
                                            @foreach($couriers as $c)
                                                <label class="gf-check">
                                                    <input type="checkbox" class="cc-check" name="changes[couriers][value][]" value="{{ $c['id'] }}">
                                                    <span class="gf-check__name">{{ $c['name'] }}</span>
                                                    <span class="gf-check__id">{{ $c['id'] }}</span>
                                                </label>
                                            @endforeach
                                        </div>
                                    @endif
                                    @error('couriers')<div class="fm-error">{{ $message }}</div>@enderror
                                    @break

                                @default
                                    <div class="x-select-wrap">
                                        <select class="x-input" name="changes[{{ $key }}][value]" aria-label="{{ $row['label'] }}">
                                            <option value="">None</option>
                                            @foreach($row['options'] ?? [] as $option)
                                                <option value="{{ $option['id'] }}">{{ $option['name'] }}</option>
                                            @endforeach
                                        </select>
                                        <x-ui.icon name="chevron-down" size="14" class="x-select-wrap__chevron" />
                                    </div>
                                    @error($key)<div class="fm-error">{{ $message }}</div>@enderror
                            @endswitch
                        </div>
                    </section>
                @endforeach
            </div>

            <aside class="be-side" aria-label="Preview and save">
                <div class="be-preview" data-be-preview aria-live="polite" aria-busy="false">
                    @include('channels.bulk-edit._preview')
                </div>

                <label class="be-check be-check--below" data-be-below @if(empty($preview['below_cost'])) hidden @endif>
                    <input type="checkbox" class="cc-check" name="accept_below_cost" value="1" data-be-below-tick>
                    <span>Change those too</span>
                </label>
                @error('accept_below_cost')<div class="fm-error">{{ $message }}</div>@enderror

                <label class="be-check{{ $connected ? '' : ' is-off' }}">
                    <input type="checkbox" class="cc-check" name="send" value="1" data-be-send @disabled(! $connected)>
                    <span>{{ $connected ? $sendLabel : $storeName . ' is not connected, so nothing is sent' }}</span>
                </label>

                <div class="be-actions">
                    <a class="fm-cancel" href="{{ $backUrl }}">Cancel</a>
                    <span class="be-actions__spring"></span>
                    <button type="submit" name="save_only" value="1" class="x-btn x-btn--secondary x-btn--md" data-be-save-only hidden>Save only</button>
                    <button type="submit" class="x-btn x-btn--primary x-btn--md" data-be-save>
                        <span data-be-save-label>Save</span>
                    </button>
                </div>
                <p class="be-say" role="alert" data-be-say hidden></p>
            </aside>
        </div>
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
                <button type="button" class="x-btn x-btn--secondary" data-be-run-stop>Stop</button>
                <button type="button" class="x-btn x-btn--primary" data-be-run-ok hidden>Back to Products</button>
            </div>
        </div>
    </div>
</div>
@endsection

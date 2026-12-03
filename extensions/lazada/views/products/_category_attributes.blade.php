@php
    $canManage = $canManage ?? true;
@endphp

@if(!empty($attributes))
    @if($template && $template->fetched_at)
        <p class="note chp-note">Last read from Lazada <span class="mono">{{ $template->fetched_at->format('Y-m-d H:i') }}</span>.</p>
    @endif

    <div class="chp-attrs">
        @foreach($attributes as $attribute)
            @php
                $key = (string) ($attribute['key'] ?? '');
            @endphp
            @continue(strtolower(trim($key)) === 'brand')
            @continue(\Extensions\Lazada\Services\Lazada\LazadaAttributes::isAutoFilledAttributeKey($key)
                && (trim((string) ($saved[$key] ?? '')) === '' || str_starts_with((string) ($saved[$key] ?? ''), '__map:')))
            @php
                $value = old('attributes.' . $key, $saved[$key] ?? '');
                $options = $attribute['options'] ?? [];
                $isSelect = is_array($options) && count($options) > 0;
                $controlId = 'attr-' . \Illuminate\Support\Str::slug($key, '-');

                $isMapped = str_starts_with((string) $value, '__map:');
                $mappedField = $isMapped ? substr((string) $value, 6) : '';
                $typedValue = $isMapped ? '' : $value;
            @endphp
            <div @class(['field', 'chp-attr', 'lz-attr--wide' => ! $isSelect])>
                <span class="label">
                <label for="{{ $controlId }}">
                        {{ $attribute['name'] }}
</label>
                    @if(!empty($attribute['required']))<span class="req" aria-hidden="true">*</span><span class="sr-only">(required)</span>@endif
                    <span class="chp-attr__key">{{ $key }}</span>
                </span>

                <div class="lz-attr__control">
                    @if($isSelect)
                        <select id="{{ $controlId }}" name="attributes[{{ $key }}]" class="select" @disabled(!$canManage)>
                                <option value="">Not set</option>
                                @foreach($options as $option)
                                    @php
                                        $variationValue = is_array($option)
                                            ? (string) ($option['name'] ?? $option['label'] ?? $option['value'] ?? '')
                                            : (string) $option;
                                    @endphp
                                    <option value="{{ $variationValue }}" @selected((string) $value === $variationValue)>{{ $variationValue }}</option>
                                @endforeach
                            </select>
                    @else
                        <div class="lz-attr__mode" data-attr-row>
                            <select class="select" data-attr-mode aria-label="How {{ $attribute['name'] }} is filled in" @disabled(!$canManage)>
                                    <option value="manual" @selected(!$isMapped)>Type a value</option>
                                    <option value="product_field" @selected($isMapped)>Read it off the product</option>
                                </select>

                            <div class="lz-attr__value">
                                <input id="{{ $controlId }}" class="input" data-attr-manual data-attr-manual-box
                                       value="{{ $typedValue }}" placeholder="Not set"
                                       aria-label="{{ $attribute['name'] }}"
                                       @disabled(!$canManage) @if($isMapped) hidden @endif>

                                <select data-attr-field-box @unless($isMapped) hidden @endunless class="select" data-attr-field aria-label="Which product field {{ $attribute['name'] }} is read from" @disabled(!$canManage)>
                                        <option value="">Pick a product field</option>
                                        @foreach($catalogSourceFields as $fieldKey => $fieldLabel)
                                            <option value="{{ $fieldKey }}" @selected($isMapped && $mappedField === $fieldKey)>{{ $fieldLabel }}</option>
                                        @endforeach
                                    </select>
                            </div>

                            <input type="hidden" name="attributes[{{ $key }}]" data-attr-value value="{{ $value }}">
                        </div>
                    @endif

                    @if($errors->has('attributes.' . $key))
                        <p class="field__error"><x-ui.icon name="alert" />{{ $errors->first('attributes.' . $key) }}</p>
                    @endif
                </div>
            </div>
        @endforeach
    </div>
@endif

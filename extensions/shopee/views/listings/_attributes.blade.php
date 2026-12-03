@php
    $canManage = $canManage ?? true;
@endphp

@if(!empty($attributes))
    @if($template && $template->fetched_at)
        <p class="note chp-note">Last read from Shopee <span class="mono">{{ $template->fetched_at->format('Y-m-d H:i') }}</span>.</p>
    @endif

    <div class="chp-attrs">
        @foreach($attributes as $attribute)
            @php
                $key = (string) ($attribute['key'] ?? '');
                $value = old('attributes.' . $key, $saved[$key] ?? '');
                $options = $attribute['options'] ?? [];
                $isSelect = is_array($options) && count($options) > 0;
                $controlId = 'attr-' . \Illuminate\Support\Str::slug($key, '-');
                $attrError = $errors->first('attributes.' . $key);
            @endphp
            <div class="field chp-attr">
                <span class="label">
                    <label for="{{ $controlId }}">{{ $attribute['name'] }}</label>
                    @if(!empty($attribute['required']))<span class="req" aria-hidden="true">*</span><span class="sr-only">(required)</span>@endif
                    <span class="chp-attr__key">{{ ctype_digit($key) ? 'Shopee attribute ' . $key : $key }}</span>
                </span>
                @if($isSelect)
                    <select id="{{ $controlId }}" name="attributes[{{ $key }}]" class="select" @disabled(!$canManage)>
                        <option value="">Not set</option>
                        @foreach($options as $option)
                            @php
                                $variationValue = is_array($option)
                                    ? (string) ($option['original_value_name'] ?? $option['display_value_name'] ?? $option['value_name'] ?? $option['name'] ?? $option['value'] ?? '')
                                    : (string) $option;
                            @endphp
                            <option value="{{ $variationValue }}" @selected((string) $value === $variationValue)>{{ $variationValue }}</option>
                        @endforeach
                    </select>
                @else
                    <input id="{{ $controlId }}" name="attributes[{{ $key }}]" class="input"
                           value="{{ $value }}" placeholder="Not set" @disabled(!$canManage)>
                @endif
                @if($attrError)
                    <p class="field__error"><x-ui.icon name="alert" />{{ $attrError }}</p>
                @endif
            </div>
        @endforeach
    </div>
@endif

{{-- A listing field in the kit's field frame: the label with its required mark, the help mark
     and the "filled from store defaults" mark (the mark slot), the control, and its error. --}}
@props(['label' => null, 'for' => null, 'name' => null, 'required' => false, 'hint' => null, 'errorKey' => null])
@php
    $key = $errorKey ?? ($name !== null ? trim(str_replace(['[]', '[', ']'], ['', '.', ''], $name), '.') : null);
    $message = $key ? $errors->first($key) : null;
    $controlId = $for ?? ($name ? 'f-'.\Illuminate\Support\Str::slug($name, '-') : null);
@endphp
<div {{ $attributes->class('field') }}>
    @if($label !== null || isset($mark))
        <span class="label">
            @if($label !== null)<label @if($controlId) for="{{ $controlId }}" @endif>{{ $label }}</label>@endif
            @if($required)<span class="req" data-required-marker aria-hidden="true">*</span><span class="sr-only">(required)</span>@endif
            @if($hint)<button type="button" class="help" data-tip="{{ $hint }}" aria-label="About {{ $label }}: {{ $hint }}">?</button>@endif
            {{ $mark ?? '' }}
        </span>
    @endif
    {{ $slot }}
    @if($message)<p class="field__error" @if($controlId) id="{{ $controlId }}-error" @endif><x-ui.icon name="alert" />{{ $message }}</p>@endif
</div>

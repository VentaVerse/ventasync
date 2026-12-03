@props([
    'name',
    'id' => null,
    'label' => null,
    'hint' => null,
    'channel' => null,
    'store' => null,
    'length' => 0,
    'canReveal' => false,
    'disabled' => false,
    'required' => false,
    'placeholder' => null,
])

@php
    $id = $id ?? 'cred-' . str_replace('_', '-', $name);
    $stored = (int) $length > 0;
    $dots = str_repeat('•', min((int) $length, 48));
    $error = ($errors ?? new \Illuminate\Support\ViewErrorBag)->first($name) ?: null;
    $bind = $stored && $canReveal
        ? json_encode(['channel' => $channel, 'store' => $store, 'field' => $name, 'mask' => $dots])
        : null;
@endphp

{{-- Keep the x-data payload on one line; newlines break Blade's component tokenizer. --}}
<div class="field ch-cred" @if($bind) x-data="credentialField({{ $bind }})" @endif>
    @if($label !== null)
        <span class="label">
            <label for="{{ $id }}">{{ $label }}</label>
            @if($required)<span class="req" aria-hidden="true">*</span>@endif
            @if($hint)<button type="button" class="help" data-tip="{{ $hint }}" aria-label="About {{ $label }}: {{ $hint }}">?</button>@endif
        </span>
    @endif
    <div class="ch-cred__box">
        <input
            id="{{ $id }}"
            name="{{ $name }}"
            type="password"
            autocomplete="off"
            spellcheck="false"
            class="input mono ch-cred__input"
            @disabled($disabled)
            @required($required && ! $stored)
            @readonly($stored)
            value="{{ $stored ? $dots : '' }}"
            @if(! $stored && $placeholder) placeholder="{{ $placeholder }}" @endif
            @if($error) aria-invalid="true" aria-describedby="{{ $id }}-error" @endif
            data-credential-mask="{{ $stored ? '1' : '0' }}"
            x-ref="input">

        @if($bind)
            <button type="button" class="btn btn--secondary btn--row ch-cred__eye"
                    x-show="! edited"
                    x-ref="toggle"
                    @click="toggle()"
                    :aria-pressed="shown ? 'true' : 'false'"
                    :aria-label="shown ? 'Hide {{ $label ?? $name }}' : 'View and edit {{ $label ?? $name }}'"
                    :disabled="busy">
                <template x-if="! shown"><x-ui.icon name="eye" /></template>
                <template x-if="shown"><x-ui.icon name="lock" /></template>
                <span class="ch-cred__eye-label" x-text="shown ? 'Hide' : 'View and edit'">View and edit</span>
            </button>
        @endif
    </div>

    @if($stored)
        <p class="note ch-cred__meta">
            <span class="mono">{{ number_format($length) }}</span> stored characters
            @if($canReveal)
                <span aria-hidden="true">&middot;</span>
                <span x-show="! edited">read-only until you choose to edit</span>
                <span x-show="edited" x-cloak>edited, not yet saved</span>
            @endif
        </p>
    @endif
    @if($error)
        <p class="field__error" id="{{ $id }}-error"><x-ui.icon name="alert" />{{ $error }}</p>
    @endif
</div>

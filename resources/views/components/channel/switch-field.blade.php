{{-- An on/off setting drawn as a field row: the label (with its help mark) and the kit switch.
     The hidden 0 companion means an off switch still sends its name. --}}
@props(['name', 'label', 'id' => null, 'help' => null, 'checked' => false, 'disabled' => false])
@php
    $id ??= 'f-'.trim(preg_replace('/[^A-Za-z0-9]+/', '-', $name), '-');
    $on = (bool) old($name, $checked);
@endphp
<div {{ $attributes->class('field ch-switch-field') }}>
    <span class="label">
        <label for="{{ $id }}">{{ $label }}</label>
        @if($help)<button type="button" class="help" data-tip="{{ $help }}" aria-label="About {{ $label }}: {{ $help }}">?</button>@endif
    </span>
    <label class="switch ch-store-switch" for="{{ $id }}">
        <input type="hidden" name="{{ $name }}" value="0">
        <input type="checkbox" role="switch" id="{{ $id }}" name="{{ $name }}" value="1" @checked($on) @disabled($disabled)>
        <span class="switch__track" aria-hidden="true"></span>
        <span class="sr-only">{{ $label }}</span>
    </label>
</div>

{{-- The control for an on/off state. It never saves by itself; it rides the page's save. The
     hidden 0 companion means an off switch still sends its name. hideLabel keeps the label for
     screen readers only, where a field's own label already names the switch. --}}
@props(['name', 'label', 'checked' => false, 'id' => null, 'value' => '1', 'hideLabel' => false])
@php
    $id ??= 'f-'.trim(preg_replace('/[^A-Za-z0-9]+/', '-', $name), '-');
    $key = trim(str_replace(['[]', '[', ']'], ['', '.', ''], $name), '.');
    $on = (bool) old($key, $checked);
@endphp
<label class="switch" for="{{ $id }}">
    <input type="hidden" name="{{ $name }}" value="0"{!! $attributes->has('form') ? ' form="'.e($attributes->get('form')).'"' : '' !!}>
    <input {{ $attributes->merge(['type' => 'checkbox', 'role' => 'switch', 'id' => $id, 'name' => $name, 'value' => $value]) }} @checked($on)>
    <span class="switch__track" aria-hidden="true"></span>
    @if ($hideLabel)<span class="sr-only">{{ $label }}</span>@else<span>{{ $label }}</span>@endif
</label>

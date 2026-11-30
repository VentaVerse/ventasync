{{-- A text input with its label. Money, quantities, ids and dates take mono; money and
     quantities also num (right-aligned). prefix and suffix are affixes inside the box, such as
     the currency symbol from the money helper. size="row" is the 32px row input. The error
     comes from the validation bag under the field's name unless one is given. --}}
@props([
    'name',
    'label' => null,
    'type' => 'text',
    'value' => null,
    'id' => null,
    'required' => false,
    'help' => null,
    'mono' => false,
    'num' => false,
    'prefix' => null,
    'suffix' => null,
    'size' => null,
    'error' => null,
])
@php
    $id ??= 'f-'.trim(preg_replace('/[^A-Za-z0-9]+/', '-', $name), '-');
    $key = trim(str_replace(['[]', '[', ']'], ['', '.', ''], $name), '.');
    $bag = $errors ?? new \Illuminate\Support\ViewErrorBag;
    $error ??= $bag->first($key) ?: null;
    $errorId = $id.'-error';
    $keepsOld = ! in_array($type, ['password', 'file'], true);
    $current = $keepsOld ? old($key, $value) : null;
    $readonly = (bool) $attributes->get('readonly');
    $classes = 'input'.($mono ? ' mono' : '').($num ? ' num' : '').($size === 'row' ? ' input--row' : '');
    $control = $attributes->class($classes)->merge([
        'type' => $type,
        'id' => $id,
        'name' => $name,
        'value' => $current,
        'required' => $required,
        'aria-invalid' => $error ? 'true' : null,
        'aria-describedby' => $error ? $errorId : null,
    ]);
@endphp
<x-ui.field :for="$id" :label="$label" :required="$required" :help="$help" :error="$error" :error-id="$errorId">
    @if ($prefix !== null || $suffix !== null)
        <div @class(['affix', 'affix--row' => $size === 'row', 'affix--ro' => $readonly, 'is-invalid' => $error])>
            @if ($prefix !== null)<span class="affix__part" aria-hidden="true">{{ $prefix }}</span>@endif
            <input {{ $control }}>
            @if ($suffix !== null)<span class="affix__part" aria-hidden="true">{{ $suffix }}</span>@endif
        </div>
    @else
        <input {{ $control }}>
    @endif
</x-ui.field>

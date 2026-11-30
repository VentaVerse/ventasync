{{-- A native select with its label. options: value => label. stale: a label for a current value
     that is not among the options (a deleted record), drawn as a disabled, selected option, so
     the select never falls back to its first option unseen. --}}
@props([
    'name',
    'label' => null,
    'options' => [],
    'value' => null,
    'id' => null,
    'required' => false,
    'help' => null,
    'placeholder' => null,
    'size' => null,
    'error' => null,
    'stale' => null,
])
@php
    $id ??= 'f-'.trim(preg_replace('/[^A-Za-z0-9]+/', '-', $name), '-');
    $key = trim(str_replace(['[]', '[', ']'], ['', '.', ''], $name), '.');
    $bag = $errors ?? new \Illuminate\Support\ViewErrorBag;
    $error ??= $bag->first($key) ?: null;
    $errorId = $id.'-error';
    $current = (string) old($key, $value);
@endphp
<x-ui.field :for="$id" :label="$label" :required="$required" :help="$help" :error="$error" :error-id="$errorId">
    <select {{ $attributes->class(['select', 'select--row' => $size === 'row'])->merge([
        'id' => $id,
        'name' => $name,
        'required' => $required,
        'aria-invalid' => $error ? 'true' : null,
        'aria-describedby' => $error ? $errorId : null,
    ]) }}>
        @if ($placeholder !== null)<option value="">{{ $placeholder }}</option>@endif
        @if ($stale !== null)<option value="{{ $current }}" disabled selected>{{ $stale }}</option>@endif
        @foreach ($options as $optionValue => $optionLabel)
            <option value="{{ $optionValue }}" @selected($current === (string) $optionValue)>{{ $optionLabel }}</option>
        @endforeach
    </select>
</x-ui.field>

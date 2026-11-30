{{-- A button, or a link drawn as one when href is given.
     variant: primary (the one main action of a view), secondary, ghost, danger (a ghost in bad,
     for menus, bulk bars and a row's own Remove) or danger-confirm (a confirm modal's button).
     size: default or row. icon: a leading icon; with no label, pass label for aria-label. --}}
@props([
    'variant' => 'secondary',
    'size' => null,
    'icon' => null,
    'href' => null,
    'type' => 'button',
    'label' => null,
    'busy' => false,
])
@php
    $iconOnly = $slot->isEmpty();
    $classes = 'btn btn--'.$variant.($size === 'row' ? ' btn--row' : '').($iconOnly ? ' btn--icon' : '');
@endphp
@if ($href !== null)
<a href="{{ $href }}" {{ $attributes->class($classes)->merge(['aria-label' => $iconOnly ? $label : null]) }}>
    <x-ui.icon :name="$icon" />{{ $slot }}
</a>
@else
<button type="{{ $type }}" {{ $attributes->class($classes)->merge(['aria-label' => $iconOnly ? $label : null, 'aria-busy' => $busy ? 'true' : null]) }}>
    <x-ui.icon name="loader" class="icon btn__spin" /><x-ui.icon :name="$icon" />{{ $slot }}
</button>
@endif

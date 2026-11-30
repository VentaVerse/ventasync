{{-- One item of a menu: a link with href, or a button (type submit inside a form). danger marks
     the destructive item, which comes last after a <hr class="menu__sep">. --}}
@props(['href' => null, 'icon' => null, 'danger' => false, 'type' => 'button'])
@if ($href !== null)
<a href="{{ $href }}" {{ $attributes->class(['menu__item', 'menu__item--bad' => $danger]) }}><x-ui.icon :name="$icon" />{{ $slot }}</a>
@else
<button type="{{ $type }}" {{ $attributes->class(['menu__item', 'menu__item--bad' => $danger]) }}><x-ui.icon :name="$icon" />{{ $slot }}</button>
@endif

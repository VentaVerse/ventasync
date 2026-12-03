{{-- The kit's help mark: a ? that shows its text as a tip. --}}
@props(['label' => 'More information'])
@php $tip = trim(strip_tags((string) $slot)); @endphp
<button type="button" {{ $attributes->class('help') }} data-tip="{{ $tip }}" aria-label="{{ $label }}: {{ $tip }}">?</button>

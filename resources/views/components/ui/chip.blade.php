{{-- A name in a pill, such as a person given access. remove labels its x button, which carries
     data-chip-remove for the page's script; without it the chip has no x. strong fills it in
     the brand wash, for the higher of two levels. --}}
@props(['label', 'remove' => null, 'strong' => false])
<span {{ $attributes->class(['chip', 'chip--strong' => $strong]) }} data-chip>
    <span class="chip__label">{{ $label }}</span>
    @if ($remove !== null)
        <button type="button" class="chip__x" aria-label="{{ $remove }}" data-chip-remove><x-ui.icon name="x" /></button>
    @endif
</span>

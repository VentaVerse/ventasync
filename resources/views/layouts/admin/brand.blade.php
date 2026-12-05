{{-- The brand row's link: the app's logo alone when one is given (an image URL, or [url, width,
     height, srcset] to draw it at that size; the name is its alt), else the first letter of its
     name as a mark, then the name. --}}
@props(['home', 'brand', 'logo' => null])
@php
    $logoShape = is_array($logo) ? $logo : ['url' => $logo];
    $logoSized = ! empty($logoShape['width']) && ! empty($logoShape['height']);
    $logoAttrs = new \Illuminate\View\ComponentAttributeBag(array_map('e', array_filter([
        'class' => 'nav__logo',
        'src' => $logoShape['url'] ?? null,
        'srcset' => $logoShape['srcset'] ?? null,
        'width' => $logoSized ? (int) $logoShape['width'] : null,
        'height' => $logoSized ? (int) $logoShape['height'] : null,
        'alt' => $brand,
    ], fn ($v) => $v !== null && $v !== '')));
@endphp
<a {{ $attributes->class(['nav__home']) }} href="{{ $home }}">
    @if (filled($logoShape['url'] ?? null))
        <img {{ $logoAttrs }}>
    @else
        <span class="nav__mark" aria-hidden="true">{{ mb_strtoupper(mb_substr($brand, 0, 1)) }}</span>
        <span class="nav__name">{{ $brand }}</span>
    @endif
</a>

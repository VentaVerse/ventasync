{{-- The brand row's link: the app's logo alone on a light plate when one is given (an image URL;
     the name is its alt), else the first letter of its name as a mark, then the name. --}}
@props(['home', 'brand', 'logo' => null])
<a {{ $attributes->class(['nav__home']) }} href="{{ $home }}">
    @if (filled($logo))
        <span class="nav__plate"><img class="nav__logo" src="{{ $logo }}" alt="{{ $brand }}"></span>
    @else
        <span class="nav__mark" aria-hidden="true">{{ mb_strtoupper(mb_substr($brand, 0, 1)) }}</span>
        <span class="nav__name">{{ $brand }}</span>
    @endif
</a>

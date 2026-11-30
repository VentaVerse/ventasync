{{-- One level of the nav, from the layout's nav entries. A parent with children is a button that
     opens its list (one open at a time per level); the active entry's ancestors start open. --}}
@props(['items', 'depth' => 1, 'active' => null, 'trail' => []])
@foreach ($items as $item)
    @php
        $children = $item['children'] ?? [];
        $isActive = $item['key'] === $active;
        $inTrail = in_array($item['key'], $trail, true);
        $subId = 'nav-'.preg_replace('/[^A-Za-z0-9_-]+/', '-', $item['key']);
    @endphp
    <li class="nav__item">
        @if ($children !== [])
            <button type="button" class="nav__link{{ $inTrail || $isActive ? ' is-trail' : '' }}" aria-expanded="{{ $inTrail || $isActive ? 'true' : 'false' }}" aria-controls="{{ $subId }}" data-nav-toggle>
                @if ($depth === 1)
                    @if (($item['icon'] ?? null) !== null)<x-ui.icon :name="$item['icon']" />@else<span class="nav__gap" aria-hidden="true"></span>@endif
                @endif
                <span class="nav__label">{{ $item['label'] }}</span>
                <x-ui.icon name="chevron-right" class="icon nav__chev" />
            </button>
            <ul class="nav__sub" id="{{ $subId }}"{!! $inTrail || $isActive ? '' : ' hidden' !!}>
                @if ($item['url'] !== null)
                    <li class="nav__item">
                        <a href="{{ $item['url'] }}" class="nav__link{{ $isActive ? ' is-active' : '' }}"{!! $isActive ? ' aria-current="page"' : '' !!}><span class="nav__label">{{ $item['label'] }}</span></a>
                    </li>
                @endif
                <x-layouts::admin.nav-items :items="$children" :depth="$depth + 1" :active="$active" :trail="$trail" />
            </ul>
        @else
            <a href="{{ $item['url'] }}" class="nav__link{{ $isActive ? ' is-active' : '' }}"{!! $isActive ? ' aria-current="page"' : '' !!}>
                @if ($depth === 1)
                    @if (($item['icon'] ?? null) !== null)<x-ui.icon :name="$item['icon']" />@else<span class="nav__gap" aria-hidden="true"></span>@endif
                @endif
                <span class="nav__label">{{ $item['label'] }}</span>
            </a>
        @endif
    </li>
@endforeach

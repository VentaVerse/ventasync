{{-- One level of the nav, from the layout's nav entries. A parent with children is a button that
     opens its list (one open at a time per level); the active entry's ancestors start open.
     An entry's badge is a count shown at its end ("12 waiting", or badgeLabel in place of
     waiting); a closed parent shows its own badge, else the sum of its entries' badges. --}}
@props(['items', 'depth' => 1, 'active' => null, 'trail' => []])
@php
    $countOf = function (array $item) use (&$countOf): int {
        if (isset($item['badge'])) {
            return max(0, (int) $item['badge']);
        }

        return array_sum(array_map($countOf, $item['children'] ?? []));
    };
@endphp
@foreach ($items as $item)
    @php
        $children = $item['children'] ?? [];
        $count = $countOf($item);
        $countWord = (string) ($item['badgeLabel'] ?? 'waiting');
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
                @if ($count > 0)<x-ui.badge state="count" class="nav__count"><span aria-hidden="true">{{ $count > 99 ? '99+' : $count }}</span><span class="sr-only">{{ $count }} {{ $countWord }}</span></x-ui.badge>@endif
                <x-ui.icon name="chevron-right" class="icon nav__chev" />
            </button>
            <div class="nav__fold" id="{{ $subId }}"{!! $inTrail || $isActive ? '' : ' inert' !!}><ul class="nav__sub">
                @if ($item['url'] !== null)
                    <li class="nav__item">
                        <a href="{{ $item['url'] }}" class="nav__link{{ $isActive ? ' is-active' : '' }}"{!! $isActive ? ' aria-current="page"' : '' !!}><span class="nav__label">{{ $item['label'] }}</span>@if ((int) ($item['badge'] ?? 0) > 0)<x-ui.badge state="count" class="nav__count"><span aria-hidden="true">{{ $item['badge'] > 99 ? '99+' : (int) $item['badge'] }}</span><span class="sr-only">{{ (int) $item['badge'] }} {{ $countWord }}</span></x-ui.badge>@endif</a>
                    </li>
                @endif
                <x-layouts::admin.nav-items :items="$children" :depth="$depth + 1" :active="$active" :trail="$trail" />
            </ul></div>
        @else
            <a href="{{ $item['url'] }}" class="nav__link{{ $isActive ? ' is-active' : '' }}"{!! $isActive ? ' aria-current="page"' : '' !!}>
                @if ($depth === 1)
                    @if (($item['icon'] ?? null) !== null)<x-ui.icon :name="$item['icon']" />@else<span class="nav__gap" aria-hidden="true"></span>@endif
                @endif
                <span class="nav__label">{{ $item['label'] }}</span>
                @if ($count > 0)<x-ui.badge state="count" class="nav__count"><span aria-hidden="true">{{ $count > 99 ? '99+' : $count }}</span><span class="sr-only">{{ $count }} {{ $countWord }}</span></x-ui.badge>@endif
            </a>
        @endif
    </li>
@endforeach

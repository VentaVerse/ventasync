{{-- A menu with a search field over its items, for a long list of choices such as people. One
     instance serves every button that names it in aria-controls (with data-menu). On open the
     field is cleared and focused; typing hides the items that do not match (an item's
     data-search, else its text); Down and Up move into the list, Enter picks the first match,
     Esc closes. The page fills the items on ui:menu-open, dispatched on the menu with the
     opening button as detail.opener, using .menu__item buttons (.menu__item--two with
     .menu__item-main and .menu__item-sub for a second line). none shows when nothing matches,
     empty when the list has no items. --}}
@props(['id', 'search' => 'Search', 'none' => 'No matches', 'empty' => 'Nothing to pick'])
<div {{ $attributes->class('menu menu--search') }} id="{{ $id }}" hidden data-search-menu data-none="{{ $none }}" data-empty="{{ $empty }}">
    <div class="menu__search">
        <x-ui.icon name="search" />
        <input type="search" class="menu__search-input" aria-label="{{ $search }}" placeholder="{{ $search }}"
            autocomplete="off" spellcheck="false" enterkeyhint="go" data-menu-search data-dirty-ignore>
    </div>
    <div class="menu__list" data-menu-list>{{ $slot }}</div>
    <p class="menu__none" data-menu-none hidden></p>
</div>

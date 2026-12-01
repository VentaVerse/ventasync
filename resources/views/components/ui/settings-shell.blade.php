{{-- The settings shell: a list of every setting on the left, searchable, and the current setting's
     own page on the right, in its pane. It wraps the page's content; each setting stays a page of
     its own, at its own address, with its own form and save.

     groups: the app's settings, in order, each [label, items]. Each item is
       - key: its id, unique across groups;
       - label: its name, word for word the pane's title;
       - line: one sentence on what it holds;
       - icon: a kit icon name, drawn in the row's tile;
       - keywords: further words the search matches (a list, or one string);
       - url: its page;
       - current: true for the setting this page shows;
       - elsewhere: for a setting kept in another part of the app, a short note naming where
         ("In Extensions"); the row is a plain link out, drawn with the note in place of its line.
     The search covers every item's label, line and keywords, in every group.

     title: the list's heading and the back link's words.
     listUrl: the list's own page, which the back link opens.
     landing: true on the list's own page. On a phone the list and the pane are two pages: the
       landing page shows only the list, every other page only its pane under the back link. On a
       wider screen both always show and the back link is hidden.
     heading and line: the pane's title and one sentence under it, drawn as the pane's page
       header with the actions slot beside them. Leave heading out for a page that draws its own.
     The pane holds the page's content: <x-ui.settings-sheet> for each block of settings. --}}
@props([
    'groups' => [],
    'title' => 'Settings',
    'listUrl' => null,
    'landing' => false,
    'heading' => null,
    'line' => null,
])
@php
    $searchId = 'set-results-'.substr(md5($title), 0, 6);
@endphp
<div {{ $attributes->class(['set-shell', $landing ? 'set-shell--landing' : 'set-shell--pane']) }} data-settings-shell>
    <div class="set-shell__list">
        <h2 class="set-shell__title">{{ $title }}</h2>
        <div class="set-search" role="search">
            <x-ui.icon name="search" />
            <input type="search" class="set-search__input" placeholder="Search" aria-label="Search {{ strtolower($title) }}"
                autocomplete="off" spellcheck="false" role="combobox" aria-autocomplete="list" aria-expanded="false"
                aria-controls="{{ $searchId }}" data-settings-search>
            <kbd class="set-search__hint" aria-hidden="true">/</kbd>
            <div class="menu set-results" id="{{ $searchId }}" role="listbox" aria-label="Matching settings" hidden data-settings-results></div>
        </div>
        <nav aria-label="{{ $title }}">
            @foreach ($groups as $g => $group)
                <div class="set-shell__group" data-settings-group>
                    <p class="set-shell__label" id="{{ $searchId }}-g{{ $g }}">{{ $group['label'] }}</p>
                    <ul aria-labelledby="{{ $searchId }}-g{{ $g }}">
                        @foreach ($group['items'] as $item)
                            @php
                                $out = filled($item['elsewhere'] ?? null);
                                $on = ! $out && ($item['current'] ?? false);
                                $keywords = is_array($item['keywords'] ?? null) ? implode(' ', $item['keywords']) : (string) ($item['keywords'] ?? '');
                            @endphp
                            <li data-settings-item data-label="{{ $item['label'] }}" data-line="{{ $item['line'] ?? '' }}"
                                data-keywords="{{ $keywords }}" data-group="{{ $out ? $item['elsewhere'] : $group['label'] }}" data-url="{{ $item['url'] }}">
                                <a href="{{ $item['url'] }}" @class(['set-row', 'set-row--out' => $out, 'is-active' => $on]) @if ($on) aria-current="page" @endif>
                                    <span class="set-row__tile"><x-ui.icon :name="$item['icon'] ?? ''" /></span>
                                    <span class="set-row__text">
                                        <span class="set-row__name">{{ $item['label'] }}</span>
                                        <span class="set-row__line">{{ $out ? $item['elsewhere'] : ($item['line'] ?? '') }}</span>
                                    </span>
                                    @if ($out)
                                        <svg class="icon set-row__chev" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M7 17 17 7"/><path d="M7 7h10v10"/></svg>
                                    @else
                                        <x-ui.icon name="chevron-right" class="icon set-row__chev" />
                                    @endif
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endforeach
            <p class="set-shell__none" hidden data-settings-none>No setting matches. Clear the search to see them all.</p>
        </nav>
    </div>
    <div class="set-shell__pane">
        @if ($listUrl !== null)
            <a class="set-shell__back" href="{{ $listUrl }}"><x-ui.icon name="chevron-left" />{{ $title }}</a>
        @endif
        @if ($heading !== null)
            <div class="phead">
                <div class="phead__body">
                    <h1 class="phead__title">{{ $heading }}</h1>
                    @if (filled($line))<p class="phead__line">{{ $line }}</p>@endif
                </div>
                @isset($actions)
                    <div class="phead__acts">{{ $actions }}</div>
                @endisset
            </div>
        @endif
        {{ $slot }}
    </div>
</div>

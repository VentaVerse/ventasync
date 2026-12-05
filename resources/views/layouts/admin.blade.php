{{-- The admin layout, used as <x-layouts::admin>. It receives these slots:
     - title: the page's one h1, and the document title;
     - actions: at most two buttons plus the overflow menu, the primary rightmost;
     - band: a full-width strip under the header bar, above the page header; not drawn when
       framed, and nothing at all when not given;
     - banners: page-level states, shown under the page header;
     - savebar: the save bar's contents (<x-ui.savebar>), rising while dirty;
     - head: the page's own <link> or <script> tags, last in <head>, after the kit's and the
       app's admin styles;
     - the content.
     A page may @push to the stacks admin-head (in <head>, after the head slot) and
     admin-scripts (last in <body>) instead.
     And these props: trail (the page's ancestors, each [label, url]), stamp (a record's ids and
     dates), line (one sentence of state), width (page; form for a single column of fields;
     narrow for a short single column),
     header (false: the title names the document only, and no page header is drawn, for a page
     that draws its own), search (a header button, [label, hint], that dispatches ui:search on
     document; the app opens its own search on that event; an icon button on a phone),
     and framed (the page shown inside another admin page: no nav, header, band or trail).
     A foot slot is drawn under the nav (a version line, a link out).
     The app passes its own parts as props, usually from one wrapper component of its own:
     nav (the entries this user may open, each [key, label, url, icon, route, params,
     families, children, badge]), home (the brand link), brand (the app's name), logo (an image
     URL, or [url, width, height, srcset] drawn at that size, in place of the brand's letter mark), user (the signed-in
     user, else the request's), accountUrl, passwordUrl and logoutUrl (each drawn only when
     given), theme (light, dark or system, the default before a choice is kept), themeKey (the
     browser storage key) and styles (the app's further Vite entries).
     Under a strict Content Security Policy, the app enables nonces with Vite::useCspNonce(); the
     theme boot's inline script then carries it. --}}
@props([
    'title' => '',
    'trail' => [],
    'stamp' => null,
    'line' => null,
    'width' => 'page',
    'framed' => false,
    'header' => true,
    'search' => null,
    'nav' => [],
    'home' => null,
    'brand' => null,
    'logo' => null,
    'user' => null,
    'accountUrl' => null,
    'passwordUrl' => null,
    'logoutUrl' => null,
    'theme' => 'light',
    'themeKey' => 'admin-theme',
    'styles' => [],
])
@php
    $user ??= request()->user();
    $showNav = ! $framed && $user !== null;
    $items = $showNav ? $nav : [];
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="{{ $theme === 'dark' ? 'dark' : 'light' }}">
<head>
    <x-layouts::admin.head :title="$title" :theme="$theme" :theme-key="$themeKey" :styles="$styles" />
    {{ $head ?? '' }}
    @stack('admin-head')
</head>
<body{!! $framed ? ' class="is-framed"' : '' !!}>
<a class="skip" href="#content">Skip to content</a>
<div class="shell" data-shell>
    @if ($showNav)
        <x-layouts::admin.nav :items="$items" :home="$home" :brand="$brand" :logo="$logo" :foot="$foot ?? null" />
    @endif
    <div class="main">
        @unless ($framed)
            <header class="header">
                @if ($showNav)
                    <x-ui.button variant="ghost" icon="menu" label="Open navigation" class="header__menu" aria-controls="admin-nav" aria-expanded="false" data-nav-open />
                @endif
                @if (is_array($search) && filled($search['label'] ?? null))
                    <button type="button" class="header__search" aria-label="{{ $search['label'] }}" data-search>
                        <x-ui.icon name="search" />
                        <span class="header__search-label">{{ $search['label'] }}</span>
                        @if (filled($search['hint'] ?? null))<kbd class="header__search-hint">{{ $search['hint'] }}</kbd>@endif
                    </button>
                @endif
                <div class="header__end">
                    <x-layouts::admin.theme-switch :theme="$theme" />
                    @if ($user !== null)
                        <x-layouts::admin.account :user="$user" :theme="$theme" :account-url="$accountUrl" :password-url="$passwordUrl" :logout-url="$logoutUrl" />
                    @endif
                </div>
            </header>
            @if (isset($band) && trim((string) $band) !== '')
                <div class="band">{{ $band }}</div>
            @endif
        @endunless
        <main @class(['content', 'content--form' => $width === 'form', 'content--narrow' => $width === 'narrow']) id="content" tabindex="-1">
            @if ($header)
            <div class="phead">
                <div class="phead__body">
                    @if (count($trail) === 1)
                        <a class="phead__back" href="{{ $trail[0][1] }}"><x-ui.icon name="chevron-left" />{{ $trail[0][0] }}</a>
                    @elseif (count($trail) > 1)
                        <nav aria-label="Trail"><ol class="phead__trail">
                            @foreach ($trail as [$label, $url])
                                <li><a href="{{ $url }}">{{ $label }}</a></li>
                            @endforeach
                        </ol></nav>
                    @endif
                    <h1 class="phead__title">{{ $title }}</h1>
                    @if ($stamp !== null)<div class="phead__stamp">{{ $stamp }}</div>@endif
                    @if ($line !== null)<p class="phead__line">{{ $line }}</p>@endif
                </div>
                @isset($actions)
                    <div class="phead__acts">{{ $actions }}</div>
                @endisset
            </div>
            @endif
            <div class="banners">{{ $banners ?? '' }}</div>
            {{ $slot }}
        </main>
        @isset($savebar)
            <div @class(['savebar', 'savebar--form' => $width === 'form', 'savebar--narrow' => $width === 'narrow'])>{{ $savebar }}</div>
        @endisset
    </div>
</div>
<x-ui.flash />
<x-ui.confirm />
@stack('admin-scripts')
</body>
</html>
